<?php

/**
 * @file classes/docx/DocxParser.php
 *
 * @class DocxParser
 *
 * @brief Reads a .docx file (ZipArchive + XMLReader) and returns its paragraphs,
 *  the citation field codes / content controls left by reference managers and
 *  the document properties. Has no OJS dependency so it can be unit-tested.
 */

namespace EducativeGate\docx;

use XMLReader;
use ZipArchive;

class DocxParser
{
    /** Reference manager keys */
    public const MENDELEY = 'mendeley';
    public const ZOTERO = 'zotero';
    public const ENDNOTE = 'endnote';
    public const WORD = 'word';

    /**
     * Parse a .docx file.
     *
     * @return array{
     *   paragraphs: list<array{text:string, manualText:string, style:string, lines:list<string>}>,
     *   footnotes: array<string,string>,
     *   citations: list<array{manager:string, source:string}>,
     *   bibliographies: list<string>,
     *   otherFields: int,
     *   properties: array<string,string>
     * }
     *
     * @throws \RuntimeException when the file is not a readable .docx
     */
    public static function parseFile(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Not a valid .docx (zip) file');
        }
        $document = $zip->getFromName('word/document.xml');
        $core = $zip->getFromName('docProps/core.xml');
        $footnotes = $zip->getFromName('word/footnotes.xml');
        $endnotes = $zip->getFromName('word/endnotes.xml');
        $zip->close();
        if ($document === false) {
            throw new \RuntimeException('word/document.xml not found');
        }
        $result = self::parseDocumentXml($document);
        $result['properties'] = $core !== false ? self::parseCoreProperties($core) : [];
        // Affiliations are sometimes written as footnotes or endnotes on the author names.
        $result['footnotes'] = ($footnotes !== false ? self::parseNotesXml($footnotes, 'fn') : [])
            + ($endnotes !== false ? self::parseNotesXml($endnotes, 'en') : []);
        return $result;
    }

    /**
     * Parse word/document.xml.
     */
    public static function parseDocumentXml(string $xml): array
    {
        $reader = new XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);

        $paragraphs = [];
        $citations = [];
        $bibliographies = [];
        $otherFields = 0;

        $para = null;           // current paragraph
        $paraDepth = 0;         // nested paragraphs (text boxes) are flattened into the outer one
        $fields = [];           // stack of complex/simple fields: [instr, inResult, simple, depth]
        $sdts = [];             // stack of content controls: [tag, isCitationControl, depth]
        $inInstr = false;
        $inText = false;
        $inSdtPr = 0;
        $inFallback = 0;        // mc:Fallback repeats a text box (VML copy): read it once

        while ($reader->read()) {
            if ($inFallback) {
                if ($reader->name === 'mc:Fallback') {
                    if ($reader->nodeType === XMLReader::ELEMENT && !$reader->isEmptyElement) {
                        $inFallback++;
                    } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                        $inFallback--;
                    }
                }
                continue;
            }
            $name = $reader->name;
            if ($reader->nodeType === XMLReader::ELEMENT) {
                $empty = $reader->isEmptyElement;
                switch ($name) {
                    case 'mc:Fallback':
                        if (!$empty) {
                            $inFallback = 1;
                        }
                        break;
                    case 'w:p':
                        if ($paraDepth === 0) {
                            // raw: the text with line breaks kept ("\n" for w:br and for
                            // each paragraph of a text box) and note references as {fn:ID}.
                            $para = ['text' => '', 'manualText' => '', 'style' => '', 'raw' => ''];
                        }
                        if (!$empty) {
                            $paraDepth++;
                        } elseif ($paraDepth === 0) {
                            $paragraphs[] = self::finishParagraph($para);
                            $para = null;
                        }
                        break;
                    case 'w:footnoteReference':
                    case 'w:endnoteReference':
                        if ($para !== null && !$inSdtPr) {
                            $para['raw'] .= '{' . ($name === 'w:footnoteReference' ? 'fn' : 'en') . ':' . $reader->getAttribute('w:id') . '}';
                        }
                        break;
                    case 'w:pStyle':
                        if ($para !== null && $para['style'] === '') {
                            $para['style'] = (string) $reader->getAttribute('w:val');
                        }
                        break;
                    case 'w:fldChar':
                        $type = $reader->getAttribute('w:fldCharType');
                        if ($type === 'begin') {
                            $fields[] = ['instr' => '', 'inResult' => false, 'simple' => false];
                        } elseif ($type === 'separate' && $fields) {
                            $fields[count($fields) - 1]['inResult'] = true;
                        } elseif ($type === 'end' && $fields) {
                            $field = array_pop($fields);
                            self::recordField($field['instr'], $citations, $bibliographies, $otherFields);
                        }
                        break;
                    case 'w:instrText':
                        $inInstr = !$empty;
                        break;
                    case 'w:fldSimple':
                        $instr = (string) $reader->getAttribute('w:instr');
                        if ($empty) {
                            self::recordField($instr, $citations, $bibliographies, $otherFields);
                        } else {
                            $fields[] = ['instr' => $instr, 'inResult' => true, 'simple' => true];
                        }
                        break;
                    case 'w:sdt':
                        if (!$empty) {
                            $sdts[] = ['tag' => '', 'citation' => false];
                        }
                        break;
                    case 'w:sdtPr':
                        if (!$empty) {
                            $inSdtPr++;
                        }
                        break;
                    case 'w:tag':
                        if ($inSdtPr && $sdts) {
                            $sdts[count($sdts) - 1]['tag'] = (string) $reader->getAttribute('w:val');
                        }
                        break;
                    case 'w:citation':
                        // Word's own citation content control (wraps a CITATION field)
                        if ($inSdtPr && $sdts) {
                            $sdts[count($sdts) - 1]['citation'] = true;
                        }
                        break;
                    case 'w:t':
                        $inText = !$empty;
                        break;
                    case 'w:tab':
                    case 'w:br':
                    case 'w:cr':
                        if ($para !== null && !$inSdtPr) {
                            $para['text'] .= ' ';
                            $para['manualText'] .= ' ';
                            $para['raw'] .= $name === 'w:tab' ? ' ' : "\n";
                        }
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                switch ($name) {
                    case 'w:p':
                        if ($paraDepth > 0) {
                            $paraDepth--;
                            if ($paraDepth === 0 && $para !== null) {
                                $paragraphs[] = self::finishParagraph($para);
                                $para = null;
                            } elseif ($para !== null) {
                                $para['text'] .= ' ';
                                $para['manualText'] .= ' ';
                                $para['raw'] .= "\n";
                            }
                        }
                        break;
                    case 'w:instrText':
                        $inInstr = false;
                        break;
                    case 'w:t':
                        $inText = false;
                        break;
                    case 'w:fldSimple':
                        if ($fields) {
                            $field = array_pop($fields);
                            self::recordField($field['instr'], $citations, $bibliographies, $otherFields);
                        }
                        break;
                    case 'w:sdtPr':
                        $inSdtPr = max(0, $inSdtPr - 1);
                        break;
                    case 'w:sdt':
                        if ($sdts) {
                            $sdt = array_pop($sdts);
                            self::recordContentControl($sdt, $citations, $bibliographies);
                        }
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::SIGNIFICANT_WHITESPACE || $reader->nodeType === XMLReader::CDATA) {
                if ($inInstr && $fields) {
                    $fields[count($fields) - 1]['instr'] .= $reader->value;
                } elseif ($inText && $para !== null && !$inSdtPr) {
                    $para['text'] .= $reader->value;
                    $para['raw'] .= $reader->value;
                    if (!self::insideCitation($fields, $sdts)) {
                        $para['manualText'] .= $reader->value;
                    }
                }
            }
        }
        $reader->close();

        return [
            'paragraphs' => $paragraphs,
            'citations' => $citations,
            'bibliographies' => $bibliographies,
            'otherFields' => $otherFields,
        ];
    }

    /**
     * Close a paragraph: normalized text plus its lines (manual line breaks,
     * text-box paragraphs), used to read the author block.
     */
    private static function finishParagraph(array $para): array
    {
        $lines = [];
        foreach (explode("\n", $para['raw']) as $line) {
            $line = self::normalizeSpace($line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        return [
            'text' => self::normalizeSpace($para['text']),
            'manualText' => self::normalizeSpace($para['manualText']),
            'style' => $para['style'],
            'lines' => $lines,
        ];
    }

    /**
     * Text of each footnote (or endnote) in word/footnotes.xml (endnotes.xml),
     * keyed "fn:ID" ("en:ID"). Separator notes (no text) are left out.
     *
     * @return array<string,string>
     */
    public static function parseNotesXml(string $xml, string $prefix = 'fn'): array
    {
        $tag = $prefix === 'en' ? 'w:endnote' : 'w:footnote';
        $reader = new XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        $notes = [];
        $id = null;
        $text = '';
        $inText = false;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->name === $tag) {
                    $id = (string) $reader->getAttribute('w:id');
                    $text = '';
                } elseif ($reader->name === 'w:t') {
                    $inText = !$reader->isEmptyElement;
                } elseif ($id !== null && in_array($reader->name, ['w:tab', 'w:br', 'w:p'], true)) {
                    $text .= ' ';
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->name === $tag && $id !== null) {
                    $t = self::normalizeSpace($text);
                    if ($t !== '') {
                        $notes[$prefix . ':' . $id] = $t;
                    }
                    $id = null;
                } elseif ($reader->name === 'w:t') {
                    $inText = false;
                }
            } elseif ($inText && $id !== null && ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::SIGNIFICANT_WHITESPACE)) {
                $text .= $reader->value;
            }
        }
        $reader->close();
        return $notes;
    }

    /**
     * Parse docProps/core.xml (creator, lastModifiedBy, title).
     *
     * @return array<string,string>
     */
    public static function parseCoreProperties(string $xml): array
    {
        $props = [];
        foreach (['dc:creator' => 'creator', 'cp:lastModifiedBy' => 'lastModifiedBy', 'dc:title' => 'title'] as $tag => $key) {
            if (preg_match('#<' . preg_quote($tag, '#') . '[^>]*>(.*?)</' . preg_quote($tag, '#') . '>#s', $xml, $m)) {
                $props[$key] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
            }
        }
        return $props;
    }

    /**
     * Classify a field instruction.
     *
     * @return array{type:string, manager:?string} type is citation|bibliography|other
     */
    public static function classifyInstruction(string $instr): array
    {
        $i = trim($instr);
        if ($i === '') {
            return ['type' => 'other', 'manager' => null];
        }
        // Zotero
        if (preg_match('/^ADDIN\s+ZOTERO_ITEM\b/i', $i)) {
            return ['type' => 'citation', 'manager' => self::ZOTERO];
        }
        if (preg_match('/^ADDIN\s+ZOTERO_BIBL\b/i', $i)) {
            return ['type' => 'bibliography', 'manager' => self::ZOTERO];
        }
        // Mendeley Desktop (CSL JSON in an ADDIN field)
        if (preg_match('/^ADDIN\s+Mendeley\s+Bibliography\b/i', $i) || preg_match('/^ADDIN\s+CSL_BIBLIOGRAPHY\b/i', $i)) {
            return ['type' => 'bibliography', 'manager' => self::MENDELEY];
        }
        if (preg_match('/^ADDIN\s+CSL_CITATION\b/i', $i)) {
            return ['type' => 'citation', 'manager' => self::MENDELEY];
        }
        // EndNote (EN.CITE.DATA is a nested data field, not a separate citation)
        if (preg_match('/^ADDIN\s+EN\.CITE(?!\.DATA)\b/i', $i)) {
            return ['type' => 'citation', 'manager' => self::ENDNOTE];
        }
        if (preg_match('/^ADDIN\s+EN\.REFLIST\b/i', $i)) {
            return ['type' => 'bibliography', 'manager' => self::ENDNOTE];
        }
        // Word's built-in references
        if (preg_match('/^CITATION\b/i', $i)) {
            return ['type' => 'citation', 'manager' => self::WORD];
        }
        if (preg_match('/^BIBLIOGRAPHY\b/i', $i)) {
            return ['type' => 'bibliography', 'manager' => self::WORD];
        }
        return ['type' => 'other', 'manager' => null];
    }

    /**
     * Classify a content control (w:sdt) tag, used by Mendeley Cite (v3) and Word.
     *
     * @return array{type:string, manager:?string}
     */
    public static function classifyContentControl(string $tag, bool $wordCitation = false): array
    {
        if (preg_match('/^MENDELEY_CITATION/i', $tag)) {
            return ['type' => 'citation', 'manager' => self::MENDELEY];
        }
        if (preg_match('/^MENDELEY_BIBLIOGRAPHY/i', $tag)) {
            return ['type' => 'bibliography', 'manager' => self::MENDELEY];
        }
        if ($wordCitation) {
            // The CITATION field inside is counted on its own.
            return ['type' => 'wrapper', 'manager' => self::WORD];
        }
        return ['type' => 'other', 'manager' => null];
    }

    private static function recordField(string $instr, array &$citations, array &$bibliographies, int &$otherFields): void
    {
        $c = self::classifyInstruction($instr);
        if ($c['type'] === 'citation') {
            $citations[] = ['manager' => $c['manager'], 'source' => 'field'];
        } elseif ($c['type'] === 'bibliography') {
            $bibliographies[] = $c['manager'];
        } elseif (trim($instr) !== '') {
            $otherFields++;
        }
    }

    private static function recordContentControl(array $sdt, array &$citations, array &$bibliographies): void
    {
        $c = self::classifyContentControl($sdt['tag'], $sdt['citation']);
        if ($c['type'] === 'citation') {
            $citations[] = ['manager' => $c['manager'], 'source' => 'contentControl'];
        } elseif ($c['type'] === 'bibliography') {
            $bibliographies[] = $c['manager'];
        }
    }

    /**
     * Is the current text run part of a citation produced by a reference manager?
     */
    private static function insideCitation(array $fields, array $sdts): bool
    {
        foreach ($fields as $field) {
            if ($field['inResult']) {
                $type = self::classifyInstruction($field['instr'])['type'];
                if ($type === 'citation' || $type === 'bibliography') {
                    return true;
                }
            }
        }
        foreach ($sdts as $sdt) {
            $type = self::classifyContentControl($sdt['tag'], $sdt['citation'])['type'];
            if ($type !== 'other') {
                return true;
            }
        }
        return false;
    }

    private static function normalizeSpace(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }
}
