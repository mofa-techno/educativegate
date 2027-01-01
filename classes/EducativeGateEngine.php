<?php

/**
 * @file classes/EducativeGateEngine.php
 *
 * @class EducativeGateEngine
 *
 * @brief Runs every enabled check on a Manuscript and builds the report.
 *  Pure PHP: no database, no OJS classes.
 */

namespace EducativeGate;

use EducativeGate\checks\AuthorCountryCheck;
use EducativeGate\checks\CheckResult;
use EducativeGate\checks\DeclarationChecks;
use EducativeGate\checks\GuidelineChecks;
use EducativeGate\checks\LanguageCheck;
use EducativeGate\checks\Manuscript;
use EducativeGate\checks\OptionalChecks;
use EducativeGate\checks\ReferenceManagerCheck;

class EducativeGateEngine
{
    public const REPORT_VERSION = 1;

    /** Core checks, in the order they run */
    public const CORE_CHECKS = ['language', 'authors', 'references'];

    /** Optional checks: check key => setting that switches it on */
    public const OPTIONAL_CHECKS = [
        'authorFormat' => 'checkAuthorFormat',
        'authorMatch' => 'checkAuthorMatch',
        'titleLength' => 'checkTitle',
        'abstractLength' => 'checkAbstractLength',
        'keywords' => 'checkKeywords',
        'template' => 'checkTemplate',
        'declarations' => 'checkDeclarations',
        'referenceList' => 'checkReferenceList',
        'citationMatch' => 'checkCitationMatch',
        'referenceRecency' => 'checkReferenceRecency',
        'doiVerify' => 'checkDoiVerify',
        'content' => 'checkContent',
        'wordCount' => 'checkWordCount',
        'scope' => 'checkScope',
        'anonymity' => 'checkAnonymity',
        'duplicate' => 'checkDuplicate',
    ];

    /**
     * Keys of the checks that run with these settings, in order.
     *
     * @return string[]
     */
    public static function enabledChecks(array $s): array
    {
        $keys = self::CORE_CHECKS;
        foreach (self::OPTIONAL_CHECKS as $key => $setting) {
            if (!empty($s[$setting])) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * Run one check.
     */
    public function check(string $key, Manuscript $m, array $s): CheckResult
    {
        $optional = new OptionalChecks();
        $guidelines = new GuidelineChecks();
        // Author Guidelines rules hold the submission back (Needs Revision) unless set to information only.
        $affects = !empty($s['guidelineAffectsLabel']);
        switch ($key) {
            case 'language':
                return (new LanguageCheck())->run($m, [
                    'passThreshold' => $s['langPassThreshold'],
                    'reviseThreshold' => $s['langReviseThreshold'],
                ]);
            case 'authors':
                return (new AuthorCountryCheck())->run($m, [
                    'homeCountry' => $s['homeCountry'],
                    'minForeign' => $s['minForeignAuthors'],
                    'checkEmail' => $s['checkEmailDomain'],
                    // Foreign co-authors' ORCID is checked here (modes "foreign" and "all").
                    'requireOrcid' => EducativeGateSettings::orcidMode($s) !== 'none',
                ]);
            case 'references':
                $ref = (new ReferenceManagerCheck())->run($m, [
                    'passThreshold' => $s['refPassThreshold'],
                    'accepted' => EducativeGateSettings::acceptedManagers($s),
                ]);
                // When .docx is not required, a PDF is still flagged for a manual check
                // but does not hold the submission back on its own.
                if ($ref->status === CheckResult::MANUAL && !$s['requireDocx']) {
                    $ref->affectsDecision = false;
                }
                return $ref;
            case 'template':
                return $guidelines->structure($m, $affects);
            case 'declarations':
                return (new DeclarationChecks())->run($m, $affects);
            case 'titleLength':
                return $guidelines->titleLength($m, (int) $s['titleMaxWords'], $affects);
            case 'authorFormat':
                // Mode "all": the other authors' ORCID is checked with the author details.
                return $guidelines->authorFormat($m, $affects, EducativeGateSettings::orcidMode($s) === 'all', (string) $s['homeCountry']);
            case 'authorMatch':
                return $guidelines->authorMatch($m);
            case 'keywords':
                return $guidelines->keywordsFormat($m, $affects, (int) $s['keywordsMin'], (int) $s['keywordsMax']);
            case 'referenceList':
                return $guidelines->referenceList($m, (int) $s['refMinCount'], $affects);
            case 'citationMatch':
                return $guidelines->citationMatch($m, $affects);
            case 'doiVerify':
                return $guidelines->doiVerify($m, $affects);
            case 'referenceRecency':
                return $guidelines->referenceRecency($m, max(1, (int) $s['refRecentYears']), max(0, min(100, (int) $s['refRecentPercent'])), $affects);
            case 'content':
                return $guidelines->content($m);
            case 'wordCount':
                return $optional->wordCount($m, $s['wordCountMin'], $s['wordCountMax']);
            case 'abstractLength':
                return $guidelines->abstractFormat($m, (int) $s['abstractMin'], (int) $s['abstractMax'], $affects);
            case 'scope':
                return $optional->scope($m, array_filter(array_map('trim', explode(',', (string) $s['scopeTerms']))));
            case 'anonymity':
                return $optional->anonymity($m, true, (bool) $s['anonymityIgnoreAuthorBlock']);
            case 'duplicate':
                return $optional->duplicate($m);
        }
        throw new \InvalidArgumentException('Unknown check: ' . $key);
    }

    /**
     * @param array $s Settings as returned by EducativeGateSettings::load()
     *
     * @return array{status:string, checks:list<array>, file:?string, fileType:string, version:int}
     */
    public function run(Manuscript $m, array $s): array
    {
        $checks = [];
        foreach (self::enabledChecks($s) as $key) {
            $checks[] = $this->check($key, $m, $s);
        }

        $results = array_map(function (CheckResult $c) { return $c->toArray(); }, $checks);

        return [
            'status' => CheckResult::overall($results),
            'checks' => $results,
            'file' => $m->fileName,
            'fileType' => $m->fileType,
            'version' => self::REPORT_VERSION,
        ];
    }

    /**
     * Main scores stored in their own columns for the statistics page.
     */
    public static function scores(array $report): array
    {
        $scores = ['language' => null, 'authors' => null, 'references' => null];
        foreach ($report['checks'] as $c) {
            if (array_key_exists($c['key'], $scores)) {
                $scores[$c['key']] = $c['score'];
            }
        }
        return $scores;
    }

    /**
     * Keys of the checks that held the submission back (for "top reasons").
     *
     * @return string[]
     */
    public static function reasons(array $report): array
    {
        $out = [];
        foreach ($report['checks'] as $c) {
            if (!empty($c['affectsDecision']) && in_array($c['status'], [CheckResult::FAIL, CheckResult::REVISE, CheckResult::MANUAL], true)) {
                $out[] = $c['key'] . ':' . $c['status'];
            }
        }
        return $out;
    }

    /**
     * Keys of the checks (among $keys) whose result holds the label back
     * (not eligible, needs revision, check manually) and can still be ignored.
     */
    public static function ignorableKeys(array $report, array $keys): array
    {
        $out = [];
        foreach (isset($report['checks']) ? $report['checks'] : [] as $c) {
            if (in_array($c['key'], $keys, true) && empty($c['ignored'])
                && in_array($c['status'], [CheckResult::FAIL, CheckResult::REVISE, CheckResult::MANUAL], true) && !empty($c['affectsDecision'])) {
                $out[] = $c['key'];
            }
        }
        return $out;
    }

    /**
     * Mark one check of a report as ignored by the editor, or undo that.
     * An ignored check keeps its result but no longer affects the label; the
     * overall status is computed again. The ignored keys are kept in
     * $report['ignored'] and carried over to the next run (see runCheck()).
     *
     * @param array $report Report details (engine output)
     * @param string $key Check key
     * @param array|null $info ['by' => name, 'date' => Y-m-d H:i:s], or null to undo
     * @return array The report
     */
    public static function setIgnored(array $report, string $key, ?array $info): array
    {
        $ignored = isset($report['ignored']) && is_array($report['ignored']) ? $report['ignored'] : [];
        if ($info === null) {
            unset($ignored[$key]);
        } else {
            $ignored[$key] = $info;
        }
        $report['ignored'] = $ignored;
        foreach ($report['checks'] as $i => $c) {
            if ($c['key'] !== $key) {
                continue;
            }
            if ($info !== null && empty($c['ignored'])) {
                $c['ignored'] = array_merge($info, array('affectsDecision' => !empty($c['affectsDecision'])));
                $c['affectsDecision'] = false;
            } elseif ($info === null && !empty($c['ignored'])) {
                $c['affectsDecision'] = !empty($c['ignored']['affectsDecision']);
                unset($c['ignored']);
            }
            $report['checks'][$i] = $c;
        }
        $report['status'] = CheckResult::overall($report['checks']);
        return $report;
    }

    /** How good a status is, for comparing two runs */
    private const RANK = [
        CheckResult::FAIL => 0,
        CheckResult::REVISE => 1,
        CheckResult::MANUAL => 1,
        CheckResult::INFO => 2,
        CheckResult::SKIPPED => 2,
        CheckResult::PASS => 3,
    ];

    /**
     * Compare two reports check by check (e.g. before and after a revision).
     *
     * Each row: key, before (status or null when the check did not run
     * before), after, change (improved|worse|same|new) and open (still to fix:
     * the check holds the submission back after the change).
     *
     * @return array{rows: array, improved: int, worse: int, open: int, same: int}
     */
    public static function compare(array $before, array $after): array
    {
        $old = [];
        foreach ((array) ($before['checks'] ?? []) as $c) {
            $old[$c['key']] = $c['status'];
        }
        $out = ['rows' => [], 'improved' => 0, 'worse' => 0, 'open' => 0, 'same' => 0];
        foreach ((array) ($after['checks'] ?? []) as $c) {
            $was = $old[$c['key']] ?? null;
            $now = $c['status'];
            if ($was === null) {
                $change = 'new';
            } else {
                $a = self::RANK[$was] ?? 2;
                $b = self::RANK[$now] ?? 2;
                $change = $b > $a ? 'improved' : ($b < $a ? 'worse' : 'same');
            }
            $open = !empty($c['affectsDecision'])
                && in_array($now, [CheckResult::FAIL, CheckResult::REVISE, CheckResult::MANUAL], true);
            if (isset($out[$change])) {
                $out[$change]++;
            }
            if ($open) {
                $out['open']++;
            }
            $out['rows'][] = [
                'key' => $c['key'],
                'before' => $was,
                'after' => $now,
                'change' => $change,
                'open' => $open,
            ];
        }
        return $out;
    }
}
