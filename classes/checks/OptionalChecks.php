<?php

/**
 * @file classes/checks/OptionalChecks.php
 *
 * @class OptionalChecks
 *
 * @brief Optional checks the Journal Manager can switch on or off. By default
 *  they are informational and do not change the overall label, except the
 *  hidden-identity check (blind review), which asks for a revision.
 */

namespace EducativeGate\checks;

class OptionalChecks
{
    /** IMRaD sections: key => regex matched against heading text */
    public const SECTIONS = [
        'introduction' => '/\b(introduction|background|pendahuluan)\b/i',
        'method' => '/\b(methods?|methodology|materials and methods|research design|metode)\b/i',
        'results' => '/\b(results?|findings|hasil)\b/i',
        'discussion' => '/\b(discussions?|pembahasan)\b/i',
        'conclusion' => '/\b(conclusions?|concluding remarks|kesimpulan|simpulan)\b/i',
        'references' => Manuscript::REFERENCES_HEADING,
    ];

    public function template(Manuscript $m): CheckResult
    {
        if (!$m->hasFileText()) {
            return $this->skipped('template');
        }
        $headings = $m->getHeadings();
        $missing = [];
        foreach (self::SECTIONS as $key => $re) {
            $found = false;
            foreach ($headings as $h) {
                if (preg_match($re, $h)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $missing[] = $key;
            }
        }
        return new CheckResult(
            'template',
            $missing ? CheckResult::INFO : CheckResult::PASS,
            false,
            count(self::SECTIONS) - count($missing),
            $missing ? 'plugins.generic.educativeGate.check.template.missing' : 'plugins.generic.educativeGate.check.template.ok',
            ['missing' => implode(', ', $missing), 'found' => count(self::SECTIONS) - count($missing), 'total' => count(self::SECTIONS)],
            ['missing' => $missing]
        );
    }

    public function wordCount(Manuscript $m, int $min, int $max): CheckResult
    {
        if (!$m->hasFileText()) {
            return $this->skipped('wordCount');
        }
        $words = Manuscript::wordCount($m->getBodyText());
        $ok = $words >= $min && $words <= $max;
        return new CheckResult(
            'wordCount',
            $ok ? CheckResult::PASS : CheckResult::INFO,
            false,
            $words,
            'plugins.generic.educativeGate.check.wordCount.summary',
            ['words' => $words, 'min' => $min, 'max' => $max]
        );
    }

    public function abstractLength(Manuscript $m, int $min, int $max): CheckResult
    {
        $words = Manuscript::wordCount($m->abstract);
        $ok = $words >= $min && $words <= $max;
        return new CheckResult(
            'abstractLength',
            $ok ? CheckResult::PASS : CheckResult::INFO,
            false,
            $words,
            'plugins.generic.educativeGate.check.abstractLength.summary',
            ['words' => $words, 'min' => $min, 'max' => $max]
        );
    }

    /**
     * @param string[] $scopeTerms
     */
    public function scope(Manuscript $m, array $scopeTerms): CheckResult
    {
        $haystack = mb_strtolower($m->title . ' ' . implode(' ', $m->keywords) . ' ' . $m->abstract);
        $matched = [];
        foreach ($scopeTerms as $term) {
            $term = trim(mb_strtolower($term));
            if ($term !== '' && preg_match('/\b' . preg_quote($term, '/') . '/u', $haystack)) {
                $matched[] = $term;
            }
        }
        return new CheckResult(
            'scope',
            $matched ? CheckResult::PASS : CheckResult::INFO,
            false,
            count($matched),
            $matched ? 'plugins.generic.educativeGate.check.scope.match' : 'plugins.generic.educativeGate.check.scope.noMatch',
            ['terms' => implode(', ', array_slice($matched, 0, 8))],
            ['matched' => $matched]
        );
    }

    /**
     * Author names must not appear in the manuscript text or the file properties.
     */
    public function anonymity(Manuscript $m, bool $affectsDecision = true, bool $ignoreAuthorBlock = true): CheckResult
    {
        if (!$m->hasFileText()) {
            return $this->skipped('anonymity');
        }
        $paragraphs = $m->getBodyParagraphs();
        // The author block above the abstract is expected when the journal's
        // template has one: only names further on (and in the file properties) count.
        $abstract = $ignoreAuthorBlock ? $m->getAbstractIndex() : null;
        if ($abstract !== null) {
            $paragraphs = array_slice($paragraphs, $abstract);
        }
        $body = mb_strtolower(implode("\n", array_column($paragraphs, 'text')));
        $props = mb_strtolower(implode(' | ', $m->properties));
        $hits = [];
        foreach ($m->authors as $a) {
            $full = trim($a['name'] ?? '');
            if (mb_strlen($full) < 5) {
                continue;
            }
            $needle = mb_strtolower($full);
            if ((strpos($body, $needle) !== false)) {
                $hits[] = ['name' => $full, 'where' => 'text'];
            }
            $family = mb_strtolower(trim($a['familyName'] ?? ''));
            if ($props !== '' && ((strpos($props, $needle) !== false) || (mb_strlen($family) >= 4 && preg_match('/\b' . preg_quote($family, '/') . '\b/u', $props)))) {
                $hits[] = ['name' => $full, 'where' => 'properties'];
            }
        }
        return new CheckResult(
            'anonymity',
            $hits ? CheckResult::REVISE : CheckResult::PASS,
            $affectsDecision,
            count($hits),
            $hits ? 'plugins.generic.educativeGate.check.anonymity.found' : 'plugins.generic.educativeGate.check.anonymity.ok',
            ['names' => implode(', ', array_unique(array_column($hits, 'name')))],
            ['hits' => $hits]
        );
    }

    public function duplicate(Manuscript $m): CheckResult
    {
        $n = count($m->otherActiveSubmissions);
        return new CheckResult(
            'duplicate',
            $n ? CheckResult::INFO : CheckResult::PASS,
            false,
            $n,
            $n ? 'plugins.generic.educativeGate.check.duplicate.found' : 'plugins.generic.educativeGate.check.duplicate.none',
            ['count' => $n, 'ids' => implode(', ', array_map(function ($s) { return '#' . $s['id']; }, $m->otherActiveSubmissions))],
            ['submissions' => $m->otherActiveSubmissions]
        );
    }

    protected function skipped(string $key): CheckResult
    {
        return new CheckResult($key, CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
    }
}
