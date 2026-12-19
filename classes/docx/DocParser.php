<?php

/**
 * @file classes/docx/DocParser.php
 *
 * Reads a Word 97-2003 .doc file (binary, OLE compound file) in plain PHP,
 * without antiword or LibreOffice on the server. Gives the same structure
 * as DocxParser::parseFile(), so every check works on .doc as on .docx:
 *  - paragraphs (text, text without reference-manager citations, lines);
 *  - citation field codes (ADDIN ZOTERO_ITEM, ADDIN CSL_CITATION, ADDIN EN.CITE, CITATION, ...);
 *  - author / last saved by / title from the SummaryInformation stream.
 *
 * Format: [MS-CFB] for the container, [MS-DOC] for the WordDocument stream
 * (FIB, the piece table in the Clx of the table stream).
 */

namespace EducativeGate\docx;

class DocParser
{
    private const FREESECT = 0xFFFFFFFF;
    private const ENDOFCHAIN = 0xFFFFFFFE;

    /** @var string */
    private $data;
    /** @var int */
    private $sectorSize;
    /** @var int */
    private $miniSectorSize;
    /** @var int */
    private $miniCutoff;
    /** @var list<int> */
    private $fat = [];
    /** @var list<int> */
    private $miniFat = [];
    /** @var string */
    private $miniStream = '';
    /** @var array<string,array{start:int,size:int}> stream name => entry */
    private $entries = [];

    /**
     * Parse a .doc file.
     *
     * @return array same keys as DocxParser::parseFile()
     *
     * @throws \RuntimeException when the file is not a readable Word 97-2003 document
     */
    public static function parseFile(string $path): array
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new \RuntimeException('Cannot read the file');
        }
        return self::parseString($data);
    }

    public static function parseString(string $data): array
    {
        $cfb = new self($data);
        $word = $cfb->stream('WordDocument');
        if ($word === null || strlen($word) < 0x200) {
            throw new \RuntimeException('No WordDocument stream: not a Word 97-2003 file');
        }
        if (self::u16($word, 0) !== 0xA5EC) {
            throw new \RuntimeException('Unknown Word file format');
        }
        $flags = self::u16($word, 0x0A);
        if ($flags & 0x0100) {
            throw new \RuntimeException('The .doc file is password protected');
        }
        $table = $cfb->stream(($flags & 0x0200) ? '1Table' : '0Table');
        if ($table === null) {
            throw new \RuntimeException('No table stream');
        }

        // FIB: base (32 bytes), csw + rgW, cslw + rgLw, cbRgFcLcb + rgFcLcb.
        $pos = 32;
        $csw = self::u16($word, $pos);
        $pos += 2 + $csw * 2;
        $cslw = self::u16($word, $pos);
        $rgLw = $pos + 2;
        $pos = $rgLw + $cslw * 4;
        $rgFcLcb = $pos + 2;
        $ccpText = self::u32($word, $rgLw + 3 * 4);
        $fcClx = self::u32($word, $rgFcLcb + 33 * 8);
        $lcbClx = self::u32($word, $rgFcLcb + 33 * 8 + 4);
        if ($lcbClx === 0 || $fcClx + $lcbClx > strlen($table)) {
            throw new \RuntimeException('No piece table');
        }

        $text = self::mainText($word, substr($table, $fcClx, $lcbClx), $ccpText);
        $result = self::buildParagraphs($text);
        $result['footnotes'] = [];
        $summary = $cfb->stream("\x05SummaryInformation");
        $result['properties'] = $summary !== null ? self::summaryProperties($summary) : [];
        return $result;
    }

    // ------------------------------------------------------------------
    // Compound file (OLE)
    // ------------------------------------------------------------------

    private function __construct(string $data)
    {
        if (strlen($data) < 512 || substr($data, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            throw new \RuntimeException('Not an OLE compound file');
        }
        $this->data = $data;
        $this->sectorSize = 1 << self::u16($data, 0x1E);
        $this->miniSectorSize = 1 << self::u16($data, 0x20);
        $this->miniCutoff = self::u32($data, 0x38);
        if ($this->sectorSize !== 512 && $this->sectorSize !== 4096) {
            throw new \RuntimeException('Unsupported sector size');
        }

        // FAT sectors: 109 in the header, the rest in the DIFAT chain.
        $fatSectors = [];
        for ($i = 0; $i < 109; $i++) {
            $s = self::u32($data, 0x4C + $i * 4);
            if ($s !== self::FREESECT && $s !== self::ENDOFCHAIN) {
                $fatSectors[] = $s;
            }
        }
        $difat = self::u32($data, 0x44);
        $perSector = intdiv($this->sectorSize, 4) - 1;
        $guard = 0;
        while ($difat !== self::ENDOFCHAIN && $difat !== self::FREESECT && $guard++ < 10000) {
            $sector = $this->sector($difat);
            for ($i = 0; $i < $perSector; $i++) {
                $s = self::u32($sector, $i * 4);
                if ($s !== self::FREESECT && $s !== self::ENDOFCHAIN) {
                    $fatSectors[] = $s;
                }
            }
            $difat = self::u32($sector, $perSector * 4);
        }
        foreach ($fatSectors as $s) {
            $sector = $this->sector($s);
            $this->fat = array_merge($this->fat, array_values(unpack('V*', $sector)));
        }

        // Directory.
        $dir = $this->chain(self::u32($data, 0x30));
        $rootStart = null;
        $rootSize = 0;
        for ($off = 0; $off + 128 <= strlen($dir); $off += 128) {
            $nameLen = self::u16($dir, $off + 0x40);
            $type = ord($dir[$off + 0x42]);
            if ($nameLen < 2 || $type === 0) {
                continue;
            }
            $name = self::utf16(substr($dir, $off, $nameLen - 2));
            $start = self::u32($dir, $off + 0x74);
            $size = self::u32($dir, $off + 0x78);
            if ($type === 5) {
                $rootStart = $start;
                $rootSize = $size;
            } elseif ($type === 2 && !isset($this->entries[$name])) {
                $this->entries[$name] = ['start' => $start, 'size' => $size];
            }
        }

        // Mini stream (holds the streams smaller than the cutoff).
        if ($rootStart !== null && $rootStart !== self::ENDOFCHAIN) {
            $this->miniStream = substr($this->chain($rootStart), 0, $rootSize);
            $miniFatStart = self::u32($data, 0x3C);
            if ($miniFatStart !== self::ENDOFCHAIN && $miniFatStart !== self::FREESECT) {
                $this->miniFat = array_values(unpack('V*', $this->chain($miniFatStart)));
            }
        }
    }

    private function sector(int $n): string
    {
        $s = substr($this->data, ($n + 1) * $this->sectorSize, $this->sectorSize);
        return str_pad($s, $this->sectorSize, "\0");
    }

    private function chain(int $start): string
    {
        $out = '';
        $seen = [];
        for ($s = $start; $s !== self::ENDOFCHAIN && $s !== self::FREESECT && isset($this->fat[$s]); $s = $this->fat[$s]) {
            if (isset($seen[$s])) {
                break;
            }
            $seen[$s] = true;
            $out .= $this->sector($s);
        }
        return $out;
    }

    private function stream(string $name): ?string
    {
        if (!isset($this->entries[$name])) {
            return null;
        }
        $e = $this->entries[$name];
        if ($e['size'] < $this->miniCutoff) {
            $out = '';
            $seen = [];
            for ($s = $e['start']; $s !== self::ENDOFCHAIN && $s !== self::FREESECT && isset($this->miniFat[$s]); $s = $this->miniFat[$s]) {
                if (isset($seen[$s])) {
                    break;
                }
                $seen[$s] = true;
                $out .= substr($this->miniStream, $s * $this->miniSectorSize, $this->miniSectorSize);
            }
            return substr($out, 0, $e['size']);
        }
        return substr($this->chain($e['start']), 0, $e['size']);
    }

    // ------------------------------------------------------------------
    // Text
    // ------------------------------------------------------------------

    /**
     * Text of the main document (character positions 0 .. ccpText) as UTF-8,
     * read piece by piece from the piece table.
     */
    private static function mainText(string $word, string $clx, int $ccpText): string
    {
        $pos = 0;
        $len = strlen($clx);
        // Skip the Prc entries (formatting), then read the Pcdt (piece table).
        while ($pos < $len && ord($clx[$pos]) === 0x01) {
            $pos += 3 + self::u16($clx, $pos + 1);
        }
        if ($pos >= $len || ord($clx[$pos]) !== 0x02) {
            throw new \RuntimeException('No piece table');
        }
        $lcb = self::u32($clx, $pos + 1);
        $plc = substr($clx, $pos + 5, $lcb);
        $n = intdiv($lcb - 4, 12);
        $out = '';
        for ($i = 0; $i < $n; $i++) {
            $cpStart = self::u32($plc, $i * 4);
            $cpEnd = self::u32($plc, ($i + 1) * 4);
            if ($cpStart >= $ccpText) {
                break;
            }
            $cpEnd = min($cpEnd, $ccpText);
            $count = $cpEnd - $cpStart;
            if ($count <= 0) {
                continue;
            }
            $fcRaw = self::u32($plc, ($n + 1) * 4 + $i * 8 + 2);
            if ($fcRaw & 0x40000000) {
                // Compressed: one byte per character, Windows-1252.
                $bytes = substr($word, intdiv($fcRaw & 0x3FFFFFFF, 2), $count);
                $out .= self::cp1252($bytes);
            } else {
                $bytes = substr($word, $fcRaw, $count * 2);
                $out .= self::utf16($bytes);
            }
        }
        return $out;
    }

    /**
     * Paragraphs, lines and citation fields from the document text.
     * Special characters: \r paragraph end, \x07 table cell/row end, \x0C page or
     * section break, \x0B line break, \x13 field begin, \x14 field separator,
     * \x15 field end; other control characters (pictures, note marks) are dropped.
     */
    private static function buildParagraphs(string $text): array
    {
        $paragraphs = [];
        $citations = [];
        $bibliographies = [];
        $otherFields = 0;
        $fields = [];          // stack: ['instr' => string, 'inResult' => bool]
        $para = ['text' => '', 'manualText' => '', 'raw' => ''];

        $close = function () use (&$para, &$paragraphs) {
            $lines = [];
            foreach (explode("\n", $para['raw']) as $line) {
                $line = self::space($line);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            $paragraphs[] = [
                'text' => self::space($para['text']),
                'manualText' => self::space($para['manualText']),
                'style' => '',
                'lines' => $lines,
            ];
            $para = ['text' => '', 'manualText' => '', 'raw' => ''];
        };

        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($chars as $ch) {
            switch ($ch) {
                case "\x13":
                    $fields[] = ['instr' => '', 'inResult' => false];
                    continue 2;
                case "\x14":
                    if ($fields) {
                        $fields[count($fields) - 1]['inResult'] = true;
                    }
                    continue 2;
                case "\x15":
                    if ($fields) {
                        $field = array_pop($fields);
                        $c = DocxParser::classifyInstruction($field['instr']);
                        if ($c['type'] === 'citation') {
                            $citations[] = ['manager' => $c['manager'], 'source' => 'field'];
                        } elseif ($c['type'] === 'bibliography') {
                            $bibliographies[] = $c['manager'];
                        } elseif (trim($field['instr']) !== '') {
                            $otherFields++;
                        }
                    }
                    continue 2;
            }
            // Instruction text of a field (e.g. "ADDIN ZOTERO_ITEM CSL_CITATION {...}").
            if ($fields && !$fields[count($fields) - 1]['inResult']) {
                $fields[count($fields) - 1]['instr'] .= $ch;
                continue;
            }
            if ($ch === "\r" || $ch === "\x07" || $ch === "\x0C") {
                $close();
                continue;
            }
            if ($ch === "\x0B" || $ch === "\x0E") {
                $para['text'] .= ' ';
                $para['manualText'] .= ' ';
                $para['raw'] .= "\n";
                continue;
            }
            if ($ch === "\t" || $ch === "\u{00A0}") {
                $ch = ' ';
            } elseif ($ch === "\x1E") {
                $ch = '-';
            } elseif (ord($ch[0]) < 0x20 || $ch === "\x1F") {
                continue;
            }
            $para['text'] .= $ch;
            $para['raw'] .= $ch;
            if (!self::insideCitation($fields)) {
                $para['manualText'] .= $ch;
            }
        }
        if ($para['text'] !== '' || $para['raw'] !== '') {
            $close();
        }
        return [
            'paragraphs' => $paragraphs,
            'citations' => $citations,
            'bibliographies' => $bibliographies,
            'otherFields' => $otherFields,
        ];
    }

    private static function insideCitation(array $fields): bool
    {
        foreach ($fields as $field) {
            $type = DocxParser::classifyInstruction($field['instr'])['type'];
            if ($type === 'citation' || $type === 'bibliography') {
                return true;
            }
        }
        return false;
    }

    /**
     * Title, author and last saved by from the SummaryInformation property set.
     *
     * @return array<string,string> keys as DocxParser::parseCoreProperties()
     */
    private static function summaryProperties(string $s): array
    {
        if (strlen($s) < 48) {
            return [];
        }
        $section = self::u32($s, 44);
        if ($section + 8 > strlen($s)) {
            return [];
        }
        $count = self::u32($s, $section + 4);
        $codePage = 1252;
        $raw = [];
        for ($i = 0; $i < $count && $i < 64; $i++) {
            $id = self::u32($s, $section + 8 + $i * 8);
            $off = $section + self::u32($s, $section + 12 + $i * 8);
            if ($off + 8 > strlen($s)) {
                continue;
            }
            $type = self::u32($s, $off);
            if ($id === 1 && $type === 2) {
                $codePage = self::u16($s, $off + 4);
            } elseif ($type === 0x1E && in_array($id, [2, 4, 8], true)) {
                $raw[$id] = rtrim(substr($s, $off + 8, self::u32($s, $off + 4)), "\0");
            }
        }
        $names = [2 => 'title', 4 => 'creator', 8 => 'lastModifiedBy'];
        $out = [];
        foreach ($raw as $id => $value) {
            $value = $codePage === 65001 ? $value : self::cp1252($value);
            if (trim($value) !== '') {
                $out[$names[$id]] = trim($value);
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private static function u16(string $s, int $off): int
    {
        return $off + 2 <= strlen($s) ? unpack('v', $s, $off)[1] : 0;
    }

    private static function u32(string $s, int $off): int
    {
        return $off + 4 <= strlen($s) ? unpack('V', $s, $off)[1] : 0;
    }

    private static function utf16(string $s): string
    {
        return (string) mb_convert_encoding($s, 'UTF-8', 'UTF-16LE');
    }

    private static function cp1252(string $s): string
    {
        return (string) mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }

    private static function space(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }
}
