<?php

/**
 * @file classes/checks/CheckResult.php
 *
 * @class CheckResult
 *
 * @brief Outcome of one EducativeGate check.
 */

namespace EducativeGate\checks;

class CheckResult
{
    /** Status values. PASS/REVISE/FAIL are the three labels shown to editors. */
    public const PASS = 'pass';         // Lolos
    public const REVISE = 'revise';     // Perlu Revisi
    public const FAIL = 'fail';         // Tidak Memenuhi Syarat
    public const MANUAL = 'manual';     // Perlu dicek manual (counted as Perlu Revisi overall)
    public const INFO = 'info';         // Informational only
    public const SKIPPED = 'skipped';   // Disabled / not applicable

    /**
     * @param string $key Check identifier (language, authors, references, template, ...)
     * @param string $status One of the constants above
     * @param bool $affectsDecision Whether this check counts towards the overall label
     * @param float|int|null $score Main number shown to the editor (percentage or count)
     * @param string $summaryKey Locale key of a one-line summary
     * @param array $summaryParams Parameters for the summary locale key
     * @param array $details Free-form evidence (lists of sentences, authors, counts, ...)
     */
    /** @var string */
    public $key;
    /** @var string */
    public $status;
    /** @var bool */
    public $affectsDecision;
    /** @var float|int|null */
    public $score;
    /** @var string */
    public $summaryKey;
    /** @var array */
    public $summaryParams;
    /** @var array */
    public $details;

    public function __construct(
        string $key,
        string $status,
        bool $affectsDecision,
        $score,
        string $summaryKey,
        array $summaryParams = [],
        array $details = []
    ) {
        $this->key = $key;
        $this->status = $status;
        $this->affectsDecision = $affectsDecision;
        $this->score = $score;
        $this->summaryKey = $summaryKey;
        $this->summaryParams = $summaryParams;
        $this->details = $details;
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'status' => $this->status,
            'affectsDecision' => $this->affectsDecision,
            'score' => $this->score,
            'summaryKey' => $this->summaryKey,
            'summaryParams' => $this->summaryParams,
            'details' => $this->details,
        ];
    }

    /**
     * Combine the results of all checks into the overall label.
     *
     * @param array<array{status:string, affectsDecision:bool}> $results
     */
    public static function overall(array $results): string
    {
        $overall = self::PASS;
        foreach ($results as $r) {
            if (empty($r['affectsDecision'])) {
                continue;
            }
            if ($r['status'] === self::FAIL) {
                return self::FAIL;
            }
            if ($r['status'] === self::REVISE || $r['status'] === self::MANUAL) {
                $overall = self::REVISE;
            }
        }
        return $overall;
    }
}
