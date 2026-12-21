<?php

/**
 * @file classes/pdf/PdfParser.php
 *
 * Text of a PDF in plain PHP, for servers without poppler's pdftotext.
 * Enough for the language, author-block and length checks of manuscripts
 * exported from Word, LibreOffice or Google Docs:
 *  - objects and object streams (PDF 1.5), FlateDecode streams;
 *  - pages in order (page tree), their content streams and fonts;
 *  - text operators Tj, TJ, ', ", with line and paragraph breaks from the
 *    text position (Td, TD, T*, Tm);
 *  - fonts with a ToUnicode map (1- or 2-byte codes), otherwise
 *    Windows-1252 for simple fonts.
 * Not supported: encrypted PDFs, scanned pages (images), LZW/ASCII85 streams.
 */

namespace EducativeGate\pdf;

class PdfParser
{
    /** Stop after this many pages (a manuscript is shorter). */
    private const MAX_PAGES = 120;

    /** @var string */
    private $data;
    /** @var array<int,string> object number => object body (dictionary and stream) */
    private $objects = [];
    /** @var array<string,array> font object key => decoder */
    private $fontCache = [];

    /**
     * Text of the PDF: lines separated by "\n", paragraphs by an empty line.
     *
     * @throws \RuntimeException when the file is not a readable PDF
     */
    public static function extractText(string $path): string
    {
        $data = @file_get_contents($path);
        if ($data === false || strncmp(ltrim(substr($data, 0, 1024)), '%PDF', 4) !== 0) {
            throw new \RuntimeException('Not a PDF file');
        }
        $parser = new self($data);
        return $parser->text();
    }

    /**
     * Paragraphs from PDF text (as pdftotext or extractText() give it):
     * blocks between empty lines, each with its lines (the author block of a
     * PDF is one block of lines).
     *
     * @return list<array{text:string, manualText:string, style:string, lines:list<string>}>
     */
    public static function paragraphs(string $text): array
    {
        $paragraphs = [];
        foreach (preg_split('/\n\s*\n/u', $text) ?: [] as $block) {
            $t = trim((string) preg_replace('/\s+/u', ' ', $block));
            if ($t === '') {
                continue;
            }
            $lines = [];
            foreach (preg_split('/\n/u', $block) ?: [] as $line) {
                $line = trim((string) preg_replace('/\s+/u', ' ', $line));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            $paragraphs[] = ['text' => $t, 'manualText' => $t, 'style' => '', 'lines' => $lines];
        }
        return $paragraphs;
    }

    private function __construct(string $data)
    {
        $this->data = $data;
        if (preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', $data)) {
            throw new \RuntimeException('The PDF is encrypted');
        }
        $this->readObjects();
    }

    // ------------------------------------------------------------------
    // Objects
    // ------------------------------------------------------------------

    private function readObjects(): void
    {
        if (preg_match_all('/(?<![0-9])(\d+)\s+(\d+)\s+obj\b/', $this->data, $m, PREG_OFFSET_CAPTURE)) {
            $count = count($m[0]);
            for ($i = 0; $i < $count; $i++) {
                $num = (int) $m[1][$i][0];
                $start = $m[0][$i][1] + strlen($m[0][$i][0]);
                $end = strpos($this->data, 'endobj', $start);
                if ($end === false) {
                    $end = $i + 1 < $count ? $m[0][$i + 1][1] : strlen($this->data);
                }
                // A later object with the same number (incremental update) replaces the earlier one.
                $this->objects[$num] = substr($this->data, $start, $end - $start);
            }
        }
        // Objects stored inside object streams (/Type /ObjStm).
        foreach ($this->objects as $num => $body) {
            if (strpos($body, '/ObjStm') === false || !preg_match('/\/Type\s*\/ObjStm/', $body)) {
                continue;
            }
            $dict = $this->dictPart($body);
            $n = (int) $this->dictValue($dict, 'N');
            $first = (int) $this->dictValue($dict, 'First');
            $stream = $this->streamData($body);
            if ($stream === null || $n <= 0) {
                continue;
            }
            $header = preg_split('/\s+/', trim(substr($stream, 0, $first)));
            for ($i = 0; $i + 1 < count($header) && $i < $n * 2; $i += 2) {
                $objNum = (int) $header[$i];
                $offset = $first + (int) $header[$i + 1];
                $next = $i + 3 < count($header) ? $first + (int) $header[$i + 3] : strlen($stream);
                if (!isset($this->objects[$objNum])) {
                    $this->objects[$objNum] = substr($stream, $offset, $next - $offset);
                }
            }
        }
    }

    /** The dictionary part of an object (before "stream"). */
    private function dictPart(string $body): string
    {
        $p = strpos($body, 'stream');
        return $p === false ? $body : substr($body, 0, $p);
    }

    /** Decoded stream of an object, or null. */
    private function streamData(string $body): ?string
    {
        if (!preg_match('/stream\r?\n/', $body, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $start = $m[0][1] + strlen($m[0][0]);
        $end = strrpos($body, 'endstream');
        if ($end === false || $end < $start) {
            return null;
        }
        $raw = rtrim(substr($body, $start, $end - $start), "\r\n");
        $dict = substr($body, 0, $m[0][1]);
        $length = $this->dictValue($dict, 'Length');
        if ($length !== null && ctype_digit($length) && (int) $length <= strlen($raw)) {
            $raw = substr($raw, 0, (int) $length);
        }
        $filters = [];
        if (preg_match('/\/Filter\s*\[([^\]]*)\]/', $dict, $f)) {
            preg_match_all('/\/(\w+)/', $f[1], $all);
            $filters = $all[1];
        } elseif (preg_match('/\/Filter\s*\/(\w+)/', $dict, $f)) {
            $filters = [$f[1]];
        }
        foreach ($filters as $filter) {
            switch ($filter) {
                case 'FlateDecode':
                case 'Fl':
                    $out = @gzuncompress($raw);
                    if ($out === false) {
                        $out = @gzinflate(substr($raw, 2));
                    }
                    if ($out === false) {
                        return null;
                    }
                    $raw = $out;
                    break;
                case 'ASCII85Decode':
                case 'A85':
                    $raw = self::ascii85($raw);
                    break;
                case 'ASCIIHexDecode':
                case 'AHx':
                    $hex = preg_replace('/[^0-9A-Fa-f]/', '', strstr($raw . '>', '>', true));
                    $raw = (string) hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
                    break;
                default:
                    return null;   // images and the like, not text
            }
        }
        return $raw;
    }

    private static function ascii85(string $s): string
    {
        $s = preg_replace('/\s+/', '', $s);
        if (strncmp($s, '<~', 2) === 0) {
            $s = substr($s, 2);
        }
        $end = strpos($s, '~>');
        if ($end !== false) {
            $s = substr($s, 0, $end);
        }
        $out = '';
        $group = [];
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            if ($s[$i] === 'z' && !$group) {
                $out .= "\0\0\0\0";
                continue;
            }
            $group[] = ord($s[$i]) - 33;
            if (count($group) === 5) {
                $v = 0;
                foreach ($group as $g) {
                    $v = $v * 85 + $g;
                }
                $out .= pack('N', $v);
                $group = [];
            }
        }
        if ($group) {
            $n = count($group);
            $group = array_pad($group, 5, 84);
            $v = 0;
            foreach ($group as $g) {
                $v = $v * 85 + $g;
            }
            $out .= substr(pack('N', $v), 0, $n - 1);
        }
        return $out;
    }

    /** A value in a dictionary: "/Key value" (number, name, or "n g R"). */
    private function dictValue(string $dict, string $key): ?string
    {
        if (preg_match('/\/' . preg_quote($key, '/') . '\s*(\d+\s+\d+\s+R|\/[^\s\/\[\]<>()]+|-?[\d.]+)/', $dict, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /** Object number of a reference "12 0 R", or null. */
    private static function ref(?string $value): ?int
    {
        return $value !== null && preg_match('/^(\d+)\s+\d+\s+R$/', $value, $m) ? (int) $m[1] : null;
    }

    private function object(?int $num): string
    {
        return $num !== null && isset($this->objects[$num]) ? $this->objects[$num] : '';
    }

    /**
     * The dictionary given for /Key: inline "<< ... >>" or a referenced object.
     */
    private function subDict(string $dict, string $key): string
    {
        $p = strpos($dict, '/' . $key);
        if ($p === false) {
            return '';
        }
        $rest = ltrim(substr($dict, $p + strlen($key) + 1));
        if (strncmp($rest, '<<', 2) === 0) {
            return self::balanced($rest);
        }
        if (preg_match('/^(\d+)\s+\d+\s+R/', $rest, $m)) {
            return $this->dictPart($this->object((int) $m[1]));
        }
        return '';
    }

    /** The "<< ... >>" at the start of $s, nested dictionaries included. */
    private static function balanced(string $s): string
    {
        $depth = 0;
        $len = strlen($s);
        for ($i = 0; $i < $len - 1; $i++) {
            if ($s[$i] === '<' && $s[$i + 1] === '<') {
                $depth++;
                $i++;
            } elseif ($s[$i] === '>' && $s[$i + 1] === '>') {
                $depth--;
                $i++;
                if ($depth === 0) {
                    return substr($s, 0, $i + 1);
                }
            }
        }
        return $s;
    }

    // ------------------------------------------------------------------
    // Pages
    // ------------------------------------------------------------------

    /** Page objects in reading order (page tree from the catalogue). */
    private function pages(): array
    {
        $root = null;
        foreach ($this->objects as $num => $body) {
            if (preg_match('/\/Type\s*\/Catalog\b/', $this->dictPart($body))) {
                $root = self::ref($this->dictValue($this->dictPart($body), 'Pages'));
                break;
            }
        }
        $pages = [];
        if ($root !== null) {
            $this->collectPages($root, $pages, 0);
        }
        if (!$pages) {
            foreach ($this->objects as $num => $body) {
                if (preg_match('/\/Type\s*\/Page\b(?!s)/', $this->dictPart($body))) {
                    $pages[] = $num;
                }
            }
        }
        return array_slice($pages, 0, self::MAX_PAGES);
    }

    private function collectPages(int $num, array &$pages, int $depth): void
    {
        if ($depth > 30 || count($pages) >= self::MAX_PAGES) {
            return;
        }
        $dict = $this->dictPart($this->object($num));
        if (preg_match('/\/Type\s*\/Page\b(?!s)/', $dict)) {
            $pages[] = $num;
            return;
        }
        if (preg_match('/\/Kids\s*\[([^\]]*)\]/', $dict, $m) && preg_match_all('/(\d+)\s+\d+\s+R/', $m[1], $kids)) {
            foreach ($kids[1] as $kid) {
                $this->collectPages((int) $kid, $pages, $depth + 1);
            }
        }
    }

    /** Content of a page: its content streams joined. */
    private function pageContent(string $dict): string
    {
        $refs = [];
        if (preg_match('/\/Contents\s*\[([^\]]*)\]/', $dict, $m)) {
            preg_match_all('/(\d+)\s+\d+\s+R/', $m[1], $all);
            $refs = $all[1];
        } elseif (($r = self::ref($this->dictValue($dict, 'Contents'))) !== null) {
            $body = $this->object($r);
            // A reference to an array of streams
            if (preg_match('/^\s*\[([^\]]*)\]/', $body, $m)) {
                preg_match_all('/(\d+)\s+\d+\s+R/', $m[1], $all);
                $refs = $all[1];
            } else {
                $refs = [$r];
            }
        }
        $out = '';
        foreach ($refs as $r) {
            $out .= (string) $this->streamData($this->object((int) $r)) . "\n";
        }
        return $out;
    }

    /** Resources of a page, inherited from the page tree when missing. */
    private function resources(string $dict): string
    {
        for ($i = 0; $i < 30 && $dict !== ''; $i++) {
            $res = $this->subDict($dict, 'Resources');
            if ($res !== '') {
                return $res;
            }
            $dict = $this->dictPart($this->object(self::ref($this->dictValue($dict, 'Parent'))));
        }
        return '';
    }

    /** Font name in the page ("/F1") => decoder. */
    private function fonts(string $resources): array
    {
        $fonts = [];
        $fontDict = $this->subDict($resources, 'Font');
        if (preg_match_all('/\/([^\s\/\[\]<>()]+)\s+(\d+)\s+\d+\s+R/', $fontDict, $m, PREG_SET_ORDER)) {
            foreach ($m as $f) {
                $key = $f[2];
                if (!isset($this->fontCache[$key])) {
                    $this->fontCache[$key] = $this->fontDecoder($this->dictPart($this->object((int) $f[2])));
                }
                $fonts[$f[1]] = $this->fontCache[$key];
            }
        }
        return $fonts;
    }

    /**
     * How to turn the bytes of a string into text for one font:
     * ['bytes' => 1|2, 'map' => code => text].
     */
    private function fontDecoder(string $font): array
    {
        $two = (bool) preg_match('/\/Subtype\s*\/Type0\b/', $font);
        $map = [];
        $toUnicode = self::ref($this->dictValue($font, 'ToUnicode'));
        if ($toUnicode !== null) {
            $cmap = (string) $this->streamData($this->object($toUnicode));
            $map = self::parseCMap($cmap, $two);
        }
        // Simple fonts with /Differences: glyph names for some codes.
        if (!$two && preg_match('/\/Differences\s*\[([^\]]*)\]/', $font . $this->subDict($font, 'Encoding'), $d)) {
            $code = 0;
            foreach (preg_split('/\s+|(?=\/)/', trim($d[1])) as $tok) {
                if ($tok === '') {
                    continue;
                }
                if (ctype_digit($tok)) {
                    $code = (int) $tok;
                } elseif ($tok[0] === '/') {
                    $char = self::glyphName(substr($tok, 1));
                    if ($char !== null && !isset($map[$code])) {
                        $map[$code] = $char;
                    }
                    $code++;
                }
            }
        }
        return ['bytes' => $two ? 2 : 1, 'map' => $map] + $this->fontWidths($font, $two);
    }

    /**
     * Glyph widths of a font (1/1000 text space unit), to know where a piece
     * of text ends: /FirstChar + /Widths for simple fonts, /W and /DW of the
     * descendant CID font for Type0 fonts.
     */
    private function fontWidths(string $font, bool $two): array
    {
        $widths = [];
        $default = 500.0;
        $array = function (string $dict, string $key) {
            if (preg_match('/\/' . $key . '\s*\[/', $dict, $m, PREG_OFFSET_CAPTURE)) {
                $start = $m[0][1] + strlen($m[0][0]) - 1;
                $depth = 0;
                for ($i = $start; $i < strlen($dict); $i++) {
                    if ($dict[$i] === '[') {
                        $depth++;
                    } elseif ($dict[$i] === ']' && --$depth === 0) {
                        return substr($dict, $start + 1, $i - $start - 1);
                    }
                }
            } elseif (($r = self::ref($this->dictValue($dict, $key))) !== null) {
                $body = trim($this->object($r));
                return trim($body, '[] ');
            }
            return null;
        };
        if ($two) {
            $desc = $this->subDict($font, 'DescendantFonts');
            if ($desc === '' && preg_match('/\/DescendantFonts\s*\[\s*(\d+)\s+\d+\s+R/', $font, $m)) {
                $desc = $this->dictPart($this->object((int) $m[1]));
            } elseif (preg_match('/^\s*\[\s*(\d+)\s+\d+\s+R/', $desc, $m)) {
                $desc = $this->dictPart($this->object((int) $m[1]));
            }
            $default = (float) ($this->dictValue($desc, 'DW') ?? 1000);
            $w = $array($desc, 'W');
            if ($w !== null && preg_match_all('/\[[^\]]*\]|-?[\d.]+/', $w, $tok)) {
                $t = $tok[0];
                for ($i = 0; $i < count($t);) {
                    $first = (int) $t[$i];
                    if (isset($t[$i + 1]) && $t[$i + 1][0] === '[') {
                        preg_match_all('/-?[\d.]+/', $t[$i + 1], $list);
                        foreach ($list[0] as $k => $v) {
                            $widths[$first + $k] = (float) $v;
                        }
                        $i += 2;
                    } elseif (isset($t[$i + 2])) {
                        for ($c = $first; $c <= (int) $t[$i + 1] && $c - $first < 65536; $c++) {
                            $widths[$c] = (float) $t[$i + 2];
                        }
                        $i += 3;
                    } else {
                        break;
                    }
                }
            }
        } else {
            $first = (int) ($this->dictValue($font, 'FirstChar') ?? 0);
            $w = $array($font, 'Widths');
            if ($w !== null && preg_match_all('/-?[\d.]+/', $w, $list)) {
                foreach ($list[0] as $k => $v) {
                    $widths[$first + $k] = (float) $v;
                }
            }
            if (!$widths) {
                $default = 500.0;   // standard 14 fonts: an average width
            }
        }
        return ['widths' => $widths, 'dw' => $default];
    }

    /** ToUnicode CMap: bfchar and bfrange entries. */
    private static function parseCMap(string $cmap, bool &$two): array
    {
        $map = [];
        if (preg_match('/begincodespacerange\s*<([0-9A-Fa-f]+)>/', $cmap, $cs)) {
            $two = strlen($cs[1]) >= 4;
        }
        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]*)>/', $block, $pairs, PREG_SET_ORDER)) {
                    foreach ($pairs as $p) {
                        $map[hexdec($p[1])] = self::utf16hex($p[2]);
                    }
                }
            }
        }
        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]*>|\[[^\]]*\])/', $block, $ranges, PREG_SET_ORDER)) {
                    foreach ($ranges as $r) {
                        $lo = hexdec($r[1]);
                        $hi = min(hexdec($r[2]), $lo + 65535);
                        if ($r[3][0] === '[') {
                            preg_match_all('/<([0-9A-Fa-f]*)>/', $r[3], $list);
                            foreach ($list[1] as $i => $hex) {
                                $map[$lo + $i] = self::utf16hex($hex);
                            }
                        } else {
                            $hex = trim($r[3], '<>');
                            $base = hexdec($hex);
                            $prefix = strlen($hex) > 4 ? substr($hex, 0, -4) : '';
                            for ($c = $lo; $c <= $hi; $c++) {
                                $map[$c] = $prefix === ''
                                    ? self::codepoint($base + $c - $lo)
                                    : self::utf16hex($prefix . sprintf('%04X', hexdec(substr($hex, -4)) + $c - $lo));
                            }
                        }
                    }
                }
            }
        }
        return $map;
    }

    private static function utf16hex(string $hex): string
    {
        if ($hex === '' || strlen($hex) % 2) {
            return '';
        }
        if (strlen($hex) === 2) {
            return self::codepoint(hexdec($hex));
        }
        return (string) mb_convert_encoding((string) hex2bin(strlen($hex) % 4 ? '00' . $hex : $hex), 'UTF-8', 'UTF-16BE');
    }

    private static function codepoint(int $cp): string
    {
        return ($cp >= 0 && $cp < 0xD800) || ($cp > 0xDFFF && $cp <= 0x10FFFF) ? (string) mb_chr($cp, 'UTF-8') : '';
    }

    /** A few glyph names used in /Differences (others: the name itself if it is one letter). */
    private static function glyphName(string $name): ?string
    {
        static $names = [
            'space' => ' ', 'period' => '.', 'comma' => ',', 'hyphen' => '-', 'endash' => '–', 'emdash' => '—',
            'quoteright' => '’', 'quoteleft' => '‘', 'quotedblleft' => '“', 'quotedblright' => '”', 'fi' => 'fi',
            'fl' => 'fl', 'parenleft' => '(', 'parenright' => ')', 'colon' => ':', 'semicolon' => ';',
            'bullet' => '•', 'quotesingle' => "'", 'quotedbl' => '"', 'slash' => '/', 'ampersand' => '&',
        ];
        if (isset($names[$name])) {
            return $names[$name];
        }
        if (strlen($name) === 1) {
            return $name;
        }
        if (preg_match('/^uni([0-9A-Fa-f]{4})$/', $name, $m)) {
            return self::codepoint(hexdec($m[1]));
        }
        return null;
    }

    // ------------------------------------------------------------------
    // Text of the content streams
    // ------------------------------------------------------------------

    private function text(): string
    {
        $out = '';
        foreach ($this->pages() as $num) {
            $dict = $this->dictPart($this->object($num));
            $fonts = $this->fonts($this->resources($dict));
            $out .= $this->pageText($this->pageContent($dict), $fonts) . "\n\n";
        }
        // Tidy: spaces, at most one empty line between paragraphs.
        $out = preg_replace('/[ \t]+/u', ' ', $out);
        $out = preg_replace('/ *\n */u', "\n", $out);
        $out = preg_replace('/\n{3,}/u', "\n\n", $out);
        return trim((string) $out);
    }

    private function pageText(string $content, array $fonts): string
    {
        $out = '';
        $font = ['bytes' => 1, 'map' => [], 'widths' => [], 'dw' => 500.0];
        $size = 10.0;
        $leading = 0.0;
        $tc = 0.0;              // character spacing
        $tw = 0.0;              // word spacing
        $tz = 1.0;              // horizontal scaling
        $tmA = 1.0;             // scale of the text matrix
        $tmD = 1.0;
        $lineX = 0.0;           // start of the current text line (Td, Tm)
        $lineYPos = 0.0;
        $penX = null;           // where the last piece of text ended
        $lineY = null;          // y of the line being written out
        $lineHeight = 0.0;      // usual distance between lines, learnt from the page
        $pending = false;       // position moved since the last piece of text
        $lineEm = 0.0;          // largest font size on the line being written out
        $stack = [];
        $len = strlen($content);
        $i = 0;

        // Before a piece of text: new line, new paragraph, or a space on the same line.
        $place = function () use (&$out, &$lineY, &$lineHeight, &$size, &$tmD, &$lineX, &$lineYPos, &$penX, &$pending, &$lineEm) {
            if (!$pending) {
                return;
            }
            $pending = false;
            $em = $size * abs($tmD ?: 1.0);
            if ($lineY === null) {
                $lineY = $lineYPos;
                $penX = $lineX;
                $lineEm = $em;
                return;
            }
            $dy = abs($lineY - $lineYPos);
            // Compare with the larger of the two font sizes: a small superscript
            // ("Name¹") sits a little higher on the same line.
            $big = max($em, $lineEm);
            if ($dy < max(1.0, $big * 0.45)) {
                $lineEm = $big;
                // Same line (superscripts and subscripts included): a space when there is a gap.
                if ($penX !== null && ($lineX - $penX > $em * 0.12 || $lineX < $penX - $em * 2)) {
                    $out .= ' ';
                }
                $penX = $lineX;
                return;
            }
            $usual = $lineHeight > 0 ? $lineHeight : $big * 1.25;
            // A clearly larger gap than the usual line distance starts a paragraph.
            $out .= $dy > $usual * 1.45 ? "\n\n" : "\n";
            if ($dy >= $big * 0.8 && $dy < $big * 2.2 && ($lineHeight === 0.0 || $dy < $lineHeight)) {
                $lineHeight = $dy;
            }
            $lineY = $lineYPos;
            $penX = $lineX;
            $lineEm = $em;
        };
        $show = function (string $bytes) use (&$out, &$font, &$size, &$tc, &$tw, &$tz, &$tmA, &$penX, &$lineX) {
            $out .= self::decode($bytes, $font);
            // Move the pen by the width of the glyphs.
            $step = $font['bytes'];
            $advance = 0.0;
            for ($k = 0; $k + $step <= strlen($bytes); $k += $step) {
                $code = $step === 2 ? (ord($bytes[$k]) << 8) | ord($bytes[$k + 1]) : ord($bytes[$k]);
                $w = $font['widths'][$code] ?? $font['dw'];
                $advance += ($w / 1000 * $size + $tc + ($step === 1 && $code === 32 ? $tw : 0)) * $tz;
            }
            $penX = ($penX ?? $lineX) + $advance * $tmA;
        };

        while ($i < $len) {
            $c = $content[$i];
            if (ctype_space($c)) {
                $i++;
                continue;
            }
            if ($c === '%') {
                $nl = strpos($content, "\n", $i);
                $i = $nl === false ? $len : $nl + 1;
                continue;
            }
            if ($c === '(') {
                $stack[] = ['str', $this->literal($content, $i)];
                continue;
            }
            if ($c === '<' && ($content[$i + 1] ?? '') !== '<') {
                $end = strpos($content, '>', $i);
                $end = $end === false ? $len : $end;
                $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($content, $i + 1, $end - $i - 1));
                if (strlen($hex) % 2) {
                    $hex .= '0';
                }
                $stack[] = ['str', (string) hex2bin($hex)];
                $i = $end + 1;
                continue;
            }
            if ($c === '[') {
                $stack[] = ['['];
                $i++;
                continue;
            }
            if ($c === ']') {
                $items = [];
                while ($stack && end($stack)[0] !== '[') {
                    array_unshift($items, array_pop($stack));
                }
                array_pop($stack);
                $stack[] = ['arr', $items];
                $i++;
                continue;
            }
            if ($c === '<' || $c === '>') {
                $i += 2;   // inline dictionaries (marked content): their contents are skipped as operands
                continue;
            }
            if ($c === '/') {
                preg_match('/\/[^\s\/\[\]<>()%{}]*/A', $content, $m, 0, $i);
                $stack[] = ['name', substr($m[0], 1)];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/[+-]?(\d+\.?\d*|\.\d+)/A', $content, $m, 0, $i)) {
                $stack[] = ['num', (float) $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            preg_match('/[^\s\/\[\]<>()%{}]+/A', $content, $m, 0, $i);
            $op = $m[0] ?? $c;
            $i += max(1, strlen($op));
            $nums = [];
            foreach ($stack as $t) {
                if ($t[0] === 'num') {
                    $nums[] = $t[1];
                }
            }
            $n = count($nums);
            switch ($op) {
                case 'BI':
                    $ei = strpos($content, 'EI', $i);
                    $i = $ei === false ? $len : $ei + 2;
                    break;
                case 'Tf':
                    foreach ($stack as $t) {
                        if ($t[0] === 'name') {
                            $font = $fonts[$t[1]] ?? ['bytes' => 1, 'map' => [], 'widths' => [], 'dw' => 500.0];
                        }
                    }
                    if ($n) {
                        $size = abs($nums[$n - 1]) ?: $size;
                    }
                    break;
                case 'Tc':
                    $tc = $n ? $nums[$n - 1] : 0.0;
                    break;
                case 'Tw':
                    $tw = $n ? $nums[$n - 1] : 0.0;
                    break;
                case 'Tz':
                    $tz = $n ? $nums[$n - 1] / 100 : 1.0;
                    break;
                case 'TL':
                    $leading = $n ? $nums[$n - 1] : $leading;
                    break;
                case 'BT':
                    // A text object starts with the identity matrix.
                    $tmA = $tmD = 1.0;
                    $lineX = $lineYPos = 0.0;
                    $pending = true;
                    break;
                case 'Td':
                case 'TD':
                    if ($n >= 2) {
                        if ($op === 'TD') {
                            $leading = -$nums[$n - 1];
                        }
                        $lineX += $nums[$n - 2] * $tmA;
                        $lineYPos += $nums[$n - 1] * $tmD;
                        $pending = true;
                    }
                    break;
                case 'Tm':
                    if ($n >= 6) {
                        $tmA = $nums[$n - 6] ?: 1.0;
                        $tmD = $nums[$n - 3] ?: 1.0;
                        $lineX = $nums[$n - 2];
                        $lineYPos = $nums[$n - 1];
                        $pending = true;
                    }
                    break;
                case 'T*':
                    $lineYPos -= ($leading ?: $size * 1.2) * $tmD;
                    $pending = true;
                    break;
                case "'":
                case '"':
                    $lineYPos -= ($leading ?: $size * 1.2) * $tmD;
                    $pending = true;
                    // fall through: show the string
                case 'Tj':
                    $place();
                    foreach ($stack as $t) {
                        if ($t[0] === 'str') {
                            $show($t[1]);
                        }
                    }
                    break;
                case 'TJ':
                    $place();
                    foreach ($stack as $t) {
                        if ($t[0] !== 'arr') {
                            continue;
                        }
                        foreach ($t[1] as $part) {
                            if ($part[0] === 'str') {
                                $show($part[1]);
                            } elseif ($part[0] === 'num') {
                                // A wide negative kern is a space between words.
                                if ($part[1] < -180) {
                                    $out .= ' ';
                                }
                                $penX = ($penX ?? $lineX) - $part[1] / 1000 * $size * $tz * $tmA;
                            }
                        }
                    }
                    break;
            }
            $stack = [];
        }
        return $out;
    }

    /** A literal string "( ... )" starting at $i; moves $i past it. */
    private function literal(string $s, int &$i): string
    {
        $out = '';
        $depth = 0;
        $len = strlen($s);
        for ($i++; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $n = $s[++$i] ?? '';
                $esc = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C", '(' => '(', ')' => ')', '\\' => '\\'];
                if (isset($esc[$n])) {
                    $out .= $esc[$n];
                } elseif (ctype_digit($n) && $n < '8') {
                    $oct = $n;
                    while (strlen($oct) < 3 && isset($s[$i + 1]) && ctype_digit($s[$i + 1]) && $s[$i + 1] < '8') {
                        $oct .= $s[++$i];
                    }
                    $out .= chr(octdec($oct) & 0xFF);
                } elseif ($n === "\r") {
                    if (($s[$i + 1] ?? '') === "\n") {
                        $i++;
                    }
                } elseif ($n !== "\n") {
                    $out .= $n;
                }
                continue;
            }
            if ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                if ($depth === 0) {
                    $i++;
                    return $out;
                }
                $depth--;
            }
            $out .= $c;
        }
        return $out;
    }

    /** Bytes of a string shown with a font, as UTF-8 text. */
    private static function decode(string $bytes, array $font): string
    {
        $out = '';
        $step = $font['bytes'];
        $len = strlen($bytes);
        for ($i = 0; $i + $step <= $len; $i += $step) {
            $code = $step === 2 ? (ord($bytes[$i]) << 8) | ord($bytes[$i + 1]) : ord($bytes[$i]);
            if (isset($font['map'][$code])) {
                $out .= $font['map'][$code];
            } elseif ($step === 1) {
                $out .= (string) mb_convert_encoding(chr($code), 'UTF-8', 'Windows-1252');
            }
        }
        return $out;
    }
}
