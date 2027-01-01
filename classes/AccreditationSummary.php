<?php

/**
 * @file classes/AccreditationSummary.php
 *
 * @class AccreditationSummary
 *
 * @brief Counts the provinces and countries of authors, editors and reviewers
 *  for the journal accreditation application (ARJUNA). Pure PHP.
 *
 *  A person's province: the one chosen in the contributor form, else the one
 *  an editor confirmed for the institution. A suggestion is shown but never
 *  counted until it is confirmed.
 */

namespace EducativeGate;

use EducativeGate\checks\AuthorCountryCheck;

class AccreditationSummary
{
    public const GROUPS = ['authors', 'editors', 'reviewers'];

    /** Confirmed values that are not a province */
    public const ABROAD = '-abroad-';
    public const SKIP = '-skip-';

    public static function validChoice(string $value): bool
    {
        return in_array($value, [self::ABROAD, self::SKIP], true) || in_array($value, Provinces::NAMES, true);
    }

    /** Key of an institution: same text apart from case, spaces and end punctuation */
    public static function key(string $affiliation, string $person): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', mb_strtolower($affiliation)), " .,;");
        return md5($text !== '' ? $text : 'person:' . $person);
    }

    /**
     * @param list<array{group:string, person:string, name:string, affiliation:string, country:string, province?:string}> $people
     *        one row per person and affiliation (an author with two articles may come twice)
     * @param array<string,string> $confirmed key => province, ABROAD or SKIP
     * @param array<string,string> $countryNames ISO code => name
     */
    public static function build(array $people, array $confirmed, array $countryNames): array
    {
        $groups = [];
        foreach (self::GROUPS as $g) {
            $groups[$g] = ['people' => [], 'provinces' => [], 'countries' => [], 'open' => []];
        }
        $institutions = [];
        $rows = [];
        foreach ($people as $p) {
            $g = $p['group'];
            $affiliation = trim($p['affiliation']);
            $key = self::key($affiliation, $p['person']);
            $choice = $confirmed[$key] ?? '';
            if ($choice === self::SKIP) {
                self::addInstitution($institutions, $key, $p, $choice, '');
                continue;
            }
            $country = strtoupper(trim($p['country']));
            $own = in_array(trim((string) ($p['province'] ?? '')), Provinces::NAMES, true) ? trim((string) $p['province']) : '';
            $suggestion = '';
            $detected = $country === '' && $affiliation !== '' ? (string) AuthorCountryCheck::countryOfAffiliation(mb_strtolower($affiliation), $countryNames) : '';
            if ($country === '') {
                $country = $own !== '' || in_array($choice, Provinces::NAMES, true) ? Provinces::COUNTRY : ($choice === self::ABROAD && $detected === Provinces::COUNTRY ? '' : $detected);
            }
            $province = '';
            $abroad = $choice === self::ABROAD;
            if (!$abroad && ($country === Provinces::COUNTRY || $country === '')) {
                $province = $own !== '' ? $own : $choice;
                if ($own === '') {
                    $suggestion = $choice === '' ? ProvinceGuess::of($affiliation) : '';
                    self::addInstitution($institutions, $key, $p, $choice, $suggestion);
                }
            } elseif ($abroad) {
                self::addInstitution($institutions, $key, $p, $choice, '');
                $country = $country === Provinces::COUNTRY ? '' : $country;
            }
            $person = $p['person'];
            $groups[$g]['people'][$person] = true;
            if ($province !== '') {
                $groups[$g]['provinces'][$province][$person] = true;
            }
            if ($country !== '') {
                $groups[$g]['countries'][$country][$person] = true;
            }
            if (($country === '' || $country === Provinces::COUNTRY) && $province === '') {
                $groups[$g]['open'][$person] = true;
            }
            $rows[] = ['group' => $g, 'name' => $p['name'], 'affiliation' => $affiliation, 'province' => $province,
                'country' => $country !== '' ? ($countryNames[$country] ?? $country) : '', 'suggestion' => $suggestion,
                'source' => $own !== '' ? 'form' : ($province !== '' ? 'confirmed' : '')];
        }
        $out = ['groups' => [], 'provinces' => [], 'countries' => [], 'rows' => $rows];
        foreach ($groups as $g => $d) {
            $out['groups'][$g] = ['people' => count($d['people']), 'provinces' => count($d['provinces']),
                'countries' => count($d['countries']), 'open' => count($d['open'])];
            foreach (['provinces', 'countries'] as $what) {
                foreach ($d[$what] as $name => $persons) {
                    $label = $what === 'countries' ? ($countryNames[$name] ?? $name) : $name;
                    $out[$what][$label][$g] = count($persons);
                }
            }
        }
        foreach (['provinces', 'countries'] as $what) {
            ksort($out[$what]);
        }
        uasort($institutions, function ($a, $b) {
            return $b['count'] - $a['count'] ?: strcmp($a['label'], $b['label']);
        });
        $out['pending'] = array_filter($institutions, function ($i) { return $i['choice'] === ''; });
        $out['confirmed'] = array_filter($institutions, function ($i) { return $i['choice'] !== ''; });
        return $out;
    }

    private static function addInstitution(array &$list, string $key, array $p, string $choice, string $suggestion): void
    {
        if (!isset($list[$key])) {
            $label = trim($p['affiliation']);
            $list[$key] = ['key' => $key, 'label' => $label, 'persons' => [], 'names' => [], 'groups' => [], 'count' => 0, 'choice' => $choice, 'suggestion' => $suggestion];
        }
        $i =& $list[$key];
        if (!isset($i['persons'][$p['person']])) {
            $i['persons'][$p['person']] = true;
            $i['count']++;
            if (count($i['names']) < 3) {
                $i['names'][] = $p['name'];
            }
        }
        $i['groups'][$p['group']] = true;
    }

    /** A cell for a CSV file that spreadsheets do not run as a formula */
    public static function csvCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
