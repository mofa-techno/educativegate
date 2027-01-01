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
        // Indonesian names (not those that are also language names, e.g. "Bahasa Inggris")
        'amerika serikat' => 'US', 'korea selatan' => 'KR', 'tiongkok' => 'CN', 'filipina' => 'PH',
        'arab saudi' => 'SA', 'mesir' => 'EG', 'selandia baru' => 'NZ', 'singapura' => 'SG', 'kamboja' => 'KH',
        'uni emirat arab' => 'AE',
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
        $accepted = [];
        $rejected = [];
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
                    && !$this->mentionsCountry($affiliation, $country, $m->countryNames)
                    && self::placeCountry($affiliation, $m->countryNames) !== $country) {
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
                // A missing ORCID is reported with the author details; it does not make
                // the author less foreign.
                $problems = array_values(array_diff($row['flags'], ['orcidMissing', 'orcidInvalid']));
                if (!$problems) {
                    $consistent++;
                    $countries[] = $row['countryName'];
                    $accepted[] = $row['name'] . ' (' . $row['countryName'] . ')';
                }
                foreach ($problems as $problem) {
                    $rejected[] = ['key' => $problem === 'emailHome' ? 'foreignEmailHome' : 'foreignAffiliationHome',
                        'name' => $row['name'] . ' (' . $row['countryName'] . ')', 'affiliation' => $affiliation];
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
        // Why a declared foreign author does not count, when that leaves too few.
        if ($consistent < $min) {
            $issues = array_merge($rejected, $issues);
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
            $summaryKey = $foreign === 0 ? 'plugins.generic.educativeGate.check.authors.none'
                : ($accepted ? 'plugins.generic.educativeGate.check.authors.found' : 'plugins.generic.educativeGate.check.authors.summary');
        }

        return new CheckResult(
            self::KEY,
            $status,
            true,
            $consistent,
            $summaryKey,
            [
                'count' => $consistent,
                'names' => implode(', ', $accepted),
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
     * Places and institution words that point to a country when an
     * affiliation names no country (e.g. "Universiti Malaya, Kuala Lumpur").
     * Used only after the country names and the e-mail domain.
     */
    public const PLACE_HINTS = [
        'universiti' => 'MY', 'institut pendidikan guru' => 'MY', 'darulaman' => 'MY', 'darul aman' => 'MY', 'kuala lumpur' => 'MY', 'selangor' => 'MY', 'shah alam' => 'MY', 'putrajaya' => 'MY',
        'penang' => 'MY', 'pulau pinang' => 'MY', 'johor' => 'MY', 'sabah' => 'MY', 'sarawak' => 'MY', 'perak' => 'MY',
        'kedah' => 'MY', 'kelantan' => 'MY', 'terengganu' => 'MY', 'pahang' => 'MY', 'negeri sembilan' => 'MY',
        'melaka' => 'MY', 'perlis' => 'MY', 'bangi' => 'MY', 'serdang' => 'MY', 'skudai' => 'MY',
        'bangkok' => 'TH', 'chiang mai' => 'TH', 'khon kaen' => 'TH', 'songkhla' => 'TH', 'hat yai' => 'TH',
        'pattani' => 'TH', 'phitsanulok' => 'TH', 'mahasarakham' => 'TH', 'nakhon' => 'TH', 'yala' => 'TH',
        'manila' => 'PH', 'quezon city' => 'PH', 'cebu' => 'PH', 'davao' => 'PH', 'mindanao' => 'PH', 'luzon' => 'PH',
        'phnom penh' => 'KH', 'siem reap' => 'KH', 'hanoi' => 'VN', 'ho chi minh' => 'VN', 'da nang' => 'VN', 'hue' => 'VN',
        'bandar seri begawan' => 'BN', 'dili' => 'TL', 'yangon' => 'MM', 'vientiane' => 'LA',
        'dhaka' => 'BD', 'karachi' => 'PK', 'lahore' => 'PK', 'islamabad' => 'PK', 'new delhi' => 'IN', 'mumbai' => 'IN',
        'tokyo' => 'JP', 'osaka' => 'JP', 'kyoto' => 'JP', 'seoul' => 'KR', 'busan' => 'KR', 'beijing' => 'CN',
        'shanghai' => 'CN', 'taipei' => 'TW', 'riyadh' => 'SA', 'jeddah' => 'SA', 'cairo' => 'EG', 'istanbul' => 'TR',
        'ankara' => 'TR', 'tehran' => 'IR', 'baghdad' => 'IQ', 'amman' => 'JO', 'lagos' => 'NG', 'nairobi' => 'KE',
        'sydney' => 'AU', 'melbourne' => 'AU', 'brisbane' => 'AU', 'perth' => 'AU', 'auckland' => 'NZ', 'london' => 'GB',
    ];

    /** One academic degree, written after a name ("M.Pd.", "PhD") */
    private const DEGREE = '/^(ph\.?d|ed\.?d|m\.?(pd|ed|a|sc|si|hum|kom|ag|psi|m|t|phil|kes)|s\.?(pd|si|ag|e|h|kom|psi|hum|s|t|sos|kep)'
        . '|b\.?(a|sc|ed)|mba|lc|dr|drs|dra|ir)\.?,?$/iu';

    /** Lower-case words that can be part of a name */
    private const NAME_PARTICLES = [
        'bin', 'binti', 'bt', 'van', 'von', 'der', 'den', 'de', 'del', 'della', 'da', 'das', 'dos', 'do', 'du', 'di',
        'la', 'le', 'al', 'el', 'ibn', 'abu', 'y', 'e', 'ter', 'ten', "d'", 'st',
    ];

    /** Is the line after $lineNo (or the one after it) an affiliation or an e-mail address? */
    private static function affiliationFollows(array $lines, int $lineNo, array $lookup): bool
    {
        foreach ([$lineNo + 1, $lineNo + 2] as $n) {
            if (!isset($lines[$n])) {
                return false;
            }
            [, $text] = self::splitMarker($lines[$n]);
            if (strpos($text, '@') !== false || self::looksInstitution($text) || self::countryIn($text, $lookup) !== null) {
                return true;
            }
            if ($n === $lineNo + 1 && trim($text) !== '' && !preg_match('/^\(?\s*(orcid|https?:)/iu', $text)) {
                return false;
            }
        }
        return false;
    }

    /** Words that never belong to a person's name: a line with one of them is not a list of authors. */
    private const NOT_NAME_WORDS = [
        'author', 'authors', 'corresponding', 'correspondence', 'penulis', 'korespondensi', 'email', 'e-mail',
        'received', 'revised', 'accepted', 'published', 'available', 'online', 'doi', 'volume', 'vol', 'issue',
        'no', 'page', 'pages', 'abstract', 'abstrak', 'keywords', 'keyword', 'journal', 'jurnal', 'article',
        'artikel', 'review', 'research', 'paper', 'original', 'education', 'pendidikan', 'ilmiah', 'issn',
        'copyright', 'license', 'licensed', 'creative', 'commons', 'open', 'access', 'introduction', 'pendahuluan',
    ];

    /** One title, written before a name ("Dr.", "Prof.", "Assoc.") */
    private const TITLE = '/^(assoc|associate|assist|assistant|prof|professor|dr|drs|dra|hj|ir|mr|mrs|ms)\.?$/iu';

    /**
     * Authors written in the manuscript's author block (the lines between the
     * title and the abstract), each with the affiliation and country found
     * for them. Reads the lines of each paragraph (Shift+Enter line breaks,
     * text boxes, PDF lines) and the footnotes put on author names. Handles
     * numbered affiliations ("Name1, Name2" + "1Faculty..., Country"), one
     * affiliation line under each name, and affiliations without a country
     * name (country from the e-mail domain, the city, or "Universiti").
     * When names cannot be matched to affiliations, the affiliations are
     * returned without names.
     *
     * @return list<array{name:string, affiliation:string, country:string}>
     */
    public static function fileAuthors(Manuscript $m): array
    {
        $lookup = self::countryLookup($m->countryNames);
        if (!$lookup) {
            return [];
        }
        ['people' => $people, 'affs' => $affs] = self::readAuthorBlock($m, $lookup);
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
            $country = $aff ? $aff['country'] : null;
            $emailCountry = $person['email'] !== '' ? self::emailCountry($person['email']) : null;
            if ($country === null && $emailCountry !== null) {
                $country = $emailCountry;
            }
            if ($country === null) {
                continue;
            }
            $affiliation = $aff ? self::stripEmail($aff['text']) : substr($person['email'], strpos($person['email'], '@') + 1);
            $out[] = ['name' => $person['name'], 'affiliation' => $affiliation, 'country' => $country];
        }
        if (!$out) {
            // Names could not be matched: report the affiliations alone.
            foreach ($affs as $a) {
                if ($a['country'] !== null) {
                    $out[] = ['name' => '', 'affiliation' => self::stripEmail($a['text']), 'country' => $a['country']];
                }
            }
        }
        return $out;
    }

    /**
     * Every author name written in the manuscript's author block, whether or
     * not a country can be found for it (to compare with the Contributors).
     *
     * @return list<string>
     */
    public static function fileAuthorNames(Manuscript $m): array
    {
        $names = [];
        foreach (self::readAuthorBlock($m, self::countryLookup($m->countryNames))['people'] as $p) {
            $key = mb_strtolower($p['name']);
            if (!isset($names[$key])) {
                $names[$key] = $p['name'];
            }
        }
        return array_values($names);
    }

    /**
     * Names and affiliations of the author block (see fileAuthors()).
     *
     * @return array{people: list<array>, affs: list<array>}
     */
    private static function readAuthorBlock(Manuscript $m, array $lookup): array
    {
        $home = 'ID';
        $people = [];
        $affs = [];
        $lastNames = [];
        $lastAff = null;
        $blockLines = self::authorBlockLines($m);
        foreach ($blockLines as $lineNo => $line) {
            if (mb_strlen($line) > 300) {
                continue;
            }
            [$marker, $text] = self::splitMarker($line);
            // E-mail addresses: their country domain stands in for a missing country.
            $emails = [];
            if (preg_match_all('/[^\s@,;:()<>\[\]]+@[^\s@,;:()<>\[\]]+\.[a-z]{2,}/iu', $text, $em)) {
                $emails = array_map(function ($e) { return rtrim($e, '.'); }, $em[0]);
            }
            $clean = $emails ? self::withoutEmails($text) : $text;
            if ($emails && $clean === '') {
                // An e-mail line: completes the affiliation with the same marker, or the last one.
                foreach ($emails as $e) {
                    $code = self::emailCountry(strtolower($e));
                    $target = $marker !== '' ? self::affByMarker($affs, $marker) : $lastAff;
                    if ($target !== null && $affs[$target]['country'] === null && $code !== null) {
                        $affs[$target]['country'] = $code;
                    }
                    if ($marker === '' && count($lastNames) === 1 && $people[$lastNames[0]]['email'] === '') {
                        $people[$lastNames[0]]['email'] = strtolower($e);
                    }
                }
                continue;
            }
            $country = self::countryIn($clean, $lookup);
            $institution = self::looksInstitution($clean);
            if ($institution || ($country !== null && $marker !== '')) {
                $lastAff = count($affs);
                if ($country === null) {
                    foreach ($emails as $e) {
                        $country = $country ?? self::emailCountry(strtolower($e));
                    }
                }
                $affs[] = ['marker' => $marker, 'text' => $clean, 'country' => $country];
                if ($marker === '') {
                    foreach ($lastNames as $k) {
                        if (!$people[$k]['markers'] && $people[$k]['aff'] === null) {
                            $people[$k]['aff'] = $lastAff;
                        }
                    }
                }
                continue;
            }
            if ($country !== null) {
                // "Kuala Lumpur, Malaysia" on its own line: the address of the affiliation above.
                if ($lastAff !== null && $affs[$lastAff]['country'] === null) {
                    $affs[$lastAff]['country'] = $country;
                    $affs[$lastAff]['text'] .= ', ' . $clean;
                }
                continue;
            }
            if (strpos($clean, ':') !== false) {
                continue;
            }
            $names = self::parseNames(self::withoutOrcid($clean));
            if (!$names) {
                continue;
            }
            // One name with no comma and no affiliation number could be a short
            // title line: keep it only when an affiliation or an e-mail follows.
            if (count($names) === 1 && !$names[0]['markers'] && strpos($clean, ',') === false
                && !self::affiliationFollows($blockLines, $lineNo, $lookup)) {
                continue;
            }
            $lastNames = [];
            $lastAff = null;
            foreach ($names as $n) {
                $lastNames[] = count($people);
                $people[] = ['name' => $n['name'], 'markers' => $n['markers'], 'aff' => null, 'email' => ''];
            }
            if (count($names) === 1 && $emails) {
                $people[$lastNames[0]]['email'] = strtolower($emails[0]);
            }
        }

        // Affiliations still without a country: place names, then the journal's own country.
        foreach ($affs as $i => $a) {
            if ($a['country'] === null) {
                $affs[$i]['country'] = self::placeCountry($a['text'], $m->countryNames)
                    ?? (self::looksHome($a['text'], $home) ? $home : null);
            }
        }
        return ['people' => $people, 'affs' => $affs];
    }

    /**
     * Lines of the author block: after the title, up to the abstract (or the
     * keywords), at most 60 lines. Superscript digits become plain digits; a
     * footnote on a name becomes a marker "§ID" and its text is added as a
     * line "§ID text" right after, like a numbered affiliation.
     *
     * @return list<string>
     */
    public static function authorBlockLines(Manuscript $m): array
    {
        $out = [];
        $title = true;
        foreach ($m->paragraphs as $p) {
            $lines = isset($p['lines']) && is_array($p['lines']) ? $p['lines'] : [(string) ($p['text'] ?? '')];
            foreach ($lines as $line) {
                $line = self::normalizeLine((string) $line);
                if (trim(preg_replace('/\{(fn|en):[^}]*\}/', '', $line)) === '') {
                    continue;
                }
                if (preg_match('/^(abstract|abstrak|keywords?|key\s+words|kata\s+kunci)\b/iu', $line)) {
                    return $out;
                }
                if ($title) {
                    $title = false;
                    continue;
                }
                if (count($out) >= 60) {
                    return $out;
                }
                $notes = [];
                if (preg_match_all('/\{(fn|en):([^}]*)\}/', $line, $refs, PREG_SET_ORDER)) {
                    foreach ($refs as $ref) {
                        $mark = ($ref[1] === 'en' ? '§§' : '§') . preg_replace('/\D/', '', $ref[2]);
                        $line = str_replace($ref[0], $mark, $line);
                        $key = $ref[1] . ':' . $ref[2];
                        if (isset($m->footnotes[$key])) {
                            $notes[] = $mark . ' ' . self::normalizeLine($m->footnotes[$key]);
                        }
                    }
                }
                $out[] = trim($line);
                foreach ($notes as $n) {
                    $out[] = $n;
                }
            }
        }
        return $out;
    }

    /** Superscript digits and odd asterisks as plain characters; one space between words. */
    protected static function normalizeLine(string $line): string
    {
        $line = strtr($line, [
            '⁰' => '0', '¹' => '1', '²' => '2', '³' => '3', '⁴' => '4', '⁵' => '5', '⁶' => '6', '⁷' => '7',
            '⁸' => '8', '⁹' => '9', '∗' => '*', '＊' => '*', "\u{00A0}" => ' ',
        ]);
        // Symbol-font marks (an envelope for the corresponding author...) come out as
        // private-use characters: drop them.
        $line = preg_replace('/[\x{E000}-\x{F8FF}\x{F0000}-\x{FFFFD}]/u', '', $line);
        return trim(preg_replace('/\s+/u', ' ', $line));
    }

    /**
     * Marker in front of an affiliation ("1Faculty", "(1) Faculty", "a) School", "§3 University").
     *
     * @return array{0:string, 1:string} [marker, text]
     */
    protected static function splitMarker(string $line): array
    {
        if (preg_match('/^(§§?[0-9]+)\s*(.+)$/u', $line, $mm)) {
            return [$mm[1], trim($mm[2])];
        }
        if (preg_match('/^[(\[]([0-9]{1,2}|[a-e])[)\]]\s*(.+)$/u', $line, $mm)) {
            // "(1) Faculty ..." or "[1] Faculty ..."
            return [$mm[1], trim($mm[2])];
        }
        if (preg_match('/^([0-9]{1,2}|[a-e]|\*|†)(?=\s*\p{Lu})\s*[.)]?\s*(.+)$/u', $line, $mm)) {
            return [$mm[1], trim($mm[2])];
        }
        return ['', $line];
    }

    protected static function affByMarker(array $affs, string $marker): ?int
    {
        foreach ($affs as $i => $a) {
            if ($a['marker'] === $marker) {
                return $i;
            }
        }
        return null;
    }

    /** The line without e-mail addresses and their labels ("Email:", "Corresponding author:"). */
    protected static function withoutEmails(string $text): string
    {
        $t = preg_replace('/[^\s@,;:()<>\[\]]+@[^\s@,;:()<>\[\]]+\.[a-z]{2,}\.?/iu', '', $text);
        $t = preg_replace('/\b(e-?mail|email|corresponding(\s+authors?)?|correspondence|correspondent|contact|korespondensi|penulis\s+korespondensi|surel)\s*:?/iu', '', $t);
        $t = preg_replace('/\(\s*\)|\[\s*\]|<\s*>/u', '', $t);
        return trim(preg_replace('/\s+/u', ' ', $t), " \t,;:-–|");
    }

    protected static function withoutOrcid(string $text): string
    {
        $t = preg_replace('#(https?://)?(www\.)?orcid\.org/\S+|\b\d{4}-\d{4}-\d{4}-\d{3}[\dX]\b|\borcid\b:?#iu', '', $text);
        return trim(preg_replace('/\s+/u', ' ', $t), " \t,;:-–|()");
    }

    /** Country from a place or institution word in an affiliation that names no country. */
    protected static function placeCountry(string $text, array $countryNames): ?string
    {
        $lower = mb_strtolower($text);
        foreach (self::PLACE_HINTS as $place => $code) {
            if (isset($countryNames[$code]) && preg_match('/(?<![\p{L}])' . preg_quote($place, '/') . '(?![\p{L}])/u', $lower)) {
                return $code;
            }
        }
        return null;
    }

    protected static function looksHome(string $text, string $home): bool
    {
        if ($home !== 'ID') {
            return false;
        }
        $lower = mb_strtolower($text);
        foreach (self::INDONESIA_HINTS as $hint) {
            if (preg_match('/(?<![\p{L}])' . preg_quote($hint, '/') . '(?![\p{L}])/u', $lower)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Names in one line of the author block, e.g. "Moh Fauziddin1, Nurmalina1*, A. Smith2".
     * Titles before a name and degrees after it are left out.
     *
     * @return list<array{name:string, markers:list<string>}>
     */
    protected static function parseNames(string $line): array
    {
        $out = [];
        $line = preg_replace('/\s+(and|dan|&)\s+/iu', ', ', $line);
        // A comma forgotten after the markers: "Nono H. Yoenanto2 Fitri Andriani3".
        $line = preg_replace('/(\p{L}\.?)((?:[0-9]{1,2}|[*†‡✉⁎])[0-9,*†‡✉⁎()]*)\s+(?=\p{Lu})/u', '$1$2, ', $line);
        foreach (preg_split('/\s*[,;]\s*(?=[\p{Lu}§])/u', $line) as $piece) {
            $piece = trim($piece);
            if ($piece === '') {
                continue;
            }
            if (!preg_match('/^(.*?\p{L}\.?)\s*([0-9,*†‡✉⁎§()\s]*)$/u', $piece, $mm)) {
                return [];
            }
            // Markers: affiliation numbers and footnote marks; "*", "†", "✉" (corresponding author) are dropped.
            $markers = array_values(array_filter(preg_split('/[\s,]+/', str_replace(['*', '†', '‡', '✉', '⁎', '(', ')'], '', $mm[2])), 'strlen'));
            $words = preg_split('/\s+/u', trim($mm[1]));
            // Titles before the name ("Dr.", "Prof.") and degrees after it ("M.Pd.") are not part of it.
            while (count($words) > 1 && preg_match(self::TITLE, $words[0])) {
                array_shift($words);
            }
            while ($words && preg_match(self::DEGREE, end($words)) && (strpos(end($words), '.') !== false || preg_match('/^(phd|edd|mba|msc|lc)$/i', end($words)))) {
                array_pop($words);
            }
            if (!$words) {
                // A piece that is only a degree ("Ahmad, M.Pd.1"): its markers belong to the name before it.
                if ($out && $markers) {
                    $out[count($out) - 1]['markers'] = array_values(array_unique(array_merge($out[count($out) - 1]['markers'], $markers)));
                }
                continue;
            }
            $name = implode(' ', $words);
            foreach ($words as $w) {
                if (in_array(mb_strtolower(rtrim($w, '.:')), self::NOT_NAME_WORDS, true)) {
                    return [];
                }
            }
            // A name: 1-6 words, each starting with a capital letter.
            if ($name === '' || count($words) > 6 || !preg_match('/^\p{Lu}/u', $name)) {
                return [];
            }
            foreach ($words as $w) {
                if (!preg_match('/^[\p{Lu}\p{Ll}][\p{L}\'’.-]*$/u', $w)) {
                    return [];
                }
                // Lower-case words: only the particles of names ("bin", "van", "de"...);
                // "pada", "in", "of" mean a title or a sentence, not a name.
                if (preg_match('/^\p{Ll}/u', $w) && !in_array(mb_strtolower($w), self::NAME_PARTICLES, true)) {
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
     * Country named in an affiliation text, with the same names and common
     * forms as the foreign co-author check ("Vietnam", "USA", "UK", "South Korea", "Turkey"...).
     *
     * @param array<string,string> $countryNames ISO code => English name
     */
    public static function countryOfAffiliation(string $text, array $countryNames): ?string
    {
        static $cache = [];
        $key = md5(implode('|', array_keys($countryNames)));
        if (!isset($cache[$key])) {
            $cache[$key] = self::countryLookup($countryNames);
        }
        return $cache[$key] ? self::countryIn($text, $cache[$key]) : null;
    }

    /**
     * Country named in an affiliation: the last comma-separated part, or else
     * the right-most country name in the line.
     */
    protected static function countryIn(string $text, array $lookup): ?string
    {
        $parts = array_map('trim', explode(',', mb_strtolower($text)));
        $last = trim(preg_replace('/\s*\d[\d\s-]*$/u', '', rtrim(end($parts), " .;)]")), " .;)(");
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
