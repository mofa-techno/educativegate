<?php

/**
 * @file classes/checks/AuthorCountryCheck.php
 *
 * @class AuthorCountryCheck
 *
 * @brief Check 2: at least N co-authors from a country other than the journal's.
 *
 *  The declared country of each contributor is the primary data. It is
 *  cross-checked against the affiliation text and the e-mail domain; an author
 *  whose declared foreign country contradicts those is "doubtful".
 */

namespace EducativeGate\checks;

class AuthorCountryCheck
{
    public const KEY = 'authors';

    /** Words in an affiliation that point to an Indonesian institution */
    public const INDONESIA_HINTS = [
        'universitas', 'institut', 'politeknik', 'sekolah tinggi', 'stkip', 'stai', 'stie', 'iain', 'uin',
        'iain', 'iaimnu', 'madrasah', 'akademi', 'kementerian', 'dinas pendidikan', 'pesantren', 'indonesia',
        'jakarta', 'bandung', 'surabaya', 'yogyakarta', 'jogjakarta', 'semarang', 'malang', 'medan', 'makassar',
        'palembang', 'padang', 'pekanbaru', 'banjarmasin', 'pontianak', 'samarinda', 'manado', 'denpasar',
        'mataram', 'kupang', 'ambon', 'jayapura', 'banda aceh', 'aceh', 'lampung', 'bengkulu', 'jambi', 'riau',
        'surakarta', 'solo', 'purwokerto', 'jember', 'kediri', 'gorontalo', 'kendari', 'palu', 'ternate',
        'bogor', 'depok', 'bekasi', 'tangerang', 'cirebon', 'tasikmalaya', 'serang', 'banten', 'sumatera',
        'sumatra', 'jawa', 'java', 'kalimantan', 'sulawesi', 'papua', 'maluku', 'bali', 'nusa tenggara',
    ];

    /** Common country names in affiliations that differ from the ISO names */
    public const COUNTRY_ALIASES = [
        'usa' => 'US', 'u.s.a.' => 'US', 'u.s.' => 'US', 'united states of america' => 'US', 'america' => 'US',
        'uk' => 'GB', 'u.k.' => 'GB', 'england' => 'GB', 'scotland' => 'GB', 'wales' => 'GB', 'great britain' => 'GB',
        'south korea' => 'KR', 'korea' => 'KR', 'republic of korea' => 'KR', 'vietnam' => 'VN', 'viet nam' => 'VN',
        'taiwan' => 'TW', 'turkey' => 'TR', 'türkiye' => 'TR', 'turkiye' => 'TR', 'iran' => 'IR', 'russia' => 'RU',
        'laos' => 'LA', 'lao pdr' => 'LA', 'brunei' => 'BN', 'brunei darussalam' => 'BN', 'czech republic' => 'CZ',
        'czechia' => 'CZ', 'tanzania' => 'TZ', 'the netherlands' => 'NL', 'netherlands' => 'NL', 'holland' => 'NL',
        'uae' => 'AE', 'united arab emirates' => 'AE', 'hong kong' => 'HK', 'macau' => 'MO', 'macao' => 'MO',
        'palestine' => 'PS', 'syria' => 'SY', 'bolivia' => 'BO', 'venezuela' => 'VE', 'moldova' => 'MD',
        'timor-leste' => 'TL', 'timor leste' => 'TL', 'east timor' => 'TL', 'myanmar' => 'MM', 'burma' => 'MM',
        'philippines' => 'PH', 'the philippines' => 'PH', 'saudi arabia' => 'SA', 'ksa' => 'SA', 'china' => 'CN',
        'p.r. china' => 'CN', 'pr china' => 'CN', "people's republic of china" => 'CN',
    ];

    /** Words that mark a line of the author block as an affiliation */
    public const INSTITUTION_WORDS = [
        'universit', 'institut', 'college', 'school', 'faculty', 'fakultas', 'department', 'program', 'prodi',
        'academy', 'akademi', 'politeknik', 'polytechnic', 'centre', 'center', 'ministry', 'kementerian', 'sekolah',
        'stkip', 'stai', 'iain', 'uin', 'madrasah', 'education', 'pendidikan', 'teacher', 'research',
    ];

    /** Country-code TLDs that differ from the ISO alpha-2 code */
    public const TLD_TO_ISO = ['uk' => 'GB'];

    /**
     * @param array{homeCountry:string, minForeign:int, checkEmail:bool, requireOrcid:bool} $settings
     */
    public function run(Manuscript $m, array $settings): CheckResult
    {
        $home = strtoupper($settings['homeCountry'] ?? 'ID');
        $min = max(1, (int) ($settings['minForeign'] ?? 1));
        $checkEmail = (bool) ($settings['checkEmail'] ?? true);
        $requireOrcid = (bool) ($settings['requireOrcid'] ?? false);
        $homeName = $m->countryNames[$home] ?? ($home === 'ID' ? 'Indonesia' : $home);

        $rows = [];
        $foreign = 0;
        $consistent = 0;
        $countries = [];
        foreach ($m->authors as $a) {
            $country = strtoupper(trim($a['country'] ?? ''));
            $affiliation = trim($a['affiliation'] ?? '');
            $email = strtolower(trim($a['email'] ?? ''));
            $tld = self::emailCountry($email);
            $orcid = trim($a['orcid'] ?? '');
            $orcidValid = $orcid !== '' && self::isValidOrcid($orcid);

            $row = [
                'name' => $a['name'] ?? '',
                'country' => $country,
                'countryName' => $m->countryNames[$country] ?? $country,
                'affiliation' => $affiliation,
                'emailDomain' => $email !== '' && (strpos($email, '@') !== false) ? substr($email, strpos($email, '@') + 1) : '',
                'orcid' => $orcid,
                'orcidValid' => $orcidValid,
                'foreign' => false,
                'flags' => [],
                'evidence' => [],
            ];

            if ($country === '') {
                $row['flags'][] = 'noCountry';
            } elseif ($country !== $home) {
                $row['foreign'] = true;
                $foreign++;
                if ($this->affiliationLooksHome($affiliation, $home, $homeName)
                    && !$this->mentionsCountry($affiliation, $country, $m->countryNames)) {
                    $row['flags'][] = 'affiliationHome';
                }
                if ($checkEmail && $tld === $home) {
                    $row['flags'][] = 'emailHome';
                }
                if ($requireOrcid && !$orcidValid) {
                    $row['flags'][] = $orcid === '' ? 'orcidMissing' : 'orcidInvalid';
                }
                if ($checkEmail && $tld === $country) {
                    $row['evidence'][] = 'emailCountry';
                }
                if ($this->mentionsCountry($affiliation, $country, $m->countryNames)) {
                    $row['evidence'][] = 'affiliationCountry';
                }
                if ($orcidValid) {
                    $row['evidence'][] = 'orcid';
                }
                if (!$row['flags']) {
                    $consistent++;
                    $countries[] = $row['countryName'];
                }
            } else {
                // Home-country author whose e-mail suggests a foreign institution (information only).
                if ($checkEmail && $tld !== null && $tld !== $home) {
                    $row['evidence'][] = 'foreignEmailHomeCountry';
                }
            }
            $rows[] = $row;
        }

        // Authors and affiliations written in the manuscript file (author block
        // under the title). Authors sometimes list a foreign co-author there
        // but leave them out of the contributor metadata.
        $file = self::fileAuthors($m);
        $fileRows = [];
        $missing = [];
        foreach ($file as $f) {
            $f['countryName'] = $f['country'] !== '' ? ($m->countryNames[$f['country']] ?? $f['country']) : '';
            $f['foreign'] = $f['country'] !== '' && $f['country'] !== $home;
            $f['inMetadata'] = $f['name'] !== '' && self::findAuthor($f['name'], $m->authors) !== null;
            $fileRows[] = $f;
            if (!$f['foreign']) {
                continue;
            }
            // A metadata author from the same country confirms what the file says.
            foreach ($rows as $i => $row) {
                if ($row['foreign'] && $row['country'] === $f['country'] && !in_array('fileCountry', $row['evidence'], true)) {
                    $rows[$i]['evidence'][] = 'fileCountry';
                }
            }
            if (!$f['inMetadata']) {
                $missing[] = $f;
            }
        }
        $issues = [];
        foreach ($missing as $f) {
            $label = $f['name'] !== '' ? $f['name'] : $f['affiliation'];
            $where = $f['name'] !== '' ? trim($f['affiliation']) : '';
            $issues[] = ['key' => 'authorInFileOnly', 'name' => $label . ($where !== '' ? ' (' . $where . ')' : '')];
        }
        $fileForeignCountries = array_values(array_unique(array_map(function ($f) { return $f['countryName']; }, $missing)));

        $allEmailsHome = $checkEmail && $m->authors && count(array_filter(
            $m->authors,
            function ($a) use ($home) { return self::emailCountry(strtolower($a['email'] ?? '')) === $home; }
        )) === count($m->authors);

        if ($consistent >= $min && !$allEmailsHome) {
            $status = CheckResult::PASS;
        } elseif ($foreign > 0 || count($missing) >= $min) {
            // A foreign co-author only in the file: the metadata needs completing,
            // which is a revision, not a reason to decline.
            $status = CheckResult::REVISE;
        } else {
            $status = CheckResult::FAIL;
        }

        if ($foreign === 0 && $missing) {
            $summaryKey = 'plugins.generic.educativeGate.check.authors.fileOnly';
        } else {
            $summaryKey = $foreign === 0 ? 'plugins.generic.educativeGate.check.authors.none' : 'plugins.generic.educativeGate.check.authors.summary';
        }

        return new CheckResult(
            self::KEY,
            $status,
            true,
            $consistent,
            $summaryKey,
            [
                'count' => $consistent,
                'foreign' => $foreign,
                'countries' => implode(', ', array_unique($countries)),
                'min' => $min,
                'fileCount' => count($missing),
                'fileCountries' => implode(', ', $fileForeignCountries),
            ],
            [
                'authors' => $rows,
                'allEmailsHome' => $allEmailsHome,
                'homeCountry' => $home,
                'fileAuthors' => $fileRows,
                'issues' => $issues,
            ]
        );
    }

    /**
     * Country code of an e-mail address's TLD (e.g. "a@um.edu.my" => "MY"), or null for generic TLDs.
     */
    public static function emailCountry(string $email): ?string
    {
        if (!preg_match('/@[^@\s]+\.([a-z]{2})$/i', trim($email), $m)) {
            return null;
        }
        $tld = strtolower($m[1]);
        return self::TLD_TO_ISO[$tld] ?? strtoupper($tld);
    }

    /**
     * Validate an ORCID iD (format + ISO 7064 11,2 checksum). Accepts the URL form.
     */
    public static function isValidOrcid(string $orcid): bool
    {
        if (!preg_match('/(\d{4})-?(\d{4})-?(\d{4})-?(\d{3}[\dX])\s*$/i', $orcid, $m)) {
            return false;
        }
        $digits = $m[1] . $m[2] . $m[3] . $m[4];
        $total = 0;
        for ($i = 0; $i < 15; $i++) {
            $total = ($total + (int) $digits[$i]) * 2;
        }
        $check = (12 - ($total % 11)) % 11;
        $expected = $check === 10 ? 'X' : (string) $check;
        return strtoupper($digits[15]) === $expected;
    }

    /**
     * Authors written in the manuscript's author block (the lines between the
     * title and the abstract), each with the affiliation and country found
     * for them. Handles numbered affiliations ("Name1, Name2" + "1Faculty...,
     * Country") and one affiliation line under each name. When names cannot
     * be matched to affiliations, the affiliations are returned without names.
     *
     * @return list<array{name:string, affiliation:string, country:string}>
     */
    public static function fileAuthors(Manuscript $m): array
    {
        $lookup = self::countryLookup($m->countryNames);
        if (!$lookup) {
            return [];
        }
        $people = [];
        $affs = [];
        $lastNames = [];
        foreach ($m->paragraphs as $i => $p) {
            if ($i > 20) {
                break;
            }
            $line = trim(preg_replace('/\s+/u', ' ', (string) ($p['text'] ?? '')));
            if (preg_match('/^(abstract|abstrak)\b/iu', $line)) {
                break;
            }
            if ($i === 0 || $line === '' || mb_strlen($line) > 300) {
                continue;
            }
            $marker = '';
            $text = $line;
            if (preg_match('/^([0-9]{1,2}|[a-e]|\*|†)(?=\s*\p{Lu})\s*[.)]?\s*(.+)$/u', $line, $mm)) {
                $marker = $mm[1];
                $text = $mm[2];
            }
            $country = self::countryIn($text, $lookup);
            if ($country !== null && ($marker !== '' || self::looksInstitution($text))) {
                $index = count($affs);
                $affs[] = ['marker' => $marker, 'text' => $text, 'country' => $country];
                if ($marker === '') {
                    foreach ($lastNames as $k) {
                        if (!$people[$k]['markers'] && $people[$k]['aff'] === null) {
                            $people[$k]['aff'] = $index;
                        }
                    }
                }
                continue;
            }
            if (strpos($line, '@') !== false || $country !== null || self::looksInstitution($line) || strpos($line, ':') !== false) {
                continue;
            }
            $names = self::parseNames($line);
            if (!$names) {
                continue;
            }
            $lastNames = [];
            foreach ($names as $n) {
                $lastNames[] = count($people);
                $people[] = ['name' => $n['name'], 'markers' => $n['markers'], 'aff' => null];
            }
        }
        if (!$affs) {
            return [];
        }
        $out = [];
        foreach ($people as $person) {
            $aff = null;
            if ($person['aff'] !== null) {
                $aff = $affs[$person['aff']];
            } else {
                foreach ($affs as $a) {
                    if ($a['marker'] !== '' && in_array($a['marker'], $person['markers'], true)) {
                        $aff = $a;
                        break;
                    }
                }
                if (!$aff && count($affs) === 1) {
                    $aff = $affs[0];
                }
            }
            if ($aff) {
                $out[] = ['name' => $person['name'], 'affiliation' => self::stripEmail($aff['text']), 'country' => $aff['country']];
            }
        }
        if (!$out) {
            // Names could not be matched: report the affiliations alone.
            foreach ($affs as $a) {
                $out[] = ['name' => '', 'affiliation' => self::stripEmail($a['text']), 'country' => $a['country']];
            }
        }
        return $out;
    }

    /**
     * Names in one line of the author block, e.g. "Moh Fauziddin1, Nurmalina1*, A. Smith2".
     *
     * @return list<array{name:string, markers:list<string>}>
     */
    protected static function parseNames(string $line): array
    {
        $out = [];
        $line = preg_replace('/\s+(and|dan|&)\s+/iu', ', ', $line);
        foreach (preg_split('/\s*[,;]\s*(?=\p{Lu})/u', $line) as $piece) {
            $piece = trim($piece);
            if (!preg_match('/^(.*?\p{L}\.?)\s*([0-9,*†\s]*)$/u', $piece, $mm)) {
                return [];
            }
            $name = trim($mm[1]);
            $markers = array_values(array_filter(preg_split('/[\s,]+/', str_replace(['*', '†'], '', $mm[2])), 'strlen'));
            $words = preg_split('/\s+/u', $name);
            // A name: 1-6 words, each starting with a capital letter.
            if (count($words) > 6 || !preg_match('/^\p{Lu}/u', $name)) {
                return [];
            }
            foreach ($words as $w) {
                if (!preg_match('/^[\p{Lu}\p{Ll}][\p{L}\'’.-]*$/u', $w)) {
                    return [];
                }
            }
            $out[] = ['name' => $name, 'markers' => $markers];
        }
        return count($out) <= 30 ? $out : [];
    }

    /**
     * Lower-case country names (ISO names, short forms and aliases) => code.
     */
    protected static function countryLookup(array $countryNames): array
    {
        $lookup = [];
        foreach ($countryNames as $code => $name) {
            $lower = mb_strtolower((string) $name);
            $lookup[$lower] = $code;
            // "Korea, Republic of" -> "korea"; "Bolivia (Plurinational State of)" -> "bolivia"
            $short = trim(preg_replace('/\s*[,(].*$/u', '', $lower));
            if ($short !== '' && !isset($lookup[$short])) {
                $lookup[$short] = $code;
            }
        }
        foreach (self::COUNTRY_ALIASES as $alias => $code) {
            if (isset($countryNames[$code])) {
                $lookup[$alias] = $code;
            }
        }
        return $lookup;
    }

    /**
     * Country named in an affiliation: the last comma-separated part, or else
     * the right-most country name in the line.
     */
    protected static function countryIn(string $text, array $lookup): ?string
    {
        $parts = array_map('trim', explode(',', mb_strtolower($text)));
        $last = rtrim(end($parts), " .;");
        if (isset($lookup[$last])) {
            return $lookup[$last];
        }
        $best = null;
        $bestPos = -1;
        $lower = mb_strtolower($text);
        foreach ($lookup as $name => $code) {
            if (mb_strlen($name) < 4) {
                continue;
            }
            if (preg_match_all('/(?<![\p{L}])' . preg_quote($name, '/') . '(?![\p{L}])/u', $lower, $all, PREG_OFFSET_CAPTURE)) {
                $pos = end($all[0])[1];
                if ($pos > $bestPos) {
                    $bestPos = $pos;
                    $best = $code;
                }
            }
        }
        return $best;
    }

    protected static function looksInstitution(string $text): bool
    {
        $lower = mb_strtolower($text);
        foreach (self::INSTITUTION_WORDS as $w) {
            if (strpos($lower, $w) !== false) {
                return true;
            }
        }
        return false;
    }

    /** "Faculty of Education, Royal University of Phnom Penh, Cambodia" without the trailing e-mail. */
    protected static function stripEmail(string $text): string
    {
        return trim(preg_replace('/\s*[,;]?\s*\S+@\S+\s*$/u', '', $text));
    }

    /**
     * The metadata author matching a name from the file (same words, or same
     * family name and first initial), or null.
     */
    public static function findAuthor(string $name, array $authors): ?int
    {
        $norm = function ($s) {
            $s = mb_strtolower((string) $s);
            $s = preg_replace('/[^\p{L}\s]/u', ' ', $s);
            return array_values(array_filter(preg_split('/\s+/u', $s), 'strlen'));
        };
        $want = $norm($name);
        if (!$want) {
            return null;
        }
        foreach ($authors as $i => $a) {
            $have = $norm($a['name'] ?? '');
            if (!$have) {
                continue;
            }
            if ($have === $want || !array_diff($want, $have) || !array_diff($have, $want)) {
                return $i;
            }
            if (end($have) === end($want) && mb_substr($have[0], 0, 1) === mb_substr($want[0], 0, 1)) {
                return $i;
            }
        }
        return null;
    }

    protected function affiliationLooksHome(string $affiliation, string $home, string $homeName): bool
    {
        if ($affiliation === '') {
            return false;
        }
        $a = mb_strtolower($affiliation);
        if ((strpos($a, mb_strtolower($homeName)) !== false)) {
            return true;
        }
        if ($home !== 'ID') {
            return false;
        }
        foreach (self::INDONESIA_HINTS as $hint) {
            if (preg_match('/\b' . preg_quote($hint, '/') . '\b/u', $a)) {
                return true;
            }
        }
        return false;
    }

    protected function mentionsCountry(string $affiliation, string $country, array $countryNames): bool
    {
        $name = $countryNames[$country] ?? null;
        if (!$name || $affiliation === '') {
            return false;
        }
        return (bool) preg_match('/\b' . preg_quote(mb_strtolower($name), '/') . '\b/u', mb_strtolower($affiliation));
    }
}
