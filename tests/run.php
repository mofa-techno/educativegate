<?php

/**
 * @file tests/run.php
 *
 * Reads the author block of the sample manuscripts in tests/fixtures/ and
 * checks that every co-author is found with the right country.
 * Run: php tests/run.php   (exit code 1 when a test fails)
 */

$root = dirname(__DIR__);
foreach (['CheckResult', 'Manuscript', 'AuthorCountryCheck'] as $class) {
    require_once "$root/classes/checks/$class.php";
}
require_once "$root/classes/docx/DocxParser.php";

use EducativeGate\checks\AuthorCountryCheck;
use EducativeGate\checks\Manuscript;
use EducativeGate\docx\DocxParser;

$countries = json_decode(file_get_contents(__DIR__ . '/fixtures/countries.json'), true);

/** file => [name => country] expected in the author block */
$cases = [
    'A_shift_enter.docx' => ['Ahmad Fauzi' => 'ID', 'Siti Aminah' => 'ID', 'John Lee' => 'MY'],
    'B_text_box.docx' => ['Nguyen Thi Lan' => 'VN', 'Budi Santoso' => 'ID'],
    'C_footnotes.docx' => ['Nur Hidayah' => 'ID', 'Somchai Prasert' => 'TH'],
    'D_many_blank_lines.docx' => ['Rina Wulandari' => 'ID', 'Ahmed Hassan' => 'EG'],
    'E_titles_degrees.docx' => ['Maria Santos' => 'PH', 'Ahmad Rizal' => 'ID'],
    'F_email_only.docx' => ['Tran Van Minh' => 'VN', 'Dewi Lestari' => 'ID'],
    'G_table.docx' => ['Kim Min-jun' => 'KR', 'Agus Salim' => 'ID'],
    'H_python_docx.docx' => ['Lim Wei Ling' => 'SG', 'Hendra Gunawan' => 'ID'],
];

$failed = 0;
$check = function (string $label, Manuscript $m, array $want) use (&$failed) {
    $got = [];
    foreach (AuthorCountryCheck::fileAuthors($m) as $row) {
        $got[$row['name']] = $row['country'];
    }
    $ok = $got == $want;
    // Only an Indonesian author in the OJS metadata: the foreign co-author must be reported.
    $m->authors = [['name' => 'Budi Indonesia', 'country' => 'ID', 'affiliation' => 'Universitas X', 'email' => 'b@x.ac.id']];
    $result = (new AuthorCountryCheck())->run($m, ['homeCountry' => 'ID', 'minForeign' => 1, 'checkEmail' => true])->toArray();
    $ok = $ok && $result['status'] === 'revise';
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok ? '' : "\n     expected " . json_encode($want) . "\n     got      " . json_encode($got) . ', status ' . $result['status']) . "\n";
    if (!$ok) {
        $failed++;
    }
};

foreach ($cases as $file => $want) {
    $parsed = DocxParser::parseFile(__DIR__ . '/fixtures/' . $file);
    $m = new Manuscript();
    $m->paragraphs = $parsed['paragraphs'];
    $m->footnotes = $parsed['footnotes'];
    $m->countryNames = $countries;
    $check($file, $m, $want);
}

// PDF text as pdftotext gives it: blocks of lines.
$text = "Implementing Inquiry Learning in Primary Science\n\nSari Puspita1, Mohd Azlan Ismail2\n1Universitas Negeri Semarang, Indonesia\n"
    . "2Universiti Sains Malaysia, Penang\nCorresponding: azlan@usm.my\n\nAbstract\nThis study ...";
$m = new Manuscript();
foreach (preg_split('/\n\s*\n/u', $text) as $block) {
    $flat = trim(preg_replace('/\s+/u', ' ', $block));
    $m->paragraphs[] = ['text' => $flat, 'manualText' => $flat, 'style' => '', 'lines' => array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'))];
}
$m->countryNames = $countries;
$check('PDF text', $m, ['Sari Puspita' => 'ID', 'Mohd Azlan Ismail' => 'MY']);

echo $failed ? "\n$failed test(s) failed\n" : "\nAll tests passed\n";
exit($failed ? 1 : 0);
