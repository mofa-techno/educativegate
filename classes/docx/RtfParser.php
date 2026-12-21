<?php

/**
 * @file classes/docx/RtfParser.php
 *
 * Reads a Rich Text Format file (.rtf) into the same structure as
 * DocxParser::parseFile():
 *  - paragraphs (\par, table cells), lines (\line);
 *  - fields: {\field{\*\fldinst ADDIN ZOTERO_ITEM ...}{\fldrslt ...}} are
 *    classified like Word fields, so reference-manager citations count;
 *  - footnotes ({\footnote ...}) as {fn:N} markers in the lines;
 *  - author and title from {\info ...};
 *  - characters: \'hh (code page of \ansicpg), \uN with \ucN, symbols.
 */

namespace EducativeGate\docx;

class RtfParser
{
    /** Destinations whose text is not part of the document. */
    private const SKIP = [
        'fonttbl', 'colortbl', 'stylesheet', 'listtable', 'listoverridetable', 'rsidtbl', 'generator', 'pict',
        'object', 'themedata', 'colorschememapping', 'latentstyles', 'datastore', 'xmlnstbl', 'mmathPr',
        'header', 'footer', 'headerl', 'headerr', 'headerf', 'footerl', 'footerr', 'footerf', 'nonshppict',
        'shppict', 'bkmkstart', 'bkmkend', 'fldtype', 'datafield', 'revtbl', 'pgdsctbl', 'filetbl', 'ftnsep',
        'ftnsepc', 'aftnsep', 'aftnsepc', 'xe', 'tc', 'pn', 'pntext', 'listtext', 'userprops', 'docvar', 'blipuid',
        'sp', 'sn', 'sv', 'wgrffmtfilter', 'panose', 'falt', 'fname',
    ];

    /** Control symbols and words that stand for a character. */
    private const CHARS = [
        'emdash' => '—', 'endash' => '–', 'lquote' => '‘', 'rquote' => '’', 'ldblquote' => '“', 'rdblquote' => '”',
        'bullet' => '•', 'tab' => ' ', 'emspace' => ' ', 'enspace' => ' ', 'qmspace' => ' ',
    ];

    /**
     * @return array same keys as DocxParser::parseFile()
     *
     * @throws \RuntimeException when the file is not RTF
     */
    public static function parseFile(string $path): array
    {
        $data = @file_get_contents($path);
        if ($data === false || strncmp(ltrim($data), '{\\rtf', 5) !== 0) {
            throw new \RuntimeException('Not an RTF file');
        }
        return self::parseString($data);
    }

    public static function parseString(string $rtf): array
    {
        $codepage = preg_match('/\\\\ansicpg(\d+)/', substr($rtf, 0, 2000), $cp) ? (int) $cp[1] : 1252;
        $encoding = $codepage === 65001 ? 'UTF-8' : 'Windows-' . $codepage;
        if (!in_array($encoding, mb_list_encodings(), true)) {
            $encoding = 'Windows-1252';
        }

        $paragraphs = [];
        $citations = [];
        $bibliographies = [];
        $footnotes = [];
        $properties = [];
        $otherFields = 0;
        $noteNo = 0;

        // Group state: skip, destination, uc (chars to skip after \u), field part.
        $state = ['skip' => false, 'dest' => '', 'uc' => 1, 'part' => '', 'note' => null, 'info' => ''];
        $stack = [];
        $fields = [];           // open fields: ['instr' => string, 'type' => string]
        $para = ['text' => '', 'manualText' => '', 'raw' => ''];
        $noteText = [];         // note id => text
        $infoText = '';
        $pendingBytes = '';     // \'hh bytes waiting to be decoded together (multi-byte code pages)
        $skipChars = 0;

        $len = strlen($rtf);
        $i = 0;

        $insideCitation = function () use (&$fields) {
            foreach ($fields as $f) {
                if ($f['type'] === 'citation' || $f['type'] === 'bibliography') {
                    return true;
                }
            }
            return false;
        };
        $emit = function (string $text) use (&$state, &$para, &$fields, &$noteText, &$infoText, $insideCitation) {
            if ($state['skip'] || $text === '') {
                return;
            }
            if ($state['info'] !== '') {
                $infoText .= $text;
                return;
            }
            if ($state['part'] === 'fldinst') {
                if ($fields) {
                    $fields[count($fields) - 1]['instr'] .= $text;
                }
                return;
            }
            if ($state['note'] !== null) {
                $noteText[$state['note']] = ($noteText[$state['note']] ?? '') . $text;
                return;
            }
            $para['text'] .= $text;
            $para['raw'] .= $text;
            if (!$insideCitation()) {
                $para['manualText'] .= $text;
            }
        };
        $flushBytes = function () use (&$pendingBytes, $emit, $encoding) {
            if ($pendingBytes !== '') {
                $emit((string) mb_convert_encoding($pendingBytes, 'UTF-8', $encoding));
                $pendingBytes = '';
            }
        };
        $closePara = function () use (&$para, &$paragraphs, &$state) {
            if ($state['note'] !== null || $state['skip'] || $state['part'] === 'fldinst' || $state['info'] !== '') {
                return;
            }
            $lines = [];
            foreach (explode("\n", $para['raw']) as $line) {
                $line = trim((string) preg_replace('/\s+/u', ' ', $line));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            $paragraphs[] = [
                'text' => trim((string) preg_replace('/\s+/u', ' ', $para['text'])),
                'manualText' => trim((string) preg_replace('/\s+/u', ' ', $para['manualText'])),
                'style' => '',
                'lines' => $lines,
            ];
            $para = ['text' => '', 'manualText' => '', 'raw' => ''];
        };

        while ($i < $len) {
            $c = $rtf[$i];
            if ($c === '{') {
                $flushBytes();
                $stack[] = $state;
                $state['dest'] = '';
                $i++;
                continue;
            }
            if ($c === '}') {
                $flushBytes();
                $closing = $state;
                $state = $stack ? array_pop($stack) : $state;
                if ($closing['dest'] === 'field' && $fields) {
                    array_pop($fields);
                }
                if ($closing['part'] === 'fldinst' && $state['part'] !== 'fldinst' && $fields) {
                    // End of the field instruction: classify the field.
                    $f = &$fields[count($fields) - 1];
                    $cls = DocxParser::classifyInstruction($f['instr']);
                    $f['type'] = $cls['type'];
                    if ($cls['type'] === 'citation') {
                        $citations[] = ['manager' => $cls['manager'], 'source' => 'field'];
                    } elseif ($cls['type'] === 'bibliography') {
                        $bibliographies[] = $cls['manager'];
                    } elseif (trim($f['instr']) !== '') {
                        $otherFields++;
                    }
                    unset($f);
                }
                if ($closing['info'] !== '' && $state['info'] !== $closing['info'] && in_array($closing['info'], ['author', 'title', 'operator'], true)) {
                    $key = ['author' => 'creator', 'title' => 'title', 'operator' => 'lastModifiedBy'][$closing['info']];
                    if (trim($infoText) !== '') {
                        $properties[$key] = trim($infoText);
                    }
                    $infoText = '';
                }
                $i++;
                continue;
            }
            if ($c === '\\') {
                $next = $rtf[$i + 1] ?? '';
                if ($next === "'") {
                    $byte = chr((int) hexdec(substr($rtf, $i + 2, 2)));
                    $i += 4;
                    if ($skipChars > 0) {
                        $skipChars--;
                        continue;
                    }
                    $pendingBytes .= $byte;
                    continue;
                }
                $flushBytes();
                if ($next === '\\' || $next === '{' || $next === '}') {
                    $emit($next);
                    $i += 2;
                    continue;
                }
                if ($next === '~') {
                    $emit(' ');
                    $i += 2;
                    continue;
                }
                if ($next === '_') {
                    $emit('-');
                    $i += 2;
                    continue;
                }
                if ($next === '-' || $next === ':' || $next === '|') {
                    $i += 2;
                    continue;
                }
                if ($next === '*') {
                    // An ignorable destination: skipped unless known below.
                    $state['dest'] = '*';
                    $i += 2;
                    continue;
                }
                if ($next === "\n" || $next === "\r") {
                    $closePara();
                    $i += 2;
                    continue;
                }
                if (!preg_match('/\\\\([a-zA-Z]{1,32})(-?\d{1,10})? ?/A', $rtf, $m, 0, $i)) {
                    $i += 2;
                    continue;
                }
                $i += strlen($m[0]);
                $word = $m[1];
                $param = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null;
                $ignorable = $state['dest'] === '*';
                if ($state['dest'] === '' || $ignorable) {
                    $state['dest'] = $word;
                }
                switch ($word) {
                    case 'par':
                    case 'sect':
                    case 'page':
                    case 'cell':
                    case 'row':
                    case 'nestcell':
                        $closePara();
                        break;
                    case 'line':
                        $emit(' ');
                        if (!$state['skip'] && $state['note'] === null && $state['part'] !== 'fldinst') {
                            $para['raw'] = substr($para['raw'], 0, -1) . "\n";
                        }
                        break;
                    case 'u':
                        if ($param !== null) {
                            $cp = $param < 0 ? $param + 65536 : $param;
                            $emit((string) mb_chr($cp, 'UTF-8'));
                            $skipChars = $state['uc'];
                        }
                        break;
                    case 'uc':
                        $state['uc'] = $param ?? 1;
                        break;
                    case 'field':
                        $fields[] = ['instr' => '', 'type' => 'other'];
                        $state['dest'] = 'field';
                        break;
                    case 'fldinst':
                        $state['part'] = 'fldinst';
                        break;
                    case 'fldrslt':
                        $state['part'] = 'fldrslt';
                        break;
                    case 'footnote':
                        $noteNo++;
                        $id = 'fn:' . $noteNo;
                        if (!$state['skip'] && $state['note'] === null) {
                            $para['raw'] .= '{' . $id . '}';
                        }
                        $state['note'] = $id;
                        break;
                    case 'info':
                        $state['info'] = 'info';
                        break;
                    case 'author':
                    case 'title':
                    case 'operator':
                        if ($state['info'] !== '') {
                            $state['info'] = $word;
                            $infoText = '';
                        }
                        break;
                    default:
                        if (isset(self::CHARS[$word])) {
                            $emit(self::CHARS[$word]);
                        } elseif (in_array($word, self::SKIP, true) || ($ignorable && !in_array($word, ['fldinst', 'shptxt', 'shpinst'], true))) {
                            $state['skip'] = true;
                        } elseif ($state['info'] === 'info') {
                            // other \info entries (company, dates...): not needed
                            $state['skip'] = true;
                        }
                }
                continue;
            }
            if ($c === "\r" || $c === "\n") {
                $i++;
                continue;
            }
            // Plain text up to the next control character.
            $j = $i;
            while ($j < $len && !in_array($rtf[$j], ['\\', '{', '}', "\r", "\n"], true)) {
                $j++;
            }
            $chunk = substr($rtf, $i, $j - $i);
            $i = $j;
            if ($skipChars > 0) {
                $drop = min($skipChars, strlen($chunk));
                $chunk = substr($chunk, $drop);
                $skipChars -= $drop;
            }
            $flushBytes();
            $emit((string) mb_convert_encoding($chunk, 'UTF-8', $encoding));
        }
        $flushBytes();
        if (trim($para['text']) !== '') {
            $closePara();
        }
        foreach ($noteText as $id => $t) {
            $t = trim((string) preg_replace('/\s+/u', ' ', $t));
            if ($t !== '') {
                $footnotes[$id] = $t;
            }
        }
        return [
            'paragraphs' => $paragraphs,
            'citations' => $citations,
            'bibliographies' => $bibliographies,
            'otherFields' => $otherFields,
            'footnotes' => $footnotes,
            'properties' => $properties,
        ];
    }
}
