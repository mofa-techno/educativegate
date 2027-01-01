<?php

/**
 * @file classes/checks/GuidelineChecks.php
 *
 * @class GuidelineChecks
 *
 * @brief Checks from the journal's Author Guidelines (Educative: Jurnal Ilmiah
 *  Pendidikan): author names and affiliations, abstract, keywords, sections,
 *  reference list and the content of the Introduction and Methods.
 *
 *  Each check lists its findings in details['issues'] as
 *  ['key' => locale suffix, 'name' => value shown in the message].
 */

namespace EducativeGate\checks;

use EducativeGate\Provinces;

class GuidelineChecks
{
    /** Academic titles and degrees that must not be part of an author name */
    public const TITLES = [
        'prof', 'dr', 'drs', 'dra', 'ir', 'hj', 'phd', 'spd', 'mpd', 'sag', 'mag', 'ssi', 'msi', 'skom', 'mkom',
        'se', 'mm', 'ma', 'msc', 'bsc', 'ba', 'mba', 'med', 'edd', 'ss', 'shum', 'mhum', 'sh', 'mh', 'st', 'mt',
        'spdi', 'mpdi', 'sthi', 'lc', 'mr', 'mrs', 'ms', 'assoc', 'professor', 'doctor',
    ];

    /** Sections required by the guidelines: key => heading regex */
    public const SECTIONS = [
        'introduction' => '/\b(introduction|pendahuluan)\b/i',
        'method' => '/\b(materials? and methods?|methods?|methodology|research methods?|metode)\b/i',
        'results' => '/\b(results?|findings|hasil)\b/i',
        'discussion' => '/\b(discussions?|pembahasan)\b/i',
        'conclusion' => '/\b(conclusions?|kesimpulan|simpulan)\b/i',
        'references' => Manuscript::REFERENCES_HEADING,
    ];

    /** Recommended, not required */
    public const OPTIONAL_SECTIONS = [
        'acknowledgment' => '/\b(acknowledge?ments?|ucapan terima kasih)\b/i',
    ];

    /**
     * Author names without titles, at least two words, family name not
     * abbreviated; affiliation, province (Indonesia) and country filled in.
     */
    public function authorFormat(Manuscript $m, bool $affects, string $orcidMode = 'none', string $homeCountry = 'ID', bool $requireProvince = false): CheckResult
    {
        $issues = [];
        foreach ($m->authors as $a) {
            $name = trim((string) ($a['name'] ?? ''));
            $label = $name !== '' ? $name : '?';
            if ($this->hasTitle($name)) {
                $issues[] = ['key' => 'nameTitle', 'name' => $label];
            }
            if (Manuscript::wordCount(preg_replace('/,.*$/', '', $name)) < 2) {
                $issues[] = ['key' => 'nameSingle', 'name' => $label];
            }
            $family = trim((string) ($a['familyName'] ?? ''));
            if ($family !== '' && (mb_strlen(rtrim($family, '.')) <= 2 || substr($family, -1) === '.')) {
                $issues[] = ['key' => 'nameAbbreviated', 'name' => $label];
            }
            // ORCID required for nobody, for foreign authors or for all authors.
            $country = strtoupper(trim((string) ($a['country'] ?? '')));
            if ($orcidMode === 'all' || ($orcidMode === 'foreign' && $country !== '' && $country !== strtoupper($homeCountry))) {
                $orcid = trim((string) ($a['orcid'] ?? ''));
                if ($orcid === '') {
                    $issues[] = ['key' => 'orcidMissing', 'name' => $label];
                } elseif (!AuthorCountryCheck::isValidOrcid($orcid)) {
                    $issues[] = ['key' => 'orcidInvalid', 'name' => $label];
                }
            }
            if ($requireProvince && Provinces::missing((string) ($a['country'] ?? ''), (string) ($a['province'] ?? ''))) {
                $issues[] = ['key' => 'provinceMissing', 'name' => $label];
            }
            $affiliation = mb_strtolower((string) ($a['affiliation'] ?? ''));
            if ($affiliation === '') {
                $issues[] = ['key' => 'affiliationMissing', 'name' => $label];
            }
            // The country: chosen under Contributors, or at least written in the affiliation.
            if (trim((string) ($a['country'] ?? '')) === ''
                && !($affiliation !== '' && $m->countryNames && AuthorCountryCheck::countryOfAffiliation($affiliation, $m->countryNames) !== null)) {
                $issues[] = ['key' => 'countryMissing', 'name' => $label];
            }
        }
        return $this->result('authorFormat', $issues, $affects, count($m->authors));
    }

    /**
     * Authors in the manuscript vs the Contributors entered in OJS: every
     * author named in the file's author block must also be a contributor
     * (e.g. 4 authors in the file but 1 contributor: ask to add the other 3).
     * Skipped when the file has no readable author block (e.g. an anonymised file).
     */
    public function authorMatch(Manuscript $m): CheckResult
    {
        $names = AuthorCountryCheck::fileAuthorNames($m);
        $metadata = count($m->authors);
        if (!$names) {
            return new CheckResult('authorMatch', CheckResult::SKIPPED, false, null,
                'plugins.generic.educativeGate.check.authorMatch.noBlock', [], ['fileAuthors' => [], 'missing' => []]);
        }
        $missing = [];
        foreach ($names as $name) {
            if (AuthorCountryCheck::findAuthor($name, $m->authors) === null) {
                $missing[] = $name;
            }
        }
        $issues = array_map(function ($n) { return ['key' => 'authorNotInMetadata', 'name' => $n]; }, $missing);

        // Authors in both: the country of the affiliation in the file must be the
        // country entered under Contributors.
        $countryIssues = [];
        foreach (AuthorCountryCheck::fileAuthors($m) as $row) {
            $i = $row['name'] !== '' ? AuthorCountryCheck::findAuthor($row['name'], $m->authors) : null;
            if ($i === null) {
                continue;
            }
            $meta = strtoupper(trim((string) ($m->authors[$i]['country'] ?? '')));
            $fileName = $m->countryNames[$row['country']] ?? $row['country'];
            if ($meta === '') {
                $countryIssues[] = ['key' => 'countryNotInMetadata', 'name' => $row['name'], 'file' => $fileName];
            } elseif ($meta !== $row['country']) {
                $countryIssues[] = ['key' => 'countryMismatch', 'name' => $row['name'], 'file' => $fileName,
                    'metadata' => $m->countryNames[$meta] ?? $meta];
            }
        }
        $issues = array_merge($issues, $countryIssues);

        if ($missing) {
            $summary = 'plugins.generic.educativeGate.check.authorMatch.missing';
        } elseif ($countryIssues) {
            $summary = 'plugins.generic.educativeGate.check.authorMatch.countryDiffers';
        } else {
            $summary = 'plugins.generic.educativeGate.check.authorMatch.ok';
        }
        return new CheckResult(
            'authorMatch',
            $issues ? CheckResult::REVISE : CheckResult::PASS,
            true,
            $issues ? round((count($names) - count($missing)) * 100 / count($names), 1) : 100.0,
            $summary,
            ['file' => count($names), 'metadata' => $metadata, 'missing' => count($missing), 'countries' => count($countryIssues)],
            ['fileAuthors' => $names, 'missing' => $missing, 'issues' => $issues]
        );
    }

    /** Conclusions: at most this many words (information only) */
    public const CONCLUSION_MAX_WORDS = 200;

    /** Text of the article template that must not be in a submitted manuscript */
    public const TEMPLATE_TEXT = [
        '/^author checklist\b/iu',
        '/\(maximum 18 words\)\s*$/iu',
        '/^write one paragraph of 150.{1,3}250 words that can be read on its own/iu',
        '/^replace the guidance in this template/iu',
        '/^all statements below are mandatory in every article/iu',
        '/^use apa 7th edition and a reference manager such as/iu',
        '/\b0000-0000-0000-0000\b/',
        '/\bname@university\.edu\b/i',
    ];

    /**
     * Title: not longer than the Author Guidelines allow.
     */
    public function titleLength(Manuscript $m, int $max, bool $affects): CheckResult
    {
        $words = Manuscript::wordCount($m->title);
        $result = $this->result('titleLength', $words > $max ? [['key' => 'titleWords', 'name' => $words . ' / ' . $max]] : [], $affects, $words);
        $result->summaryKey = 'plugins.generic.educativeGate.check.titleLength.summary';
        $result->summaryParams = ['words' => $words, 'max' => $max];
        return $result;
    }

    /**
     * Abstract: word range, no citations.
     */
    public function abstractFormat(Manuscript $m, int $min, int $max, bool $affects): CheckResult
    {
        $words = Manuscript::wordCount($m->abstract);
        $issues = [];
        if ($words < $min || $words > $max) {
            $issues[] = ['key' => 'abstractWords', 'name' => $words . ' (' . $min . '–' . $max . ')'];
        }
        foreach ([ReferenceManagerCheck::PAREN_AUTHOR_YEAR, ReferenceManagerCheck::NARRATIVE, ReferenceManagerCheck::NUMERIC] as $re) {
            if (preg_match($re, $m->abstract, $hit)) {
                $issues[] = ['key' => 'abstractCitation', 'name' => $hit[0]];
                break;
            }
        }
        $result = $this->result('abstractLength', $issues, $affects, $words);
        $result->summaryKey = 'plugins.generic.educativeGate.check.abstractLength.summary';
        $result->summaryParams = ['words' => $words, 'min' => $min, 'max' => $max];
        return $result;
    }

    /**
     * Keywords: separated by semicolons (keywords line in the file), and
     * between $min and $max of them (file line, or the submission metadata
     * when the file has no keywords line).
     */
    public function keywordsFormat(Manuscript $m, bool $affects, int $min = 3, int $max = 5): CheckResult
    {
        $line = null;
        foreach (array_slice($m->paragraphs, 0, 40) as $p) {
            if (preg_match('/^\s*key\s*-?\s*words?\s*[:\-–—]\s*(.+)$/iu', $p['text'], $mm)) {
                $line = trim($mm[1]);
                break;
            }
        }
        $issues = [];
        if ($line === null) {
            if ($m->hasFileText()) {
                $issues[] = ['key' => 'keywordsMissing', 'name' => ''];
            }
            $count = count(array_filter(array_map('trim', $m->keywords), 'strlen'));
        } else {
            if (strpos($line, ';') === false && strpos($line, ',') !== false) {
                $issues[] = ['key' => 'keywordsComma', 'name' => mb_substr($line, 0, 120)];
            }
            $count = count(array_filter(array_map('trim', preg_split('/[;,]/u', rtrim($line, '. '))), 'strlen'));
        }
        if ($count > 0 && ($count < $min || $count > $max)) {
            $issues[] = ['key' => 'keywordsCount', 'name' => $count . ' (' . $min . '–' . $max . ')'];
        }
        if (!$m->hasFileText() && !$m->keywords) {
            return new CheckResult('keywords', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        $result = $this->result('keywords', $issues, $affects, $count);
        $result->details['count'] = $count;
        return $result;
    }

    /**
     * Sections required by the guidelines (Acknowledgment recommended).
     */
    public function structure(Manuscript $m, bool $affects): CheckResult
    {
        if (!$m->hasFileText()) {
            return new CheckResult('template', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        $headings = $m->getHeadings();
        $issues = [];
        $missing = [];
        foreach (self::SECTIONS as $key => $re) {
            if (!$this->anyMatch($headings, $re)) {
                $missing[] = $key;
                $issues[] = ['key' => 'sectionMissing', 'name' => $key];
            }
        }
        $optionalMissing = [];
        foreach (self::OPTIONAL_SECTIONS as $key => $re) {
            if (!$this->anyMatch($headings, $re)) {
                $optionalMissing[] = $key;
            }
        }
        // The journal publishes in English only: no Indonesian abstract in the file.
        $indonesianAbstract = false;
        foreach ($m->getBodyParagraphs() as $p) {
            if (preg_match('/^\s*abstrak\b/iu', (string) $p['text'])) {
                $indonesianAbstract = true;
                $issues[] = ['key' => 'indonesianAbstract', 'name' => ''];
                break;
            }
        }
        // Instructions of the article template that were not deleted.
        $leftover = [];
        foreach ($m->paragraphs as $p) {
            foreach (self::TEMPLATE_TEXT as $i => $re) {
                if (!isset($leftover[$i]) && preg_match($re, trim((string) $p['text']))) {
                    $leftover[$i] = true;
                    $issues[] = ['key' => 'templateText', 'name' => mb_substr(trim((string) $p['text']), 0, 70)];
                }
            }
        }
        $total = count(self::SECTIONS);
        $result = $this->result('template', $issues, $affects, $total - count($missing));
        $result->summaryKey = $missing ? 'plugins.generic.educativeGate.check.template.missing'
            : ($indonesianAbstract ? 'plugins.generic.educativeGate.check.guideline.issues' : ($leftover ? 'plugins.generic.educativeGate.check.template.leftover' : 'plugins.generic.educativeGate.check.template.ok'));
        $result->summaryParams = ['missing' => implode(', ', $missing), 'found' => $total - count($missing), 'total' => $total, 'count' => count($issues)];
        $result->details['missing'] = $missing;
        $result->details['optionalMissing'] = $optionalMissing;
        return $result;
    }

    /**
     * Reference list: minimum number, DOIs, APA style.
     */
    public function referenceList(Manuscript $m, int $minCount, bool $affects): CheckResult
    {
        if (!$m->hasFileText()) {
            return new CheckResult('referenceList', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        $entries = $m->getReferenceEntries();
        $n = count($entries);
        $doi = 0;
        $apa = 0;
        foreach ($entries as $e) {
            if (preg_match('#\b(doi\.org/|doi:\s*)?10\.\d{4,9}/\S+#i', $e)) {
                $doi++;
            }
            // APA 7th: "Author, A. A. (2020). Title" / "(2020a)." / "(n.d.)."
            if (preg_match('/\((?:19|20)\d{2}[a-z]?(?:,\s*[A-Z][a-z]+(?:\s+\d{1,2})?)?\)\.|\(n\.d\.\)\./u', $e)) {
                $apa++;
            }
        }
        $issues = [];
        if ($n < $minCount) {
            $issues[] = ['key' => 'referencesFew', 'name' => $n . ' / ' . $minCount];
        }
        $doiPercent = $n ? round($doi * 100 / $n, 1) : 0;
        $apaPercent = $n ? round($apa * 100 / $n, 1) : 0;
        $result = $this->result('referenceList', $issues, $affects, $n);
        $result->summaryKey = 'plugins.generic.educativeGate.check.referenceList.summary';
        $result->summaryParams = ['count' => $n, 'min' => $minCount, 'doi' => $doiPercent, 'apa' => $apaPercent];
        $result->details += ['doiPercent' => $doiPercent, 'apaPercent' => $apaPercent];
        return $result;
    }

    /**
     * In-text citations (APA author-year) against the reference list: sources
     * cited but not listed, cited with another year, listed but never cited.
     * Skipped when the text has (almost) no author-year citations (e.g. a
     * numbered style) or there is no reference list.
     */
    public function citationMatch(Manuscript $m, bool $affects): CheckResult
    {
        if (!$m->hasFileText()) {
            return new CheckResult('citationMatch', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        $citations = CitationParser::citations($m->getBodyText());
        $references = CitationParser::references($m->getReferenceEntries());
        if (count($citations) < 3 || !$references) {
            return new CheckResult('citationMatch', CheckResult::SKIPPED, false, null,
                'plugins.generic.educativeGate.check.citationMatch.notApa', ['citations' => count($citations), 'references' => count($references)]);
        }
        $cmp = CitationParser::compare($citations, $references);
        $issues = [];
        foreach ($cmp['citedNotListed'] as $label) {
            $issues[] = ['key' => 'citedNotListed', 'name' => $label];
        }
        foreach ($cmp['yearDiffers'] as $label) {
            $issues[] = ['key' => 'citationYearDiffers', 'name' => $label];
        }
        foreach ($cmp['listedNotCited'] as $label) {
            $issues[] = ['key' => 'listedNotCited', 'name' => $label];
        }
        $result = $this->result('citationMatch', $issues, $affects, $cmp['citations'] ? round($cmp['matched'] * 100 / $cmp['citations'], 1) : null);
        $result->summaryKey = $issues ? 'plugins.generic.educativeGate.check.citationMatch.summary' : 'plugins.generic.educativeGate.check.citationMatch.ok';
        $result->summaryParams = [
            'citations' => $cmp['citations'],
            'references' => $cmp['references'],
            'notListed' => count($cmp['citedNotListed']),
            'yearDiffers' => count($cmp['yearDiffers']),
            'notCited' => count($cmp['listedNotCited']),
        ];
        return $result;
    }

    /**
     * Recent references: share of the reference list published in the last
     * $years years (counted from the year of submission), at least $minPercent.
     */
    public function referenceRecency(Manuscript $m, int $years, int $minPercent, bool $affects): CheckResult
    {
        if (!$m->hasFileText()) {
            return new CheckResult('referenceRecency', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        $all = CitationParser::years(CitationParser::references($m->getReferenceEntries()));
        if (!$all) {
            return new CheckResult('referenceRecency', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.referenceRecency.noYears');
        }
        $now = $m->submittedYear > 0 ? $m->submittedYear : (int) date('Y');
        $since = $now - $years;
        $recent = count(array_filter($all, function ($y) use ($since, $now) { return $y >= $since && $y <= $now + 1; }));
        $percent = round($recent * 100 / count($all), 1);
        $issues = $percent < $minPercent ? [['key' => 'referencesOld', 'name' => (count($all) - $recent) . ' / ' . count($all)]] : [];
        $result = $this->result('referenceRecency', $issues, $affects, $percent);
        $result->summaryKey = 'plugins.generic.educativeGate.check.referenceRecency.summary';
        $result->summaryParams = ['percent' => $percent, 'count' => count($all), 'since' => $since, 'years' => $years, 'min' => $minPercent];
        $result->details += ['percent' => $percent, 'since' => $since, 'recent' => $recent, 'total' => count($all)];
        return $result;
    }

    /**
     * DOIs of the reference list looked up in Crossref: a DOI Crossref does not
     * know, or one that leads to another work (its title is not in the entry).
     * Skipped when Crossref cannot be reached from the server.
     *
     * @param callable|null $lookup fn(list<string> $dois): array doi => [status, title]
     *        (default: CrossrefClient; tests pass their own)
     */
    public function doiVerify(Manuscript $m, bool $affects, ?callable $lookup = null): CheckResult
    {
        if (!$m->hasFileText()) {
            return new CheckResult('doiVerify', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        $byDoi = [];
        foreach ($m->getReferenceEntries() as $entry) {
            foreach (CrossrefClient::doisIn($entry) as $doi) {
                $byDoi[$doi] = $byDoi[$doi] ?? $entry;
            }
        }
        if (!$byDoi) {
            return new CheckResult('doiVerify', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.doiVerify.none');
        }
        $byDoi = array_slice($byDoi, 0, CrossrefClient::MAX_DOIS, true);
        if ($lookup === null) {
            $client = new CrossrefClient($m->contactEmail);
            $lookup = function (array $dois) use ($client) {
                return $client->lookup($dois);
            };
        }
        $results = $lookup(array_keys($byDoi));
        $found = $missing = $errors = 0;
        $issues = [];
        foreach ($byDoi as $doi => $entry) {
            $r = $results[$doi] ?? ['status' => 'error'];
            if ($r['status'] === 'missing') {
                $missing++;
                $issues[] = ['key' => 'doiNotFound', 'name' => $doi];
            } elseif ($r['status'] === 'found') {
                $found++;
                if (!self::titleInEntry((string) ($r['title'] ?? ''), $entry)) {
                    $issues[] = ['key' => 'doiOtherWork', 'name' => $doi, 'title' => (string) $r['title']];
                }
            } else {
                $errors++;
            }
        }
        if ($found + $missing === 0) {
            return new CheckResult('doiVerify', CheckResult::SKIPPED, false, null,
                'plugins.generic.educativeGate.check.doiVerify.unreachable', ['count' => count($byDoi)]);
        }
        $result = $this->result('doiVerify', $issues, $affects, round($found * 100 / max(1, $found + $missing), 1));
        $result->summaryKey = 'plugins.generic.educativeGate.check.doiVerify.' . ($errors ? 'partial' : 'summary');
        $result->summaryParams = ['count' => count($byDoi), 'found' => $found, 'missing' => $missing,
            'other' => count($issues) - $missing, 'errors' => $errors];
        return $result;
    }

    /**
     * Does the entry contain the work's title? At least half of the title's
     * longer words must be in the entry (titles of 3+ such words only).
     */
    private static function titleInEntry(string $title, string $entry): bool
    {
        $words = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $title) as $w) {
            $w = CitationParser::fold($w);
            if (mb_strlen($w) >= 4 && !in_array($w, ['with', 'from', 'that', 'this', 'their', 'into', 'about', 'between', 'among', 'through', 'dalam', 'pada', 'untuk', 'dengan', 'terhadap', 'yang'], true)) {
                $words[$w] = true;
            }
        }
        if (count($words) < 3) {
            return true;
        }
        $have = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $entry) as $w) {
            $have[CitationParser::fold($w)] = true;
        }
        $hits = count(array_intersect_key($words, $have));
        return $hits * 2 >= count($words);
    }

    /**
     * Content the guidelines ask for (information only): a gap/novelty
     * statement and objectives in the Introduction; participants, data
     * collection, instruments and analysis in the Methods; length of the Conclusions.
     */
    public function content(Manuscript $m): CheckResult
    {
        if (!$m->hasFileText()) {
            return new CheckResult('content', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        // Subheadings belong to the section: read on until the next main section.
        $s = self::SECTIONS;
        $intro = mb_strtolower($m->sectionText($s['introduction'], [$s['method'], $s['results'], $s['references']]));
        $method = mb_strtolower($m->sectionText($s['method'], [$s['results'], $s['discussion'], $s['conclusion'], $s['references']]));
        $wanted = [
            'introGap' => [$intro, '/\b(gap|novelty|limited (studies|research)|few (studies|researchers)|has not been|have not been|no (previous )?(study|studies|research)|unexplored|lack of)\b/u'],
            'introObjective' => [$intro, '/\b(aims? (to|at)|objectives?|purpose of this|this (study|research|paper) (aims|seeks|intends|investigates))\b/u'],
            'methodParticipants' => [$method, '/\b(participants?|subjects?|respondents?|samples?|population)\b/u'],
            'methodDataCollection' => [$method, '/\b(data (were|was) collected|data collection|collected (through|using|by|via)|questionnaires?|interviews?|observations?|tests?)\b/u'],
            'methodInstrument' => [$method, '/\b(instruments?|questionnaires?|rubrics?|tests?|scales?|guidelines?)\b/u'],
            'methodAnalysis' => [$method, '/\b(analy[sz](is|ed|e)|statistic(s|al)|thematic|spss|t-test|anova|regression|coding)\b/u'],
        ];
        $issues = [];
        foreach ($wanted as $key => list($text, $re)) {
            if ($text === '' || !preg_match($re, $text)) {
                $issues[] = ['key' => $key, 'name' => ''];
            }
        }
        $found = count($wanted) - count($issues);
        $conclusion = Manuscript::wordCount($m->sectionText($s['conclusion'], [self::OPTIONAL_SECTIONS['acknowledgment'], '/^\W*declarations?\b/iu', $s['references']]));
        if ($conclusion > self::CONCLUSION_MAX_WORDS) {
            $issues[] = ['key' => 'conclusionLong', 'name' => $conclusion . ' / ' . self::CONCLUSION_MAX_WORDS];
        }
        $result = $this->result('content', $issues, false, $found);
        $result->status = $issues ? CheckResult::INFO : CheckResult::PASS;
        return $result;
    }

    protected function result(string $key, array $issues, bool $affects, $score): CheckResult
    {
        return new CheckResult(
            $key,
            $issues ? ($affects ? CheckResult::REVISE : CheckResult::INFO) : CheckResult::PASS,
            $affects,
            $score,
            $issues ? 'plugins.generic.educativeGate.check.guideline.issues' : 'plugins.generic.educativeGate.check.guideline.ok',
            ['count' => count($issues)],
            ['issues' => $issues]
        );
    }

    protected function hasTitle(string $name): bool
    {
        if (strpos($name, ',') !== false) {
            return true; // "Budi Santoso, M.Pd."
        }
        foreach (preg_split('/\s+/u', $name) as $token) {
            $t = mb_strtolower(str_replace(['.', ','], '', $token));
            if ($t !== '' && in_array($t, self::TITLES, true) && (strpos($token, '.') !== false || in_array($t, ['prof', 'dr', 'drs', 'dra', 'hj', 'phd', 'professor', 'doctor'], true))) {
                return true;
            }
        }
        return false;
    }

    protected function anyMatch(array $headings, string $re): bool
    {
        foreach ($headings as $h) {
            if (preg_match($re, $h)) {
                return true;
            }
        }
        return false;
    }
}
