<?php

/**
 * @file classes/EducativeGateSettings.php
 *
 * @class EducativeGateSettings
 *
 * @brief Setting names, types and default values (see the design document,
 *  "Pengaturan plugin").
 */

namespace EducativeGate;

class EducativeGateSettings
{
    /** name => [type, default] */
    public const DEFINITIONS = [
        // Check 1: English
        'langPassThreshold' => ['int', 90],
        'langReviseThreshold' => ['int', 70],
        // Check 2: foreign co-author
        'homeCountry' => ['string', 'ID'],
        'minForeignAuthors' => ['int', 1],
        'checkEmailDomain' => ['bool', true],
        'requireOrcid' => ['bool', false],     // old setting (foreign authors only); read by orcidMode()
        'checkProvince' => ['bool', true],     // province of contributors from Indonesia (when the theme has the field)
        'orcidRequired' => ['string', ''],     // none | foreign | all ('' = from requireOrcid)
        // Check 3: reference manager
        'refPassThreshold' => ['int', 80],
        'acceptMendeley' => ['bool', true],
        'acceptZotero' => ['bool', true],
        'acceptEndnote' => ['bool', true],
        'acceptWord' => ['bool', true],
        'requireDocx' => ['bool', true],
        // Optional checks
        'checkTemplate' => ['bool', true],
        // Author Guidelines
        'guidelineAffectsLabel' => ['bool', true],
        'checkAuthorFormat' => ['bool', true],
        'checkAuthorMatch' => ['bool', true],
        'checkTitle' => ['bool', true],
        'titleMaxWords' => ['int', 18],
        'checkDeclarations' => ['bool', true],  // the seven statements of the article template
        'checkKeywords' => ['bool', true],
        'keywordsMin' => ['int', 3],
        'keywordsMax' => ['int', 5],
        'checkReferenceList' => ['bool', true],
        'refMinCount' => ['int', 25],
        'checkCitationMatch' => ['bool', true],
        'checkReferenceRecency' => ['bool', true],
        'checkDoiVerify' => ['bool', true],     // needs the server to reach api.crossref.org
        'refRecentYears' => ['int', 10],
        'refRecentPercent' => ['int', 80],
        'checkContent' => ['bool', true],
        'checkWordCount' => ['bool', true],
        'wordCountMin' => ['int', 3000],
        'wordCountMax' => ['int', 8000],
        'checkAbstractLength' => ['bool', true],
        'abstractMin' => ['int', 150],
        'abstractMax' => ['int', 250],
        'checkScope' => ['bool', true],
        'scopeTerms' => ['string', 'education, educational, teaching, teacher, learning, learner, student, school, curriculum, pedagogy, pedagogical, classroom, instruction, assessment, evaluation, literacy, higher education, university, e-learning, training, educational psychology, motivation, educational technology, digital learning, inclusive education, special needs, sustainable education, character education'],
        'checkAnonymity' => ['bool', true],
        'anonymityIgnoreAuthorBlock' => ['bool', true],   // names above the abstract are allowed
        'checkDuplicate' => ['bool', true],
        // Workflow
        'declineWithEducativeGate' => ['bool', true],
        'revisionDays' => ['int', 14],          // days to send the revised manuscript; 0 = no limit
        'emailReviseSubject' => ['string', ''],
        'emailReviseBody' => ['string', ''],
        'emailFailSubject' => ['string', ''],
        'emailFailBody' => ['string', ''],
        // Language of the messages to the author: auto (Indonesian for authors in Indonesia) | en_US | id_ID
        'messageLanguage' => ['string', 'auto'],
    ];

    /**
     * Resolve all settings, filling in defaults.
     *
     * @param callable $getter (string $name) => stored value or null returns the stored value or null
     */
    public static function load(callable $getter): array
    {
        $values = [];
        foreach (self::DEFINITIONS as $name => [$type, $default]) {
            $v = $getter($name);
            $values[$name] = ($v === null || ($v === '' && $type !== 'string'))
                ? $default
                : self::cast($type, $v);
        }
        return $values;
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    public static function cast(string $type, $value)
    {
        switch ($type) {
            case 'int':
                return (int) $value;
            case 'bool':
                return (bool) $value;
            default:
                return (string) $value;
        }
    }

    /** Choices for "ORCID required" */
    public const ORCID_MODES = ['none', 'foreign', 'all'];

    /**
     * Who must give a valid ORCID: nobody, the foreign co-authors, or all authors.
     * Journals set up before this choice existed keep their old checkbox.
     */
    public static function orcidMode(array $s): string
    {
        $mode = (string) ($s['orcidRequired'] ?? '');
        if (in_array($mode, self::ORCID_MODES, true)) {
            return $mode;
        }
        return !empty($s['requireOrcid']) ? 'foreign' : 'none';
    }

    /**
     * Reference managers accepted by the journal.
     *
     * @return string[]
     */
    public static function acceptedManagers(array $s): array
    {
        $out = [];
        foreach (['mendeley' => 'acceptMendeley', 'zotero' => 'acceptZotero', 'endnote' => 'acceptEndnote', 'word' => 'acceptWord'] as $key => $setting) {
            if (!empty($s[$setting])) {
                $out[] = $key;
            }
        }
        return $out;
    }
}
