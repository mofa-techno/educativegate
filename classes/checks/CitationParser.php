<?php

/**
 * @file classes/checks/CitationParser.php
 *
 * Author-year (APA) citations in the text and the entries of the reference
 * list, to see whether they match:
 *  - parenthetical: "(Smith, 2020)", "(Smith & Jones, 2019; Lee et al., 2021a)",
 *    "(Sari dkk., 2020, p. 5)", "(UNESCO, 2020)";
 *  - narrative: "Smith (2020)", "Smith and Jones (2019)", "Lee et al. (2021)",
 *    "Putra dan Dewi (2019)".
 * A citation and an entry match on the first author's surname (any word of
 * it, so "van der Berg" and organisations work) and the year ("2020a" too).
 */

namespace EducativeGate\checks;

class CitationParser
{
    /** Capitalised words before "(2020)" that are not authors. */
    private const NOT_AUTHORS = [
        'in', 'since', 'until', 'by', 'from', 'year', 'years', 'table', 'figure', 'fig', 'tabel', 'gambar', 'tahun',
        'sejak', 'pada', 'hingga', 'sampai', 'dalam', 'covid', 'indonesia', 'undang', 'law', 'act', 'regulation',
        'peraturan', 'nomor', 'no', 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august',
        'september', 'october', 'november', 'december', 'januari', 'februari', 'maret', 'mei', 'juni', 'juli',
        'agustus', 'oktober', 'desember', 'semester', 'grade', 'kelas', 'the', 'this', 'these', 'study', 'studies',
    ];

    /**
     * Citations in the text.
     *
     * @return list<array{key:string, year:string, label:string}>
     *         key: a word of the first author's surname (folded); label: as written
     */
    public static function citations(string $text): array
    {
        $out = [];
        $year = '(?:(?:19|20)\d{2}[a-z]?|n\.\s?d\.|t\.\s?t\.)';

        // Parenthetical: everything in brackets that holds a year, split at ";".
        if (preg_match_all('/\(([^()]{0,400}?' . $year . '[^()]{0,200})\)/u', $text, $m)) {
            foreach ($m[1] as $inside) {
                foreach (preg_split('/\s*;\s*/u', $inside) as $part) {
                    $part = preg_replace('/^(see|e\.g\.,?|cf\.|lihat|misalnya|seperti)\s+/iu', '', trim($part));
                    if (!preg_match('/^(.*?)[,\s]+(' . $year . ')/u', $part, $pm)) {
                        continue;
                    }
                    $authors = trim($pm[1], " ,");
                    if ($authors === '' || !preg_match('/^\p{Lu}/u', $authors)) {
                        continue;
                    }
                    $key = self::authorKey($authors);
                    if ($key === null) {
                        continue;
                    }
                    // "(Smith, 2019, 2020)": one author, several years
                    preg_match_all('/' . $year . '/u', substr($part, strlen($pm[1])), $years);
                    foreach ($years[0] as $y) {
                        $out[] = ['key' => $key, 'year' => self::year($y), 'label' => $authors . ', ' . $y];
                    }
                }
            }
        }

        // Narrative: "Surname (2020)", "Surname et al. (2020)", "Surname and Other (2020)".
        $name = "\\p{Lu}[\\p{L}'’-]+";
        $re = '/(' . $name . ')(?:\s+(?:et\s+al\.?|dkk\.?|(?:&|and|dan)\s+' . $name . '))?\s*\((' . $year . ')(?:,\s*(?:p|pp|hlm|h)\.\s*[\d-]+)?\)/u';
        if (preg_match_all($re, $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $key = self::fold($hit[1]);
                if (mb_strlen($key) < 2 || in_array($key, self::NOT_AUTHORS, true)) {
                    continue;
                }
                $out[] = ['key' => $key, 'year' => self::year($hit[2]), 'label' => trim(preg_replace('/\s*\(.*$/u', '', $hit[0])) . ' (' . $hit[2] . ')'];
            }
        }
        return $out;
    }

    /**
     * Entries of the reference list: first author's words and year.
     *
     * @param list<string> $entries
     * @return list<array{words:list<string>, year:?string, label:string}>
     */
    public static function references(array $entries): array
    {
        $out = [];
        foreach ($entries as $e) {
            $e = trim(preg_replace('/^\s*(\[\d+\]|\d+\.)\s*/u', '', $e));
            if (!preg_match('/\(\s*((?:19|20)\d{2}[a-z]?|n\.\s?d\.|t\.\s?t\.)[^)]*\)/u', $e, $ym, PREG_OFFSET_CAPTURE)) {
                if (!preg_match('/\b((?:19|20)\d{2}[a-z]?)\b/u', $e, $ym, PREG_OFFSET_CAPTURE)) {
                    $out[] = ['words' => [], 'first' => [], 'year' => null, 'label' => mb_substr($e, 0, 60)];
                    continue;
                }
            }
            $authorPart = trim(substr($e, 0, $ym[0][1]), " .,");
            // "Surname, A. A., & Other, B." : the first author is the part before the first comma.
            $first = preg_match('/^([^,]+),\s*\p{Lu}\./u', $authorPart, $fm) ? $fm[1] : $authorPart;
            $words = self::nameWords($first);
            // Every author of the entry: a citation may name the second author
            // ("Sagala (2018)" for "Effiyanti, T., & Sagala, G. H. (2018)").
            $all = $words;
            foreach (preg_split('/\s*(?:,|&|\band\b|\bdan\b)\s*/u', $authorPart) as $segment) {
                if (!preg_match('/^(\p{Lu}\.\s*)+$/u', trim($segment))) {
                    $all = array_merge($all, self::nameWords($segment));
                }
            }
            $year = self::year($ym[1][0]);
            $surname = $words ? trim(preg_replace('/,.*$/u', '', $first)) : mb_substr($authorPart, 0, 40);
            $out[] = ['words' => array_values(array_unique($all)), 'first' => $words, 'year' => $year, 'label' => $surname . ' (' . $ym[1][0] . ')'];
        }
        return $out;
    }

    /**
     * Compare the citations with the reference list.
     *
     * @return array{citedNotListed: list<string>, yearDiffers: list<string>, listedNotCited: list<string>, citations:int, references:int, matched:int}
     */
    public static function compare(array $citations, array $references): array
    {
        $citedNotListed = [];
        $yearDiffers = [];
        $usedRefs = [];
        $matched = 0;
        foreach ($citations as $c) {
            $found = false;
            $sameAuthor = null;
            foreach ($references as $i => $r) {
                if ($r['year'] === null || !in_array($c['key'], $r['words'], true)) {
                    continue;
                }
                if (self::sameYear($c['year'], $r['year'])) {
                    $found = true;
                    $usedRefs[$i] = true;
                } elseif ($sameAuthor === null || (in_array($c['key'], $r['first'], true) && !in_array($c['key'], $references[$sameAuthor]['first'], true))) {
                    // Prefer an entry where the cited author is the first author.
                    $sameAuthor = $i;
                }
            }
            if ($found) {
                $matched++;
            } elseif ($sameAuthor !== null) {
                // The author is in the list, with another year (or "n.d."/"t.t.").
                $usedRefs[$sameAuthor] = true;
                $yearDiffers[mb_strtolower($c['label'])] = $c['label'] . ' → ' . $references[$sameAuthor]['label'];
            } else {
                $citedNotListed[mb_strtolower($c['label'])] = $c['label'];
            }
        }
        $listedNotCited = [];
        foreach ($references as $i => $r) {
            if (!isset($usedRefs[$i]) && $r['year'] !== null && $r['words']) {
                $listedNotCited[] = $r['label'];
            }
        }
        return [
            'citedNotListed' => array_values($citedNotListed),
            'yearDiffers' => array_values($yearDiffers),
            'listedNotCited' => $listedNotCited,
            'citations' => count($citations),
            'references' => count($references),
            'matched' => $matched,
        ];
    }

    /** Publication years of the entries (n.d. and entries without a year left out). */
    public static function years(array $references): array
    {
        $years = [];
        foreach ($references as $r) {
            if ($r['year'] !== null && preg_match('/^\d{4}/', $r['year'], $y)) {
                $years[] = (int) $y[0];
            }
        }
        return $years;
    }

    /**
     * Words of a name to match on: each word ("De Neve" → "neve") and the
     * words joined ("De Cuyper" → "decuyper", as in a citation "DeCuyper").
     */
    private static function nameWords(string $name): array
    {
        $words = [];
        $joined = '';
        foreach (preg_split('/[\s.]+/u', trim($name)) as $w) {
            $f = self::fold($w);
            if ($f === '' || preg_match('/^\p{L}$/u', $f)) {
                continue;   // initials
            }
            $joined .= str_replace(['-', "'", '’'], '', $f);
            foreach (explode('-', $f) as $part) {
                if (mb_strlen($part) >= 2 && !in_array($part, ['and', 'dan', 'et', 'al', 'dkk', 'the', 'of', 'van', 'der', 'de', 'von', 'den', 'da', 'di'], true)) {
                    $words[] = $part;
                }
            }
        }
        if ($joined !== '' && !in_array($joined, $words, true)) {
            $words[] = $joined;
        }
        return $words;
    }

    /** First author of "Smith & Jones", "Lee et al.", "Sari dkk.", "UNESCO": a word to match. */
    private static function authorKey(string $authors): ?string
    {
        $first = preg_split('/\s*(?:&|\band\b|\bdan\b|,)\s*/u', $authors)[0];
        $first = trim(preg_replace('/\s+(et\s+al\.?|dkk\.?)$/iu', '', $first));
        $words = preg_split('/\s+/u', $first);
        // "DeCuyper" / "De Cuyper": the surname with its particles joined.
        $key = count($words) <= 3 ? str_replace(['-', "'", '’'], '', self::fold(implode('', $words))) : self::fold((string) end($words));
        if (count($words) > 1 && count($words) <= 3 && !preg_match('/^(van|von|de|der|den|da|di|le|la|du|del)$/i', $words[0])) {
            $key = self::fold((string) end($words));   // "Kementerian Pendidikan": the last word
        }
        if (mb_strlen($key) < 2 || in_array($key, self::NOT_AUTHORS, true) || count($words) > 8) {
            return null;
        }
        return $key;
    }

    private static function year(string $y): string
    {
        return preg_match('/^(n\.\s?d|t\.\s?t)\.$/', $y) ? 'n.d.' : strtolower($y);
    }

    /** "2020a" matches "2020a"; "2020" matches "2020", "2020a"... */
    private static function sameYear(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        return substr($a, 0, 4) === substr($b, 0, 4) && (strlen($a) === 4 || strlen($b) === 4);
    }

    /** Lower case without accents and punctuation: "Müller" → "muller". */
    public static function fold(string $s): string
    {
        $s = mb_strtolower(trim($s, " .,;:'’\"()"));
        if (class_exists('Normalizer')) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_D);
            if ($n !== false && $n !== null) {
                return (string) preg_replace('/\p{Mn}+/u', '', $n);
            }
        }
        return strtr($s, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e',
            'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'õ' => 'o', 'ø' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ş' => 's',
            'ğ' => 'g', 'ı' => 'i', 'ć' => 'c', 'č' => 'c', 'š' => 's', 'ž' => 'z', 'ł' => 'l', 'ő' => 'o', 'ű' => 'u',
        ]);
    }
}
