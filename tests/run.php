<?php

/**
 * @file tests/run.php
 *
 * Reads the author block of the sample manuscripts in tests/fixtures/ and
 * checks that every co-author is found with the right country.
 * Run: php tests/run.php   (exit code 1 when a test fails)
 */

$root = dirname(__DIR__);
foreach (['CheckResult', 'Manuscript', 'AuthorCountryCheck', 'LanguageCheck'] as $class) {
    require_once "$root/classes/checks/$class.php";
}
require_once "$root/classes/docx/DocxParser.php";
require_once "$root/classes/docx/DocParser.php";
require_once "$root/classes/docx/OdtParser.php";
require_once "$root/classes/docx/RtfParser.php";
require_once "$root/classes/pdf/PdfParser.php";

use EducativeGate\checks\AuthorCountryCheck;
use EducativeGate\checks\LanguageCheck;
use EducativeGate\checks\Manuscript;
use EducativeGate\docx\DocParser;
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
    // Word 97-2003 .doc, "(1)" markers, a line break inside the affiliation
    'I_word97_indonesian.doc' => ['Rina Kusuma' => 'ID', 'Ahmad Faiz Hamzah' => 'MY'],
    // OpenDocument: a footnote affiliation and a line break; RTF: \line and \u
    'O_zotero_mendeley.odt' => ['Rina Kusuma' => 'ID', 'Kim Min-jun' => 'KR'],
    'P_zotero_endnote.rtf' => ['Rina Kusuma' => 'ID', 'Nguyen Thi Lan' => 'VN'],
];
$parseAny = function (string $path): array {
    switch (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        case 'doc':
            return DocParser::parseFile($path);
        case 'odt':
            return \EducativeGate\docx\OdtParser::parseFile($path);
        case 'rtf':
            return \EducativeGate\docx\RtfParser::parseFile($path);
        default:
            return DocxParser::parseFile($path);
    }
};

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
    $path = __DIR__ . '/fixtures/' . $file;
    $parsed = $parseAny($path);
    $m = new Manuscript();
    $m->paragraphs = $parsed['paragraphs'];
    $m->footnotes = $parsed['footnotes'];
    $m->countryNames = $countries;
    $check($file, $m, $want);
}

// PDFs read by EducativeGate's own reader (no pdftotext on the server):
// LibreOffice (TrueType), reportlab (Type 1, ASCII85), wkhtmltopdf (Type0/CID fonts).
$pdfCases = [
    'J_libreoffice.pdf' => ['Lim Wei Ling' => 'SG', 'Hendra Gunawan' => 'ID'],
    'K_indonesian.pdf' => ['Rina Kusuma' => 'ID', 'Ahmad Faiz Hamzah' => 'MY'],
    'L_reportlab.pdf' => ['Dewi Rahmawati' => 'ID', 'Somchai Prasert' => 'TH'],
    'M_type0_cid.pdf' => ['Dewi Rahmawati' => 'ID', 'Nguyen Thi Lan' => 'VN'],
];
foreach ($pdfCases as $file => $want) {
    $m = new Manuscript();
    $m->paragraphs = \EducativeGate\pdf\PdfParser::paragraphs(\EducativeGate\pdf\PdfParser::extractText(__DIR__ . '/fixtures/' . $file));
    $m->countryNames = $countries;
    $m->fileType = 'pdf';
    $check($file . ' (PHP PDF reader)', $m, $want);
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

// Language: an Indonesian .doc with English metadata must not pass,
// and English metadata alone (file not read) must not pass either.
$lang = function (string $label, Manuscript $m, string $want) use (&$failed) {
    $m->title = 'The Effect of Project-Based Learning on Students Critical Thinking';
    $m->abstract = 'This study aims to determine the effect of project-based learning on the critical thinking skills of secondary school students. The method used was a quasi-experiment with a control group design. The results show that project-based learning can significantly improve students critical thinking skills.';
    $m->keywords = ['project-based learning', 'critical thinking'];
    $status = (new LanguageCheck())->run($m, ['passThreshold' => 90, 'reviseThreshold' => 70])->status;
    $ok = $status === $want;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok ? '' : " (expected $want, got $status)") . "\n";
    if (!$ok) {
        $failed++;
    }
};
$m = new Manuscript();
$parsed = DocParser::parseFile(__DIR__ . '/fixtures/I_word97_indonesian.doc');
$m->paragraphs = $parsed['paragraphs'];
$m->fileType = 'doc';
$lang('language: Indonesian .doc text', $m, 'fail');
$m = new Manuscript();
$m->fileType = 'other';
$lang('language: metadata only, file not read', $m, 'manual');
$m = new Manuscript();
$m->paragraphs = \EducativeGate\pdf\PdfParser::paragraphs(\EducativeGate\pdf\PdfParser::extractText(__DIR__ . '/fixtures/K_indonesian.pdf'));
$m->fileType = 'pdf';
$lang('language: Indonesian PDF read by the PHP reader', $m, 'fail');

// Ignoring a failed check: it no longer affects the label; undo restores it.
spl_autoload_register(function ($class) use ($root) {
    $file = "$root/classes/" . str_replace('\\', '/', substr($class, strlen('EducativeGate\\'))) . '.php';
    if (strpos($class, 'EducativeGate\\') === 0 && is_file($file)) {
        require_once $file;
    }
});
$parsed = DocxParser::parseFile(__DIR__ . '/fixtures/H_python_docx.docx');
$m = new Manuscript();
$m->paragraphs = $parsed['paragraphs'];
$m->citations = $parsed['citations'];
$m->fileType = 'docx';
$m->countryNames = $countries;
$m->title = 'Teacher Agency in Digital Classrooms';
$m->abstract = 'This paper describes how teachers use digital tools in their classrooms and how this shapes their agency.';
$m->authors = [['name' => 'Hendra Gunawan', 'country' => 'ID', 'affiliation' => 'Universitas Negeri Jakarta, Indonesia', 'email' => 'h@unj.ac.id']];
$settings = \EducativeGate\EducativeGateSettings::load(function () { return null; });
$report = (new \EducativeGate\EducativeGateEngine())->run($m, $settings);
// The foreign co-author in the file but not in the metadata makes "authors" revise; force a fail case:
foreach ($report['checks'] as $i => $c) {
    if ($c['key'] === 'authors') {
        $report['checks'][$i]['status'] = 'fail';
    }
}
$report['status'] = \EducativeGate\checks\CheckResult::overall($report['checks']);
$expect = function (string $label, bool $ok) use (&$failed) {
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$ok) {
        $failed++;
    }
};
$rev = ['checks' => [['key' => 'abstractFormat', 'status' => 'revise', 'affectsDecision' => true], ['key' => 'focusScope', 'status' => 'info', 'affectsDecision' => false]]];
$expect('ignore: orange (needs revision) check is ignorable, info is not', \EducativeGate\EducativeGateEngine::ignorableKeys($rev, ['abstractFormat', 'focusScope']) === ['abstractFormat']);
$expect('ignore: failed check is ignorable', in_array('authors', \EducativeGate\EducativeGateEngine::ignorableKeys($report, ['language', 'authors', 'references']), true));
$before = $report['status'];
$ignored = \EducativeGate\EducativeGateEngine::setIgnored($report, 'authors', ['by' => 'Editor', 'date' => '2026-12-19 23:00:00']);
$authors = array_values(array_filter($ignored['checks'], function ($c) { return $c['key'] === 'authors'; }))[0];
$expect('ignore: label no longer fail', $before === 'fail' && $ignored['status'] !== 'fail');
$expect('ignore: result kept, marked ignored', $authors['status'] === 'fail' && !empty($authors['ignored']) && empty($authors['affectsDecision']));
$expect('ignore: not offered again', !in_array('authors', \EducativeGate\EducativeGateEngine::ignorableKeys($ignored, ['authors']), true));
$undone = \EducativeGate\EducativeGateEngine::setIgnored($ignored, 'authors', null);
$expect('ignore: undo restores the label', $undone['status'] === 'fail' && empty($undone['ignored']));

// Authors in the file vs Contributors: 3 in the file, 1 in the metadata.
$parsed = DocxParser::parseFile(__DIR__ . '/fixtures/A_shift_enter.docx');
$m = new Manuscript();
$m->paragraphs = $parsed['paragraphs'];
$m->countryNames = $countries;
$m->authors = [['name' => 'Fauzi Ahmad', 'country' => 'ID', 'affiliation' => 'Universitas Negeri Padang, Indonesia', 'email' => 'a@unp.ac.id', 'orcid' => '']];
$match = (new \EducativeGate\checks\GuidelineChecks())->authorMatch($m)->toArray();
$expect('authorMatch: 2 of 3 authors missing from metadata', $match['status'] === 'revise' && $match['details']['missing'] === ['Siti Aminah', 'John Lee']);
$m->authors[] = ['name' => 'Siti Aminah', 'country' => 'ID', 'affiliation' => '', 'email' => ''];
$m->authors[] = ['name' => 'John Lee', 'country' => 'MY', 'affiliation' => '', 'email' => ''];
$expect('authorMatch: complete metadata passes', (new \EducativeGate\checks\GuidelineChecks())->authorMatch($m)->status === 'pass');
$m->authors[1]['country'] = '';
$m->authors[2]['country'] = 'ID';
$r = (new \EducativeGate\checks\GuidelineChecks())->authorMatch($m)->toArray();
$expect('authorMatch: country missing / different from the file', $r['status'] === 'revise'
    && array_column($r['details']['issues'], 'key') === ['countryNotInMetadata', 'countryMismatch']
    && $r['details']['issues'][1]['file'] === 'Malaysia' && $r['details']['issues'][1]['metadata'] === 'Indonesia');
// Author details: common country names are accepted in the affiliation.
$m2 = new Manuscript();
$m2->countryNames = $countries;
foreach (['Hanoi National University of Education, Vietnam', 'Stanford University, USA', 'University of Leeds, UK', 'Ankara University, Turkey'] as $aff) {
    $m2->authors[] = ['name' => 'Test Person', 'country' => 'VN', 'affiliation' => $aff, 'email' => ''];
}
$keys2 = array_column((new \EducativeGate\checks\GuidelineChecks())->authorFormat($m2, true)->details['issues'], 'key');
$expect('authorFormat: country chosen under Contributors is enough', !in_array('countryMissing', $keys2, true));
$m3 = new Manuscript();
$m3->countryNames = $countries;
$who = function (string $country, string $province, string $aff = 'Universitas Riau') use ($m3) {
    $m3->authors = [['name' => 'Test Person', 'country' => $country, 'province' => $province, 'affiliation' => $aff, 'email' => '', 'orcid' => '']];
    return array_column((new \EducativeGate\checks\GuidelineChecks())->authorFormat($m3, true, 'none', 'ID', true)->details['issues'], 'key');
};
$expect('authorFormat: affiliation, province and country are complete without a city', $who('ID', 'Riau') === []);
$expect('authorFormat: Indonesia without a province, unknown province', $who('ID', '') === ['provinceMissing'] && $who('ID', 'Atlantis') === ['provinceMissing']);
$expect('authorFormat: no province needed abroad', $who('MY', '', 'Universiti Malaya') === []);
$expect('authorFormat: no country', $who('', '') === ['countryMissing'] && $who('', '', 'University of Leeds, UK') === []);
$expect('authorMatch: no author block is skipped', (new \EducativeGate\checks\GuidelineChecks())->authorMatch(new Manuscript())->status === 'skipped');

// ORCID required: none / foreign / all (old checkbox still read).
$expect('orcid: old checkbox means foreign', \EducativeGate\EducativeGateSettings::orcidMode(['requireOrcid' => true, 'orcidRequired' => '']) === 'foreign');
$expect('orcid: default not required', \EducativeGate\EducativeGateSettings::orcidMode(['requireOrcid' => false, 'orcidRequired' => '']) === 'none');
$m = new Manuscript();
$m->countryNames = $countries;
$m->authors = [['name' => 'Budi Santoso', 'country' => 'ID', 'affiliation' => 'Universitas Negeri Malang, Indonesia', 'email' => 'b@um.ac.id', 'orcid' => '']];
$keys = function ($r) { return array_column($r->details['issues'], 'key'); };
$g = new \EducativeGate\checks\GuidelineChecks();
$expect('orcid all: missing ORCID flagged', in_array('orcidMissing', $keys($g->authorFormat($m, true, 'all', 'ID')), true));
$expect('orcid none: not flagged', !in_array('orcidMissing', $keys($g->authorFormat($m, true, 'none', 'ID')), true));
$m->authors[0]['orcid'] = 'https://orcid.org/0000-0002-1825-0097';
$expect('orcid all: valid ORCID accepted', !array_intersect(['orcidMissing', 'orcidInvalid'], $keys($g->authorFormat($m, true, 'all', 'ID'))));

// Citations vs reference list, recent references, author block and anonymity.
$parsed = DocxParser::parseFile(__DIR__ . '/fixtures/N_citations.docx');
$m = new Manuscript();
$m->paragraphs = $parsed['paragraphs'];
$m->submittedYear = 2026;
$g = new \EducativeGate\checks\GuidelineChecks();
$cm = $g->citationMatch($m, true)->toArray();
$byKey = [];
foreach ($cm['details']['issues'] as $issue) {
    $byKey[$issue['key']][] = $issue['name'];
}
$expect('citationMatch: Liu (2016) cited but not listed', ($byKey['citedNotListed'] ?? []) === ['Liu, 2016']);
$expect('citationMatch: Topping 2017 vs 2015 is a year difference', ($byKey['citationYearDiffers'] ?? []) === ['Topping, 2017 → Topping (2015)']);
$expect('citationMatch: Zhang (2022) listed but not cited', ($byKey['listedNotCited'] ?? []) === ['Zhang (2022)']);
$expect('citationMatch: et al., dkk., "and" and "&" citations match', $cm['status'] === 'revise' && $cm['summaryParams']['citations'] === 7);
$rr = $g->referenceRecency($m, 10, 80, true)->toArray();
$expect('referenceRecency: 4 of 7 since 2016 is 57.1%, below 80%', $rr['status'] === 'revise' && $rr['summaryParams']['percent'] == 57.1 && $rr['summaryParams']['since'] === 2016);
$expect('referenceRecency: passes with a 50% minimum', $g->referenceRecency($m, 10, 50, true)->status === 'pass');
$m->authors = [['name' => 'Rina Kusuma', 'familyName' => 'Kusuma', 'country' => 'ID', 'affiliation' => '', 'email' => '']];
$o = new \EducativeGate\checks\OptionalChecks();
$expect('anonymity: names in the author block are allowed', $o->anonymity($m, true, true)->status === 'pass');
$expect('anonymity: flagged when the author block must be anonymous too', $o->anonymity($m, true, false)->status === 'revise');

// ODT and RTF: reference-manager citations are found and left out of the typed text.
foreach (['O_zotero_mendeley.odt' => ['zotero' => 1, 'mendeley' => 1], 'P_zotero_endnote.rtf' => ['zotero' => 1, 'endnote' => 1]] as $file => $want) {
    $p = $parseAny(__DIR__ . '/fixtures/' . $file);
    $managers = array_count_values(array_column($p['citations'], 'manager'));
    ksort($managers);
    ksort($want);
    $manual = implode(' ', array_column($p['paragraphs'], 'manualText'));
    $expect($file . ': citations ' . json_encode($want) . ', bibliography, typed text without them',
        $managers === $want && $p['bibliographies'] === ['zotero'] && strpos($manual, 'Hyland & Hyland, 2019') === false
        && strpos($manual, 'Sari') !== false && ($p['properties']['creator'] ?? '') === 'Rina Kusuma');
}
$m = new Manuscript();
$m->paragraphs = $parseAny(__DIR__ . '/fixtures/N_citations.odt')['paragraphs'];
$odtCm = (new \EducativeGate\checks\GuidelineChecks())->citationMatch($m, true)->toArray();
$expect('N_citations.odt: same citation results as the .docx', $odtCm['summaryParams'] === $cm['summaryParams']);

// DOIs in Crossref (no network in tests: a fake lookup, and the parser of the API answer).
$expect('crossref: DOIs taken from entries', \EducativeGate\checks\CrossrefClient::doisIn('Smith (2015). Title. https://doi.org/10.1086/681947.') === ['10.1086/681947']);
$found = \EducativeGate\checks\CrossrefClient::parseResponse(200, '{"status":"ok","message":{"title":["Formative assessment and writing"],"issued":{"date-parts":[[2015,3]]}}}');
$expect('crossref: a 200 answer gives title and year', $found === ['status' => 'found', 'title' => 'Formative assessment and writing', 'year' => 2015]);
$expect('crossref: 404 is an unknown DOI, 503 an error', \EducativeGate\checks\CrossrefClient::parseResponse(404, 'Resource not found.')['status'] === 'missing'
    && \EducativeGate\checks\CrossrefClient::parseResponse(503, '')['status'] === 'error');
$m = new Manuscript();
$m->paragraphs = [
    ['text' => 'Introduction', 'manualText' => 'Introduction', 'style' => ''],
    ['text' => 'References', 'manualText' => 'References', 'style' => ''],
    ['text' => 'Graham, S. (2015). Formative assessment and writing. The Elementary School Journal. https://doi.org/10.1086/681947', 'manualText' => '', 'style' => ''],
    ['text' => 'Lee, A. (2020). Peer review in classrooms. System, 90. https://doi.org/10.1016/j.system.2020.102222', 'manualText' => '', 'style' => ''],
    ['text' => 'Made, U. (2021). An invented study of teachers. Jurnal X. https://doi.org/10.9999/invented.2021', 'manualText' => '', 'style' => ''],
];
$fake = function (array $dois) {
    return [
        '10.1086/681947' => ['status' => 'found', 'title' => 'Formative Assessment and Writing'],
        '10.1016/j.system.2020.102222' => ['status' => 'found', 'title' => 'Machine translation in language teaching and learning'],
        '10.9999/invented.2021' => ['status' => 'missing'],
    ];
};
$dv = (new \EducativeGate\checks\GuidelineChecks())->doiVerify($m, true, $fake)->toArray();
$expect('doiVerify: unknown DOI and DOI of another work are reported', $dv['status'] === 'revise'
    && array_column($dv['details']['issues'], 'key') === ['doiOtherWork', 'doiNotFound'] && $dv['summaryParams']['found'] === 2);
$offline = function (array $dois) { return array_fill_keys($dois, ['status' => 'error']); };
$expect('doiVerify: skipped when Crossref cannot be reached', (new \EducativeGate\checks\GuidelineChecks())->doiVerify($m, true, $offline)->status === 'skipped');

// The 2027 article template: filled in, still blank, and single statements.
$d = new \EducativeGate\checks\DeclarationChecks();
$fixture = function (string $file) use ($countries) {
    $p = DocxParser::parseFile(__DIR__ . '/fixtures/' . $file);
    $m = new Manuscript();
    $m->paragraphs = $p['paragraphs'];
    $m->footnotes = $p['footnotes'];
    $m->countryNames = $countries;
    $m->submittedYear = 2027;
    return $m;
};
$m = $fixture('Q_article_template_filled.docx');
$check('Q_article_template_filled.docx', $m, ['Rina Kusuma' => 'ID', 'Lim Wei Ling' => 'SG', 'Budi Santoso' => 'ID']);
$r = $d->run($m, true);
$expect('declarations: filled template passes, 7 of 7', $r->status === 'pass' && $r->score === 7);
$expect('structure: filled template passes', $g->structure($m, true)->status === 'pass');
$kw = $g->keywordsFormat($m, true);
$expect('keywords: read from the new template', $kw->status === 'pass' && $kw->details['count'] === 4);
$m = $fixture('R_article_template_blank.docx');
$r = $d->run($m, true);
$expect('declarations: blank template, all 7 unfinished', $r->status === 'revise' && array_unique($keys($r)) === ['declarationUnfinished'] && $r->score === 0);
$expect('structure: template text left in is reported', in_array('templateText', $keys($g->structure($m, true)), true));
$expect('references: the "References" row of the checklist page is not the reference list', count($m->getReferenceEntries()) === 6);

$text = function (array $lines) {
    $m = new Manuscript();
    foreach ($lines as $l) {
        $m->paragraphs[] = ['text' => $l, 'manualText' => $l, 'style' => ''];
    }
    return $m;
};
$good = [
    'contributions' => "Authors' contributions: A.A. designed the study [3].",
    'funding' => 'Funding Statement: None.',
    'conflict' => 'Declaration of Competing Interest. The authors declare none.',
    'ethics' => 'Ethics approval: Not applicable.',
    'consent' => 'Informed Consent Statement: Not applicable.',
    'data' => 'Data Availability Statement: On request from the author.',
    'ai' => 'Declaration of generative AI and AI-assisted technologies in the writing process: Not used.',
];
$with = function (array $change) use ($good, $text, $d) {
    return $d->run($text(array_merge(['Conclusions', 'Dance helps.'], array_values(array_filter(array_merge($good, $change), 'strlen')), ['References', 'Lee, A. (2024). Dance and mathematics in class. System, 90.'])), true);
};
$expect('declarations: other common headings, on one line', $with([])->status === 'pass');
$issue = function ($r) { return array_map(function ($i) { return $i['key'] . ':' . $i['name']; }, $r->details['issues']); };
$expect('declarations: a missing AI statement is named', $issue($with(['ai' => ''])) === ['declarationMissing:ai']);
$expect('declarations: an empty statement is named', $issue($with(['funding' => 'Funding'])) === ['declarationEmpty:funding']);
$expect('declarations: a placeholder left in is named', $issue($with(['funding' => 'Funding: This research was funded by [name of funder].'])) === ['declarationUnfinished:funding']);
$expect('declarations: approval without a number', $issue($with(['ethics' => 'Ethical approval: This study was approved by the ethics committee.'])) === ['ethicsNumber:ethics']);
$expect('declarations: low risk without approval is complete', $with(['ethics' => 'Ethical approval: This study involved low or negligible risk and did not need approval by a committee.'])->status === 'pass');
$expect('declarations: ethics and consent in one statement', $with(['ethics' => 'Ethics approval and consent to participate: Approved, number 12/2026; consent was obtained.', 'consent' => ''])->status === 'pass');
$expect('declarations: an ordinary sentence is not a heading', $issue($with(['funding' => 'Funding for schools has grown.'])) === ['declarationMissing:funding']);
$expect('declarations: information only when set so', $d->run($text(['Introduction', 'Text.']), false)->status === 'info');
$expect('declarations: no file text is skipped', $d->run(new Manuscript(), true)->status === 'skipped');
$expect('references: declarations after the list are not counted', count($text(['References', 'Lee, A. (2024). Dance and mathematics. System, 90.', 'Declarations', 'Funding', 'This research received no external funding.'])->getReferenceEntries()) === 1);

$m = new Manuscript();
$m->title = implode(' ', array_fill(0, 18, 'word'));
$expect('title: 18 words pass, 19 do not', $g->titleLength($m, 18, true)->status === 'pass'
    && ($m->title .= ' more') && $g->titleLength($m, 18, true)->status === 'revise');
$c = $g->content($text(['Introduction', 'The gap is clear. This study aims to help.', 'Methods', 'Design', 'A test.', 'Participants', 'Forty students were respondents; analysis used SPSS.',
    'Results', 'Good.', 'Conclusions', str_repeat('word ', 201), 'References']));
$expect('content: Methods subheadings are read, long Conclusions are noted', $keys($c) === ['conclusionLong'] && $c->status === 'info');
$expect('settings: defaults follow the Author Guidelines', $settings['abstractMin'] === 150 && $settings['abstractMax'] === 250
    && $settings['wordCountMin'] === 3000 && $settings['titleMaxWords'] === 18 && $settings['checkDeclarations'] === true);
$enabled = \EducativeGate\EducativeGateEngine::enabledChecks($settings);
$expect('engine: declarations and title length run', !array_diff(['declarations', 'titleLength'], $enabled));

// Found on a live submission: a Malaysian teacher institute, an Indonesian abstract, Crossref answering in part.
$m = new Manuscript();
$m->countryNames = $countries;
$run = function (string $aff) use ($m) {
    $m->authors = [['name' => 'Afza Afrina', 'country' => 'MY', 'affiliation' => $aff, 'email' => 'a@gmail.com', 'orcid' => '']];
    return (new AuthorCountryCheck())->run($m, ['homeCountry' => 'ID', 'minForeign' => 1, 'checkEmail' => false])->status;
};
$expect('authors: Institut Pendidikan Guru is Malaysian', $run('Institut Pendidikan Guru Kampus Darulaman') === 'pass');
$expect('authors: an Indonesian institute is still flagged', $run('Institut Agama Islam Negeri Kediri') === 'revise');
$m = $text(['Abstrak', '', 'Penelitian ini bertujuan untuk mendeskripsikan media.', 'Abstract', 'This study.', 'Introduction', 'Methods', 'Results', 'Discussion', 'Conclusion', 'References']);
$r = $g->structure($m, true);
$expect('structure: an Indonesian abstract is reported', $keys($r) === ['indonesianAbstract'] && $r->summaryParams['count'] === 1);
$la = (new LanguageCheck())->run($m, ['passThreshold' => 90, 'reviseThreshold' => 70])->details['indonesianAbstract'];
$expect('language: excerpt skips the empty line after "Abstrak"', strpos($la['excerpt'], 'Penelitian ini') === 0);
$m = $text(['References', 'Lee, A. (2024). Dance. https://doi.org/10.1000/a1', 'Kim, B. (2024). Music. https://doi.org/10.1000/a2']);
$r = $g->doiVerify($m, true, function () { return ['10.1000/a1' => ['status' => 'found', 'title' => 'Dance'], '10.1000/a2' => ['status' => 'error']]; });
$expect('doiVerify: DOIs without an answer are counted in the summary', substr($r->summaryKey, -7) === 'partial' && $r->summaryParams['errors'] === 1);

// The panel goes between Submission Files and Pre-Review Discussions.
$stage = '<div class="pkp_workflow_sidebar"></div><div class="pkp_workflow_content"><script>a</script><div id="submissionFilesGridDiv"></div><script>b</script><div id="queriesGrid"></div></div>';
$expect('panel: below Submission Files, above the discussions', strpos(\EducativeGate\PanelPosition::insert($stage, '[P]'), '<script>b</script>[P]<div id="queriesGrid"') !== false);
$expect('panel: at the top of an unknown stage template', \EducativeGate\PanelPosition::insert('<div class="pkp_workflow_content">x</div>', '[P]') === '<div class="pkp_workflow_content">[P]x</div>');

// Submission 2477: a co-author from Portugal without an ORCID still counts as foreign.
$m = new Manuscript();
$m->countryNames = $countries;
$m->authors = [['name' => 'Edi Istiyono', 'country' => 'ID', 'affiliation' => 'Universitas Negeri Yogyakarta', 'email' => 'e@uny.ac.id', 'orcid' => '0000-0002-1825-0097'],
    ['name' => 'Luis Cardoso', 'country' => 'PT', 'affiliation' => 'Politécnico de Portalegre, Portalegre, Portugal', 'email' => 'l@uportalegre.pt', 'orcid' => '']];
$s2 = ['homeCountry' => 'ID', 'minForeign' => 1, 'checkEmail' => true, 'requireOrcid' => true];
$r = (new AuthorCountryCheck())->run($m, $s2);
$expect('authors: a foreign author without ORCID counts, with the name', $r->status === 'pass' && $r->summaryParams['names'] === 'Luis Cardoso (Portugal)' && !$r->details['issues']);
$orcidNames = function (string $mode) use ($g, $m) { return array_column(array_filter($g->authorFormat($m, true, $mode, 'ID')->details['issues'], function ($i) { return $i['key'] === 'orcidMissing'; }), 'name'); };
$expect('orcid: reported once, with the author details', $orcidNames('all') === ['Luis Cardoso'] && $orcidNames('foreign') === ['Luis Cardoso'] && $orcidNames('none') === []);
$m->authors[1] = ['name' => 'Afza', 'country' => 'MY', 'affiliation' => 'Universitas Riau', 'email' => 'a@unri.ac.id', 'orcid' => ''];
$r = (new AuthorCountryCheck())->run($m, $s2);
$expect('authors: the reason is named when a declared foreign author does not count', $r->status === 'revise' && array_column($r->details['issues'], 'key') === ['foreignAffiliationHome', 'foreignEmailHome']);

// Last day for the revision.
$D = '\EducativeGate\RevisionDeadline';
$expect('deadline: 14 days after the request, none when switched off', $D::due('2027-01-01', 14) === '2027-01-15' && $D::due('2027-02-20', 14) === '2027-03-06' && $D::due('2027-01-01', 0) === '');
$expect('deadline: a reminder keeps the day; a new file or a passed day starts a new period', $D::due('2027-01-10', 14, '2027-01-15') === '2027-01-15'
    && $D::due('2027-01-10', 14, '2027-01-15', true) === '2027-01-24' && $D::due('2027-01-16', 14, '2027-01-15') === '2027-01-30');
$expect('deadline: days left and late', $D::daysLeft('2027-01-01', '2027-01-15') === 14 && $D::daysLeft('2027-01-15', '2027-01-15') === 0 && $D::daysLeft('2027-01-18', '2027-01-15') === -3);
$expect('deadline: found in the message unless the editor changed it', $D::text('2027-08-05', 'id_ID') === '5 Agustus 2027' && $D::isIn('<p>by 15&nbsp;January 2027.</p>', '2027-01-15') && !$D::isIn('by 30 January 2027', '2027-01-15'));

// Accreditation recap: suggested provinces, and who is counted.
$guess = function (string $a) { return \EducativeGate\ProvinceGuess::of($a); };
$expect('province guess: names that mislead', [$guess('Universitas Riau Kepulauan'), $guess('UIN Syarif Hidayatullah Jakarta'), $guess('Universitas Mercu Buana Yogyakarta'), $guess('Universitas Islam Indonesia'), $guess('UIN Sultan Maulana Hasanuddin Banten')]
    === ['Kepulauan Riau', 'Banten', 'DI Yogyakarta', 'DI Yogyakarta', 'Banten']);
$expect('province guess: city, English province name, none, conflict', [$guess('University of Jember'), $guess('A School, East Java'), $guess('SD Negeri 5'), $guess('Jakarta and Bandung')] === ['Jawa Timur', 'Jawa Timur', '', '']);
$p = function (string $g, string $id, string $aff, string $c, string $prov = '') { return ['group' => $g, 'person' => $id, 'name' => $id, 'affiliation' => $aff, 'country' => $c, 'province' => $prov]; };
$people = [$p('authors', 'rina', 'Universitas Riau', 'ID'), $p('authors', 'rina', 'universitas riau.', 'ID'), $p('authors', 'sari', 'Universitas Jambi', 'ID', 'Jambi'),
    $p('authors', 'ali', 'Universiti Malaya', 'MY'), $p('authors', 'kim', 'Seoul National University, South Korea', ''), $p('editors', 'edi', 'Universitas Riau', ''), $p('reviewers', 'tono', '', 'ID')];
$sum = \EducativeGate\AccreditationSummary::build($people, [], $countries);
$expect('accreditation: suggestions are not counted', $sum['groups']['authors'] === ['people' => 4, 'provinces' => 1, 'countries' => 3, 'open' => 1] && count($sum['pending']) === 2);
$riau = \EducativeGate\AccreditationSummary::key('Universitas Riau', '');
$sum = \EducativeGate\AccreditationSummary::build($people, [$riau => 'Riau'], $countries);
$expect('accreditation: a confirmed institution counts for everyone there', $sum['provinces'] === ['Jambi' => ['authors' => 1], 'Riau' => ['authors' => 1, 'editors' => 1]] && $sum['groups']['authors']['open'] === 0 && $sum['groups']['reviewers']['open'] === 1);
$sum = \EducativeGate\AccreditationSummary::build($people, [$riau => '-skip-'], $countries);
$expect('accreditation: "do not count" leaves people out', $sum['groups']['editors']['people'] === 0 && $sum['groups']['authors']['people'] === 3);
$expect('accreditation: CSV cells are no formulas', \EducativeGate\AccreditationSummary::csvCell('=1+1') === "'=1+1" && \EducativeGate\AccreditationSummary::csvCell('Riau') === 'Riau');

// Every check and finding has its text in both languages.
$used = [];
foreach (glob("$root/classes/checks/*.php") as $file) {
    preg_match_all("/'key' => '(\w+)', 'name'/", file_get_contents($file), $mm);
    foreach ($mm[1] as $k) {
        $used[] = "issue.$k";
    }
}
foreach ($enabled as $k) {
    $used[] = "checkName.$k";
}
foreach (array_keys(\EducativeGate\checks\DeclarationChecks::HEADINGS) as $k) {
    $used[] = "declaration.$k";
}
preg_match_all('/educativeGate\.(accreditation\.[a-zA-Z.]+[a-zA-Z])"/', file_get_contents("$root/templates/accreditation.tpl"), $mm);
$used = array_merge($used, $mm[1]);
foreach (['declarations', 'titleLength', 'template'] as $k) {
    $used[] = "email.reason.$k";
}
foreach (['en_US', 'id_ID'] as $l) {
    $po = file_get_contents("$root/locale/$l/locale.po");
    $lost = array_filter(array_unique($used), function ($k) use ($po) { return strpos($po, 'msgid "plugins.generic.educativeGate.' . $k . '"') === false; });
    $expect("locale $l: every text exists" . ($lost ? ' — missing ' . implode(', ', $lost) : ''), !$lost);
}

echo $failed ? "\n$failed test(s) failed\n" : "\nAll tests passed\n";
exit($failed ? 1 : 0);
