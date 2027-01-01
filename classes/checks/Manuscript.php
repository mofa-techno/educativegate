<?php

/**
 * @file classes/checks/Manuscript.php
 *
 * @class Manuscript
 *
 * @brief Everything the checks need to know about one submission, as plain
 *  PHP data. Built by SubmissionDataCollector inside OJS, or by hand in tests.
 */

namespace EducativeGate\checks;

class Manuscript
{
    /** @var string Metadata title (submission locale) */
    public $title = '';

    /** @var string Metadata abstract, HTML stripped */
    public $abstract = '';

    /** @var string[] Metadata keywords */
    public $keywords = [];

    /**
     * @var list<array{name:string, givenName?:string, familyName?:string, country:string, affiliation:string, email:string, orcid:string}>
     */
    public $authors = [];

    /** @var string docx|doc|pdf|odt|rtf|other|none */
    public $fileType = 'none';

    /** @var string|null Original file name of the checked manuscript */
    public $fileName = null;

    /**
     * @var list<array{text:string, manualText:string, style:string}> Paragraphs of the manuscript file
     */
    public $paragraphs = [];

    /** @var list<array{manager:string, source:string}> Citations inserted by reference managers */
    public $citations = [];

    /** @var list<string> Bibliographies inserted by reference managers (manager keys) */
    public $bibliographies = [];

    /** @var array<string,string> docProps/core.xml */
    public $properties = [];

    /** @var list<array{id:int, title:string}> Other active submissions by the same authors */
    public $otherActiveSubmissions = [];

    /** @var array<string,string> ISO 3166-1 alpha-2 => English country name */
    public $countryNames = [];

    /** @var string Journal's contact e-mail (sent to Crossref, which asks for one) */
    public $contactEmail = '';

    /** @var int Year the submission was sent (0 = unknown: the current year is used) */
    public $submittedYear = 0;

    /** @var array<string,string> Footnote/endnote texts of the file, keyed "fn:ID" / "en:ID" */
    public $footnotes = [];

    private $referencesIndex = null;
    private $referencesIndexResolved = false;

    public const REFERENCES_HEADING = '/^\s*(?:[0-9IVX]+\.?\s*)?(references?|reference list|bibliography|daftar pustaka|daftar rujukan|referensi|works cited|literature cited)\s*:?\s*$/iu';

    /**
     * Index of the paragraph holding the references heading, or null.
     */
    public function getReferencesIndex(): ?int
    {
        if (!$this->referencesIndexResolved) {
            $this->referencesIndexResolved = true;
            foreach ($this->paragraphs as $i => $p) {
                if (preg_match('/^\s*author checklist\b/iu', $p['text'])) {
                    break; // checklist page of the article template: has a "References" row
                }
                if (preg_match(self::REFERENCES_HEADING, $p['text'])) {
                    $this->referencesIndex = $i; // keep the last one
                }
            }
        }
        return $this->referencesIndex;
    }

    /**
     * Paragraphs before the references section.
     *
     * @return list<array{text:string, manualText:string, style:string}>
     */
    public function getBodyParagraphs(): array
    {
        $idx = $this->getReferencesIndex();
        return $idx === null ? $this->paragraphs : array_slice($this->paragraphs, 0, $idx);
    }

    /**
     * Index of the abstract heading ("Abstract", "Abstrak", also "Abstract: ...")
     * near the top of the file, or null. The author block is above it.
     */
    public function getAbstractIndex(): ?int
    {
        foreach (array_slice($this->paragraphs, 0, 80, true) as $i => $p) {
            if (preg_match('/^\s*(abstract|abstrak)\b/iu', (string) $p['text'])) {
                return $i;
            }
        }
        return null;
    }

    /**
     * Non-empty paragraphs after the references heading.
     *
     * @return string[]
     */
    public function getReferenceEntries(): array
    {
        $idx = $this->getReferencesIndex();
        if ($idx === null) {
            return [];
        }
        $entries = [];
        foreach (array_slice($this->paragraphs, $idx + 1) as $p) {
            $t = trim($p['text']);
            // Stop at an appendix / next major heading
            if (preg_match('/^\s*(appendix|appendices|lampiran|biographies|about the authors?|author checklist)\b/i', $t) && mb_strlen($t) < 60) {
                break;
            }
            // Declarations placed after the reference list are not references
            if (DeclarationChecks::isHeading($t)) {
                break;
            }
            if (mb_strlen($t) >= 15) {
                $entries[] = $t;
            }
        }
        return $entries;
    }

    public function getBodyText(): string
    {
        return implode("\n", array_column($this->getBodyParagraphs(), 'text'));
    }

    public function hasFileText(): bool
    {
        return count($this->paragraphs) > 0;
    }

    /**
     * Paragraphs that look like headings (Word heading style, or a short line).
     *
     * @return string[]
     */
    public function getHeadings(): array
    {
        $headings = [];
        foreach ($this->paragraphs as $p) {
            if (self::isHeading($p)) {
                $headings[] = trim($p['text']);
            }
        }
        return $headings;
    }

    /**
     * Does this paragraph look like a section heading (heading style, or a short line)?
     */
    public static function isHeading(array $p): bool
    {
        $t = trim($p['text']);
        if ($t === '') {
            return false;
        }
        $isStyle = (bool) preg_match('/^(heading|judul|title)\s*\d*$/i', $p['style']) || preg_match('/^Heading\d$/i', $p['style']);
        $isShort = self::wordCount($t) <= 6 && !preg_match('/[.,;:]$/', $t) && mb_strlen($t) <= 60;
        return $isStyle || $isShort;
    }

    /**
     * Text of the first section whose heading matches the regex, up to the next
     * heading, or, with $endRegexes, up to the next heading that matches one of
     * them (so that subheadings such as "Research Design" stay in the section).
     *
     * @param string[] $endRegexes
     */
    public function sectionText(string $headingRegex, array $endRegexes = []): string
    {
        $in = false;
        $out = [];
        foreach ($this->paragraphs as $p) {
            if (self::isHeading($p)) {
                if ($in) {
                    $ends = !$endRegexes;
                    foreach ($endRegexes as $re) {
                        $ends = $ends || preg_match($re, trim($p['text']));
                    }
                    if ($ends) {
                        break;
                    }
                    $out[] = $p['text'];
                    continue;
                }
                $in = (bool) preg_match($headingRegex, trim($p['text']));
                continue;
            }
            if ($in) {
                $out[] = $p['text'];
            }
        }
        return implode("\n", $out);
    }

    /**
     * Unicode-aware word count.
     */
    public static function wordCount(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’\-]*/u', $text);
    }
}
