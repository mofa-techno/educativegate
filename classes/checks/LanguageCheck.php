<?php

/**
 * @file classes/checks/LanguageCheck.php
 *
 * @class LanguageCheck
 *
 * @brief Check 1: the manuscript is written in English.
 *
 *  Each sentence of the title, abstract, keywords and manuscript body
 *  (excluding the references section) is classified as English, Indonesian or
 *  unknown with a local stop-word model, so no text leaves the journal server.
 *  The score is the share of English sentences among the classified ones.
 */

namespace EducativeGate\checks;

class LanguageCheck
{
    public const KEY = 'language';

    /** Minimum number of words for a sentence to be classified */
    public const MIN_WORDS = 4;

    /** Maximum number of non-English sentences kept as evidence */
    public const MAX_SAMPLES = 10;

    public const EN_WORDS = [
        'the', 'and', 'of', 'to', 'in', 'is', 'are', 'was', 'were', 'that', 'this', 'with', 'for', 'as', 'on',
        'by', 'be', 'an', 'it', 'from', 'at', 'which', 'or', 'these', 'those', 'their', 'has', 'have', 'had',
        'been', 'not', 'can', 'also', 'between', 'such', 'than', 'more', 'its', 'they', 'we', 'our', 'there',
        'but', 'into', 'how', 'what', 'who', 'would', 'should', 'may', 'will', 'both', 'each', 'during',
        'through', 'about', 'while', 'however', 'therefore', 'students', 'study', 'learning', 'research',
        'results', 'using', 'used', 'based', 'among', 'were', 'showed', 'shows', 'this', 'when', 'where',
        'because', 'other', 'most', 'some', 'many', 'only', 'very', 'well', 'do', 'does', 'did', 'his', 'her',
    ];

    public const ID_WORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'ini', 'itu', 'dengan', 'untuk', 'pada', 'adalah', 'dalam', 'tidak',
        'akan', 'oleh', 'sebagai', 'juga', 'atau', 'karena', 'bahwa', 'dapat', 'telah', 'sudah', 'lebih',
        'para', 'ada', 'menjadi', 'serta', 'tersebut', 'secara', 'hasil', 'penelitian', 'siswa', 'terhadap',
        'antara', 'bagi', 'kami', 'kita', 'mereka', 'belum', 'sangat', 'hal', 'maka', 'namun', 'sehingga',
        'yaitu', 'merupakan', 'guru', 'pembelajaran', 'melalui', 'setiap', 'bisa', 'agar', 'kepada', 'tentang',
        'oleh', 'saat', 'masih', 'harus', 'banyak', 'sebuah', 'suatu', 'jika', 'kemudian', 'menggunakan',
        'berdasarkan', 'menunjukkan', 'peserta', 'didik', 'sekolah', 'adanya', 'bahasa', 'dilakukan',
    ];

    /**
     * @param array{passThreshold:int|float, reviseThreshold:int|float} $settings
     */
    public function run(Manuscript $m, array $settings): CheckResult
    {
        $pass = (float) ($settings['passThreshold'] ?? 90);
        $revise = (float) ($settings['reviseThreshold'] ?? 70);

        $parts = [
            'title' => $m->title,
            'abstract' => $m->abstract,
            'keywords' => implode('. ', $m->keywords),
            'body' => $m->getBodyText(),
        ];

        $total = 0;
        $english = 0;
        $perPart = [];
        $samples = [];
        foreach ($parts as $part => $text) {
            $partTotal = 0;
            $partEnglish = 0;
            // Titles and keyword lists are short: classify them as one unit.
            $units = in_array($part, ['title', 'keywords']) ? [trim($text)] : self::splitSentences($text);
            foreach ($units as $sentence) {
                if ($sentence === '') {
                    continue;
                }
                $lang = self::classify($sentence, in_array($part, ['title', 'keywords']) ? 2 : self::MIN_WORDS);
                if ($lang === null) {
                    continue;
                }
                $partTotal++;
                if ($lang === 'en') {
                    $partEnglish++;
                } elseif (count($samples) < self::MAX_SAMPLES) {
                    $samples[] = ['part' => $part, 'text' => mb_substr($sentence, 0, 300), 'language' => $lang];
                }
            }
            $perPart[$part] = [
                'sentences' => $partTotal,
                'english' => $partEnglish,
                'percent' => $partTotal ? round($partEnglish * 100 / $partTotal, 1) : null,
            ];
            $total += $partTotal;
            $english += $partEnglish;
        }

        $indonesianAbstract = $this->findIndonesianAbstract($m);
        $percent = $total ? round($english * 100 / $total, 1) : null;

        if ($percent === null) {
            $status = CheckResult::MANUAL;
            $summaryKey = 'plugins.generic.educativeGate.check.language.noText';
        } elseif ($percent >= $pass) {
            $status = CheckResult::PASS;
            $summaryKey = 'plugins.generic.educativeGate.check.language.summary';
        } elseif ($percent >= $revise) {
            $status = CheckResult::REVISE;
            $summaryKey = 'plugins.generic.educativeGate.check.language.summary';
        } else {
            $status = CheckResult::FAIL;
            $summaryKey = 'plugins.generic.educativeGate.check.language.summary';
        }

        // Only the metadata could be read: English metadata says nothing about the
        // manuscript itself (often written in Indonesian), so never pass on it alone.
        if ($status === CheckResult::PASS && !$m->hasFileText()) {
            $status = CheckResult::MANUAL;
            $summaryKey = 'plugins.generic.educativeGate.check.language.metadataOnly';
        }

        // The metadata abstract itself in Indonesian is always worth a revision.
        if ($status === CheckResult::PASS && ($perPart['abstract']['percent'] ?? 100) < $revise) {
            $status = CheckResult::REVISE;
        }

        return new CheckResult(
            self::KEY,
            $status,
            true,
            $percent,
            $summaryKey,
            ['percent' => $percent ?? 0],
            [
                'parts' => $perPart,
                'nonEnglishSamples' => $samples,
                'indonesianAbstract' => $indonesianAbstract,
                'bodyChecked' => $m->hasFileText(),
            ]
        );
    }

    /**
     * Locate an Indonesian abstract ("Abstrak") left in the manuscript file.
     *
     * @return array{paragraph:int, excerpt:string}|null
     */
    protected function findIndonesianAbstract(Manuscript $m): ?array
    {
        $paragraphs = $m->getBodyParagraphs();
        foreach ($paragraphs as $i => $p) {
            $t = trim($p['text']);
            if (preg_match('/^\s*abstrak\b/iu', $t)) {
                // The heading may be its own paragraph; take the following text as excerpt.
                $excerpt = mb_strlen($t) > 20 ? $t : '';
                for ($j = $i + 1; $excerpt === '' && $j < count($paragraphs); $j++) {
                    $excerpt = trim($paragraphs[$j]['text']); // skip empty lines after the heading
                }
                return ['paragraph' => $i + 1, 'excerpt' => mb_substr($excerpt, 0, 300)];
            }
        }
        // No "Abstrak" heading: look for a long Indonesian paragraph in the first part of the paper.
        foreach (array_slice($paragraphs, 0, 25, true) as $i => $p) {
            if (Manuscript::wordCount($p['text']) >= 60 && self::classify($p['text']) === 'id') {
                return ['paragraph' => $i + 1, 'excerpt' => mb_substr($p['text'], 0, 300)];
            }
        }
        return null;
    }

    /**
     * Split text into sentences.
     *
     * @return string[]
     */
    public static function splitSentences(string $text): array
    {
        $text = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text);
        if ($text === '') {
            return [];
        }
        // Break on sentence punctuation followed by space + capital/number, and on line breaks.
        $parts = preg_split('/(?<=[.!?])\s+(?=[\p{Lu}\p{N}"“(])|\n+/u', $text) ?: [];
        return array_values(array_filter(array_map('trim', $parts), function ($s) { return $s !== ''; }));
    }

    /**
     * Classify one sentence.
     *
     * @return string|null 'en', 'id' or null when undecidable
     */
    public static function classify(string $sentence, int $minWords = self::MIN_WORDS): ?string
    {
        static $en = null, $id = null;
        if ($en === null) {
            $en = array_flip(self::EN_WORDS);
            $id = array_flip(self::ID_WORDS);
        }
        preg_match_all('/\p{L}+/u', mb_strtolower($sentence), $m);
        $words = $m[0];
        if (count($words) < $minWords) {
            return null;
        }
        $enScore = 0.0;
        $idScore = 0.0;
        foreach ($words as $w) {
            if (isset($en[$w])) {
                $enScore += 1;
            }
            if (isset($id[$w])) {
                $idScore += 1;
            }
            // Indonesian affixes (me-/ber-/di- ... -kan/-nya/-an)
            if (mb_strlen($w) > 5 && preg_match('/(kan|nya)$/u', $w)) {
                $idScore += 0.5;
            }
            if (mb_strlen($w) > 6 && preg_match('/^(meng|meny|mem|men|ber|per|ter)\p{L}+an$/u', $w)) {
                $idScore += 0.5;
            }
            // English morphology
            if (mb_strlen($w) > 5 && preg_match('/(tion|ing|ness|ment|ally|ive|ed)$/u', $w)) {
                $enScore += 0.3;
            }
        }
        if ($enScore == 0 && $idScore == 0) {
            return null;
        }
        return $enScore > $idScore ? 'en' : 'id';
    }
}
