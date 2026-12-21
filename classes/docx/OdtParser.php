<?php

/**
 * @file classes/docx/OdtParser.php
 *
 * Reads an OpenDocument text file (.odt: LibreOffice, Google Docs) into the
 * same structure as DocxParser::parseFile():
 *  - paragraphs and headings, with their lines (line breaks, text boxes);
 *  - footnotes and endnotes (text:note), as {fn:ID} markers in the lines;
 *  - citations of reference managers: Zotero and Mendeley keep them as
 *    reference marks ("ZOTERO_ITEM CSL_CITATION {...}", "CSL_CITATION ..."),
 *    the bibliography as a section ("ZOTERO_BIBL ..."); LibreOffice's own
 *    bibliography marks count like Word's built-in references;
 *  - Word fields kept by LibreOffice as field marks (field:fieldmark-start
 *    with the field code "ADDIN ZOTERO_ITEM ...", "ADDIN CSL_CITATION ...");
 *  - author and title from meta.xml.
 */

namespace EducativeGate\docx;

use XMLReader;
use ZipArchive;

class OdtParser
{
    /**
     * @return array same keys as DocxParser::parseFile()
     *
     * @throws \RuntimeException when the file cannot be read
     */
    public static function parseFile(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Cannot open the .odt file');
        }
        $content = $zip->getFromName('content.xml');
        $meta = $zip->getFromName('meta.xml');
        $zip->close();
        if ($content === false) {
            throw new \RuntimeException('content.xml not found');
        }
        $result = self::parseContentXml($content);
        $result['properties'] = $meta !== false ? self::parseMeta($meta) : [];
        return $result;
    }

    public static function parseContentXml(string $xml): array
    {
        $reader = new XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);

        $paragraphs = [];
        $citations = [];
        $bibliographies = [];
        $footnotes = [];
        $otherFields = 0;
        $para = null;
        $depth = 0;             // nested paragraphs (text boxes inside a paragraph)
        $marks = [];            // open reference marks that are citations: name => true
        $inNoteBody = 0;
        $noteId = null;
        $noteText = '';
        $inNoteCitation = false;
        $sections = [];         // stack: bibliography section?
        $fieldmarks = [];       // stack of open field marks: classified type

        $append = function (string $text) use (&$para, &$marks, &$inNoteBody, &$noteText, &$inNoteCitation) {
            if ($inNoteCitation) {
                return;
            }
            if ($inNoteBody) {
                $noteText .= $text;
                return;
            }
            if ($para === null) {
                return;
            }
            $para['text'] .= $text;
            $para['raw'] .= $text;
            if (!$marks) {
                $para['manualText'] .= $text;
            }
        };

        while ($reader->read()) {
            $name = $reader->name;
            if ($reader->nodeType === XMLReader::ELEMENT) {
                $empty = $reader->isEmptyElement;
                switch ($name) {
                    case 'text:p':
                    case 'text:h':
                        if ($inNoteBody) {
                            if (!$empty) {
                                $noteText .= ' ';
                            }
                            break;
                        }
                        if ($para === null) {
                            $style = (string) $reader->getAttribute('text:style-name');
                            if ($name === 'text:h') {
                                $style = 'Heading' . ((int) $reader->getAttribute('text:outline-level') ?: 1);
                            }
                            $para = ['text' => '', 'manualText' => '', 'style' => $style, 'raw' => ''];
                            $depth = 0;
                        } else {
                            // A paragraph inside a text box of this paragraph: a new line.
                            $para['text'] .= ' ';
                            $para['manualText'] .= ' ';
                            $para['raw'] .= "\n";
                        }
                        if ($empty) {
                            if ($depth === 0) {
                                $paragraphs[] = self::finish($para);
                                $para = null;
                            }
                        } else {
                            $depth++;
                        }
                        break;
                    case 'text:line-break':
                        if ($para !== null && !$inNoteBody) {
                            $para['text'] .= ' ';
                            $para['manualText'] .= ' ';
                            $para['raw'] .= "\n";
                        } elseif ($inNoteBody) {
                            $noteText .= ' ';
                        }
                        break;
                    case 'text:tab':
                        $append(' ');
                        break;
                    case 'text:s':
                        $append(str_repeat(' ', max(1, (int) $reader->getAttribute('text:c'))));
                        break;
                    case 'text:note':
                        $noteId = (string) $reader->getAttribute('text:id');
                        $prefix = $reader->getAttribute('text:note-class') === 'endnote' ? 'en' : 'fn';
                        $noteId = $prefix . ':' . $noteId;
                        if ($para !== null) {
                            $para['raw'] .= '{' . $noteId . '}';
                        }
                        break;
                    case 'text:note-citation':
                        $inNoteCitation = !$empty;
                        break;
                    case 'text:note-body':
                        $inNoteBody++;
                        $noteText = '';
                        break;
                    case 'text:reference-mark-start':
                        $c = self::classify((string) $reader->getAttribute('text:name'));
                        if ($c['type'] === 'citation') {
                            $citations[] = ['manager' => $c['manager'], 'source' => 'field'];
                            $marks[(string) $reader->getAttribute('text:name')] = true;
                        }
                        break;
                    case 'text:reference-mark-end':
                        unset($marks[(string) $reader->getAttribute('text:name')]);
                        break;
                    case 'text:bibliography-mark':
                        // LibreOffice's own bibliography tool, like Word's built-in references.
                        $citations[] = ['manager' => DocxParser::WORD, 'source' => 'field'];
                        if (!$empty) {
                            $marks['bibliography-mark'] = true;
                        }
                        break;
                    case 'text:section':
                        $c = self::classify((string) $reader->getAttribute('text:name'));
                        if ($c['type'] === 'bibliography') {
                            $bibliographies[] = $c['manager'];
                        }
                        if (!$empty) {
                            $sections[] = $c['type'] === 'bibliography';
                        }
                        break;
                    case 'text:bibliography':
                        $bibliographies[] = DocxParser::WORD;
                        break;
                    case 'field:fieldmark-start':
                    case 'field:fieldmark':
                        $fieldmarks[] = 'pending';
                        break;
                    case 'field:param':
                        if ($fieldmarks && end($fieldmarks) === 'pending'
                            && $reader->getAttribute('field:name') === 'vnd.oasis.opendocument.field.code') {
                            $c = DocxParser::classifyInstruction((string) $reader->getAttribute('field:value'));
                            if ($c['type'] === 'citation') {
                                $citations[] = ['manager' => $c['manager'], 'source' => 'field'];
                                $marks['fieldmark' . count($fieldmarks)] = true;
                            } elseif ($c['type'] === 'bibliography') {
                                $bibliographies[] = $c['manager'];
                            } else {
                                $otherFields++;
                            }
                            $fieldmarks[count($fieldmarks) - 1] = $c['type'];
                        }
                        break;
                    case 'field:fieldmark-end':
                        unset($marks['fieldmark' . count($fieldmarks)]);
                        array_pop($fieldmarks);
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                switch ($name) {
                    case 'text:p':
                    case 'text:h':
                        if ($inNoteBody) {
                            break;
                        }
                        if ($para !== null && --$depth <= 0) {
                            $paragraphs[] = self::finish($para);
                            $para = null;
                            $depth = 0;
                        }
                        break;
                    case 'text:note-citation':
                        $inNoteCitation = false;
                        break;
                    case 'text:note-body':
                        $inNoteBody = max(0, $inNoteBody - 1);
                        $t = trim((string) preg_replace('/\s+/u', ' ', $noteText));
                        if ($noteId !== null && $t !== '') {
                            $footnotes[$noteId] = $t;
                        }
                        break;
                    case 'text:bibliography-mark':
                        unset($marks['bibliography-mark']);
                        break;
                    case 'text:section':
                        array_pop($sections);
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::SIGNIFICANT_WHITESPACE
                || $reader->nodeType === XMLReader::WHITESPACE) {
                if ($reader->nodeType !== XMLReader::WHITESPACE || $para !== null) {
                    $append($reader->value);
                }
            }
        }
        $reader->close();
        return [
            'paragraphs' => $paragraphs,
            'citations' => $citations,
            'bibliographies' => $bibliographies,
            'otherFields' => $otherFields,
            'footnotes' => $footnotes,
        ];
    }

    /** "ZOTERO_ITEM CSL_CITATION {...} RND..." and the like, as a Word field instruction. */
    private static function classify(string $name): array
    {
        $name = trim($name);
        if (preg_match('/^(ZOTERO_|CSL_|EN\.|Mendeley)/i', $name)) {
            $name = 'ADDIN ' . $name;
        }
        return DocxParser::classifyInstruction($name);
    }

    private static function finish(array $para): array
    {
        $lines = [];
        foreach (explode("\n", $para['raw']) as $line) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        return [
            'text' => trim((string) preg_replace('/\s+/u', ' ', $para['text'])),
            'manualText' => trim((string) preg_replace('/\s+/u', ' ', $para['manualText'])),
            'style' => $para['style'],
            'lines' => $lines,
        ];
    }

    /** Author and title from meta.xml. */
    private static function parseMeta(string $xml): array
    {
        $props = [];
        foreach (['meta:initial-creator' => 'creator', 'dc:creator' => 'lastModifiedBy', 'dc:title' => 'title'] as $tag => $key) {
            if (preg_match('#<' . preg_quote($tag, '#') . '>([^<]*)</' . preg_quote($tag, '#') . '>#u', $xml, $m) && trim($m[1]) !== '') {
                $props[$key] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
            }
        }
        return $props;
    }
}
