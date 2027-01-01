<?php

/**
 * @file classes/checks/DeclarationChecks.php
 *
 * @class DeclarationChecks
 *
 * @brief The seven declarations every article must include (Author Guidelines
 *  and article template): author contributions, funding, conflict of interest,
 *  ethical approval, informed consent, data availability and generative AI use.
 *
 *  Only the text is read: a statement must be there, be completed, and give a
 *  number when it says an ethics committee approved the study. Whether what it
 *  says is true is for the editor and the reviewers to judge.
 */

namespace EducativeGate\checks;

class DeclarationChecks
{
    /**
     * Declaration key => pattern of its heading. The heading may stand on its
     * own line or open the paragraph ("Funding: This research ...").
     */
    public const HEADINGS = [
        'contributions' => '(?:(?:credit\s+)?authors?[\'’]?s?[\'’]?\s+contributions?|contributions?\s+of\s+(?:the\s+)?authors?|credit\s+(?:authorship|author)(?:\s+contributions?)?)',
        'funding' => '(?:funding(?:\s+(?:sources?|information))?|financial\s+support)',
        'conflict' => '(?:declarations?\s+of\s+)?(?:(?:conflicts?\s+of|competing|conflicting)\s+interests?)',
        'ethics' => '(?:ethic(?:s|al)\s+(?:approval|clearance|statement|permission)|ethics)(?:\s+(?:and|&)\s+(?:informed\s+)?consent(?:\s+to\s+participate)?)?',
        'consent' => '(?:informed\s+consent|consent\s+to\s+participate)(?:\s+(?:and|&)\s+consent\s+(?:to|for)\s+publi(?:sh|cation))?',
        'data' => '(?:data\s+(?:availability|sharing)|availability\s+of\s+data(?:\s+and\s+materials?)?)',
        'ai' => '(?:declarations?\s+(?:of|on)\s+(?:the\s+)?(?:use\s+of\s+)?(?:generative\s+)?(?:ai|artificial\s+intelligence)[^.:]{0,60}|(?:use|disclosure)\s+of\s+(?:generative\s+)?(?:ai|artificial\s+intelligence)[^.:]{0,40}|(?:generative\s+)?ai(?:\s+(?:use|usage))?\s+(?:statement|declaration|disclosure))',
    ];

    /** Options of the template: only one of them may be left in a statement */
    private const OPTIONS = '/^\s*(not funded|funded|none|to disclose|approved|low or negligible risk[^:]{0,60}|not applicable|obtained|open|on request|not used|used)\s*:/iu';

    /** "[name of funder]" and the like; citations such as [3] and initials such as [A.B.] do not count */
    private const PLACEHOLDER = '/\[(?!(?:\p{Lu}\.?[\s-]?){1,4}\])(?=[^\]]*\p{L})[^\]]{2,}\]|\b(?:dd Month )?20xx\b/iu';

    public function run(Manuscript $m, bool $affects): CheckResult
    {
        if (!$m->hasFileText()) {
            return new CheckResult('declarations', CheckResult::SKIPPED, false, null, 'plugins.generic.educativeGate.check.noFileText');
        }
        $found = self::statements($m);
        $issues = [];
        $missing = [];
        foreach (array_keys(self::HEADINGS) as $key) {
            if (!isset($found[$key])) {
                $missing[] = $key;
                $issues[] = ['key' => 'declarationMissing', 'name' => $key];
                continue;
            }
            $lines = $found[$key];
            $text = trim(implode("\n", $lines));
            if (Manuscript::wordCount($text) === 0) {
                $issues[] = ['key' => 'declarationEmpty', 'name' => $key];
            } elseif (self::isUnfinished($lines)) {
                $issues[] = ['key' => 'declarationUnfinished', 'name' => $key];
            } elseif ($key === 'ethics' && self::approvalWithoutNumber($text)) {
                $issues[] = ['key' => 'ethicsNumber', 'name' => $key];
            }
        }
        $total = count(self::HEADINGS);
        $complete = $total - count($issues);
        return new CheckResult(
            'declarations',
            $issues ? ($affects ? CheckResult::REVISE : CheckResult::INFO) : CheckResult::PASS,
            $affects,
            $complete,
            'plugins.generic.educativeGate.check.declarations.summary',
            ['complete' => $complete, 'total' => $total],
            ['issues' => $issues, 'missing' => $missing]
        );
    }

    /**
     * Text of each declaration found in the file.
     *
     * @return array<string, string[]> declaration key => its paragraphs
     */
    public static function statements(Manuscript $m): array
    {
        $out = [];
        $current = [];
        foreach ($m->paragraphs as $p) {
            $t = trim((string) $p['text']);
            if ($t === '') {
                continue;
            }
            $hit = self::matchHeading($t);
            if ($hit !== null) {
                list($current, $rest) = $hit;
                foreach ($current as $key) {
                    // The last one counts: "Funding" may also be named earlier on.
                    $out[$key] = $rest !== '' ? [$rest] : [];
                }
                continue;
            }
            if ($current && self::endsStatement($p)) {
                $current = [];
            }
            foreach ($current as $key) {
                $out[$key][] = $t;
            }
        }
        return $out;
    }

    /** Does this paragraph open the declarations, or one of them? */
    public static function isHeading(string $t): bool
    {
        return preg_match('/^\s*(?:[0-9IVX]+\.?\s*)?declarations?\s*:?\s*$/iu', $t) || self::matchHeading($t) !== null;
    }

    /**
     * @return array{0:string[], 1:string}|null declaration keys and the text after the heading
     */
    private static function matchHeading(string $t): ?array
    {
        foreach (self::HEADINGS as $key => $re) {
            if (!preg_match('/^\s*(?:\(?[0-9a-z]{1,2}[.)]\s*)?(' . $re . ')(?:\s+(?:statements?|declarations?))?\s*(?:$|[:.–—]\s*(.*)$)/isu', $t, $mm)) {
                continue;
            }
            $keys = [$key];
            if ($key === 'ethics' && preg_match('/consent/i', $mm[1])) {
                $keys[] = 'consent';
            }
            return [$keys, trim((string) ($mm[2] ?? ''))];
        }
        return null;
    }

    /** A main section of the article ends the statement before it */
    private static function endsStatement(array $p): bool
    {
        if (!Manuscript::isHeading($p)) {
            return false;
        }
        $t = trim((string) $p['text']);
        if (preg_match('/^(heading|judul)\s*\d*$/i', (string) $p['style'])) {
            return true;
        }
        return (bool) preg_match('/^\s*(?:[0-9IVX]+\.?\s*)?(acknowledge?ments?|references?|reference list|bibliography|conclusions?|declarations?|appendix|appendices|author checklist.*)\s*:?\s*$/iu', $t);
    }

    /** Placeholders of the template, or several of its options, are still there */
    private static function isUnfinished(array $lines): bool
    {
        $options = 0;
        foreach ($lines as $line) {
            if (preg_match(self::PLACEHOLDER, $line)) {
                return true;
            }
            $options += (int) preg_match(self::OPTIONS, $line);
        }
        return $options > 1;
    }

    /** "approved by the ethics committee" without any number (approval number, date) */
    private static function approvalWithoutNumber(string $text): bool
    {
        if (preg_match('/\b(not applicable|did not involve|not required|low(?: or|\/|-)? ?(?:negligible|minimal)?[ -]?risk|negligible risk|minimal risk|waived|exempt)/iu', $text)) {
            return false;
        }
        return preg_match('/\bapprov(?:ed|al)\b/iu', $text) && !preg_match('/\d/', $text);
    }
}
