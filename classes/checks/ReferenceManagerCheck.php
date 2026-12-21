<?php

/**
 * @file classes/checks/ReferenceManagerCheck.php
 *
 * @class ReferenceManagerCheck
 *
 * @brief Check 3: citations were inserted with a reference manager.
 *
 *  The score is the share of in-text citations that are reference-manager
 *  field codes / content controls, compared with citations typed by hand
 *  (detected in the text outside those fields). PDF files keep no field codes,
 *  so they are flagged for a manual check.
 */

namespace EducativeGate\checks;

use EducativeGate\docx\DocxParser;

class ReferenceManagerCheck
{
    public const KEY = 'references';

    /** Author–year citation in parentheses: (Smith, 2020), (Smith & Lee, 2019; Wang et al., 2021a) */
    public const PAREN_AUTHOR_YEAR = '/\((?:[^()]{0,40}?\b)?\p{Lu}[\p{L}\'’\-]+(?:\s+(?:et\s+al\.?|dkk\.?|&|and|dan)\s*(?:\p{Lu}[\p{L}\'’\-]+)?)*,?\s+(?:19|20)\d{2}[a-z]?(?:\s*[,:]\s*(?:p\.|pp\.|hlm\.)?\s*\d+(?:[-–]\d+)?)?(?:\s*;\s*[^()]{1,80}?(?:19|20)\d{2}[a-z]?)*\)/u';

    /** Narrative citation: Smith (2020), Smith and Lee (2019), Wang et al. (2021) */
    public const NARRATIVE = '/\b\p{Lu}[\p{L}\'’\-]+(?:\s+(?:et\s+al\.?|dkk\.?|(?:&|and|dan)\s+\p{Lu}[\p{L}\'’\-]+))?\s+\((?:19|20)\d{2}[a-z]?\)/u';

    /** Numeric citation: [1], [2, 5], [3–7] */
    public const NUMERIC = '/\[\d{1,3}(?:\s*[,–\-]\s*\d{1,3})*\]/u';

    /**
     * @param array{passThreshold:int|float, accepted:string[], requireDocx:bool} $settings
     */
    public function run(Manuscript $m, array $settings): CheckResult
    {
        $pass = (float) ($settings['passThreshold'] ?? 80);
        $accepted = $settings['accepted'] ?? [DocxParser::MENDELEY, DocxParser::ZOTERO, DocxParser::ENDNOTE, DocxParser::WORD];

        $info = $this->referenceInfo($m);

        // .docx, Word 97-2003 .doc, .rtf (fields) and .odt (reference marks) keep the citations.
        if (!in_array($m->fileType, ['docx', 'doc', 'odt', 'rtf'], true)) {
            return new CheckResult(
                self::KEY,
                CheckResult::MANUAL,
                true,
                null,
                $m->fileType === 'none' ? 'plugins.generic.educativeGate.check.references.noFile' : 'plugins.generic.educativeGate.check.references.notDocx',
                ['fileType' => strtoupper($m->fileType)],
                $info
            );
        }

        $byManager = [];
        $acceptedCount = 0;
        $otherCount = 0;
        foreach ($m->citations as $c) {
            $byManager[$c['manager']] = ($byManager[$c['manager']] ?? 0) + 1;
            if (in_array($c['manager'], $accepted, true)) {
                $acceptedCount++;
            } else {
                $otherCount++;
            }
        }

        $manual = $this->findManualCitations($m);
        $manualCount = count($manual);
        $total = $acceptedCount + $otherCount + $manualCount;
        $percent = $total ? round($acceptedCount * 100 / $total, 1) : null;

        if ($total === 0) {
            $status = CheckResult::REVISE;
            $summaryKey = 'plugins.generic.educativeGate.check.references.noCitations';
        } elseif ($acceptedCount === 0) {
            // Say plainly that nothing came from an accepted reference manager.
            $status = CheckResult::FAIL;
            $summaryKey = 'plugins.generic.educativeGate.check.references.noManager';
        } elseif ($percent >= $pass) {
            $status = CheckResult::PASS;
            $summaryKey = 'plugins.generic.educativeGate.check.references.summary';
        } else {
            $status = CheckResult::REVISE;
            $summaryKey = 'plugins.generic.educativeGate.check.references.summary';
        }

        arsort($byManager);
        $managers = array_keys($byManager);

        return new CheckResult(
            self::KEY,
            $status,
            true,
            $percent,
            $summaryKey,
            [
                'manager' => $managers ? implode(', ', array_map('ucfirst', $managers)) : '-',
                'fields' => $acceptedCount,
                'total' => $total,
                'percent' => $percent ?? 0,
                'manual' => $manualCount,
                'other' => $otherCount,
                'accepted' => implode(', ', array_map(function ($a) { return $a === 'word' ? 'Word' : ucfirst($a); }, $accepted)),
            ],
            $info + [
                'byManager' => $byManager,
                'notAcceptedFields' => $otherCount,
                'manualCitations' => $manualCount,
                'manualSamples' => array_slice($manual, 0, 10),
                'bibliographyFields' => array_values(array_unique($m->bibliographies)),
            ]
        );
    }

    /**
     * Citations typed by hand in the body (text outside reference-manager fields).
     *
     * @return string[]
     */
    public function findManualCitations(Manuscript $m): array
    {
        $found = [];
        foreach ($m->getBodyParagraphs() as $p) {
            $text = $p['manualText'];
            if ($text === '') {
                continue;
            }
            foreach ([self::PAREN_AUTHOR_YEAR, self::NARRATIVE, self::NUMERIC] as $re) {
                if (preg_match_all($re, $text, $mm)) {
                    foreach ($mm[0] as $hit) {
                        $found[] = $hit;
                    }
                    // Don't count the same span twice (narrative inside a parenthetical, etc.)
                    $text = preg_replace($re, ' ', $text) ?? $text;
                }
            }
        }
        return $found;
    }

    /**
     * Information only: number of references and share from the last 10 years.
     */
    protected function referenceInfo(Manuscript $m): array
    {
        $entries = $m->getReferenceEntries();
        $currentYear = (int) date('Y');
        $recent = 0;
        $withYear = 0;
        foreach ($entries as $e) {
            if (preg_match_all('/\b(19\d{2}|20\d{2})\b/', $e, $mm)) {
                $years = array_map('intval', $mm[1]);
                $years = array_filter($years, function ($y) use ($currentYear) { return $y <= $currentYear + 1; });
                if ($years) {
                    $withYear++;
                    if (reset($years) >= $currentYear - 10) {
                        $recent++;
                    }
                }
            }
        }
        return [
            'referenceCount' => count($entries),
            'recentPercent' => $withYear ? round($recent * 100 / $withYear, 1) : null,
            'referencesSectionFound' => $m->getReferencesIndex() !== null,
        ];
    }
}
