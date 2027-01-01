<?php

/**
 * @file classes/EducativeGateDataCollector.inc.php
 *
 * @class EducativeGateDataCollector
 *
 * @brief Reads an OJS 3.3 submission (metadata, contributors and manuscript
 *  file) into a Manuscript object for the checks.
 */

import('lib.pkp.classes.submission.SubmissionFile'); // SUBMISSION_FILE_* constants

use EducativeGate\checks\Manuscript;
use EducativeGate\docx\DocxParser;
use EducativeGate\docx\DocParser;
use EducativeGate\docx\OdtParser;
use EducativeGate\docx\RtfParser;
use EducativeGate\pdf\PdfParser;
use Illuminate\Database\Capsule\Manager as Capsule;

class EducativeGateDataCollector {

	/** Extensions treated as a manuscript, in order of preference */
	const MANUSCRIPT_EXTENSIONS = array('docx', 'pdf', 'doc', 'odt', 'rtf');

	/**
	 * @param Submission $submission
	 * @param bool $preferRevision Prefer the newest revision file over the original upload
	 */
	public function collect($submission, $preferRevision = false) {
		$m = new Manuscript();
		$publication = $submission->getCurrentPublication();
		$locale = $submission->getData('locale') ?: AppLocale::getPrimaryLocale();

		$title = $publication->getData('title', $locale);
		$m->title = $this->plain((string) ($title !== null && $title !== '' ? $title : $publication->getLocalizedTitle()));
		$m->abstract = $this->plain((string) $publication->getData('abstract', $locale));
		$submitted = (string) $submission->getData('dateSubmitted');
		$m->submittedYear = preg_match('/^(\d{4})/', $submitted, $ym) ? (int) $ym[1] : 0;
		$keywords = (array) $publication->getData('keywords');
		$kw = isset($keywords[$locale]) ? $keywords[$locale] : (count($keywords) ? reset($keywords) : array());
		$m->keywords = array_values(array_filter((array) $kw));

		foreach ((array) $publication->getData('authors') as $author) {
			$m->authors[] = array(
				'name' => trim((string) $author->getFullName(false)),
				'givenName' => (string) $author->getLocalizedGivenName(),
				'familyName' => (string) $author->getLocalizedFamilyName(),
				'country' => (string) $author->getCountry(),
				'affiliation' => (string) $author->getLocalizedAffiliation(),
				'province' => (string) $author->getData('province'),
				'email' => (string) $author->getEmail(),
				'orcid' => (string) $author->getOrcid(),
			);
		}

		$m->countryNames = $this->countryNames();
		$this->readManuscriptFile($m, $submission, $preferRevision);
		$emails = array();
		foreach ($m->authors as $a) {
			$emails[] = $a['email'];
		}
		$m->otherActiveSubmissions = $this->otherActiveSubmissions($submission, $emails);
		$journal = Services::get('context')->get((int) $submission->getData('contextId'));
		$m->contactEmail = $journal ? (string) $journal->getData('contactEmail') : '';

		return $m;
	}

	protected function readManuscriptFile(Manuscript $m, $submission, $preferRevision) {
		$file = $this->findManuscriptFile($submission, $preferRevision);
		if (!$file) {
			$m->fileType = 'none';
			return;
		}
		$name = (string) $file->getLocalizedData('name');
		$ext = $this->fileExtension($file);
		$m->fileName = $name;
		// docx, doc, odt, rtf and pdf are read.
		$m->fileType = $ext !== '' ? $ext : 'other';

		$tmp = tempnam(sys_get_temp_dir(), 'educativegate');
		try {
			$contents = Services::get('file')->fs->read($file->getData('path'));
			file_put_contents($tmp, $contents);
			if (in_array($m->fileType, array('docx', 'doc', 'odt', 'rtf'), true)) {
				// Go by the content: a .doc may really be a .docx or an RTF, and so on.
				if (strncmp(ltrim($contents), '{\\rtf', 5) === 0) {
					$parsed = RtfParser::parseFile($tmp);
				} elseif (substr($contents, 0, 2) === 'PK') {
					$parsed = strpos(substr($contents, 0, 200), 'application/vnd.oasis.opendocument.text') !== false
						? OdtParser::parseFile($tmp) : DocxParser::parseFile($tmp);
				} else {
					$parsed = DocParser::parseFile($tmp);
				}
				$m->paragraphs = $parsed['paragraphs'];
				$m->footnotes = isset($parsed['footnotes']) ? $parsed['footnotes'] : array();
				$m->citations = $parsed['citations'];
				$m->bibliographies = $parsed['bibliographies'];
				$m->properties = $parsed['properties'];
			} elseif ($m->fileType === 'pdf') {
				$m->paragraphs = $this->pdfParagraphs($tmp);
			}
		} catch (Throwable $e) {
			error_log('EducativeGate: could not read the manuscript file of submission ' . $submission->getId() . ': ' . $e->getMessage());
		}
		@unlink($tmp);
	}

	public function findManuscriptFile($submission, $preferRevision) {
		$stages = $preferRevision
			? array(SUBMISSION_FILE_REVIEW_REVISION, SUBMISSION_FILE_SUBMISSION)
			: array(SUBMISSION_FILE_SUBMISSION);

		foreach ($stages as $stage) {
			$files = Services::get('submissionFile')->getMany(array(
				'submissionIds' => array($submission->getId()),
				'fileStages' => array($stage),
			));
			$best = null;
			$bestRank = PHP_INT_MAX;
			foreach ($files as $file) {
				$rank = array_search($this->fileExtension($file), self::MANUSCRIPT_EXTENSIONS, true);
				if ($rank === false) {
					continue;
				}
				// Prefer the better format; for the same format, the newest file.
				if ($rank < $bestRank || ($rank === $bestRank && $file->getId() > $best->getId())) {
					$best = $file;
					$bestRank = $rank;
				}
			}
			if ($best) {
				return $best;
			}
		}
		return null;
	}

	/**
	 * Format of a submission file. The name the author gave may have no
	 * extension (or a wrong one), so the stored path and the MIME type count too.
	 *
	 * @return string e.g. "docx", "pdf", or "" when unknown
	 */
	protected function fileExtension($file) {
		$byMime = array(
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
			'application/pdf' => 'pdf',
			'application/msword' => 'doc',
			'application/vnd.oasis.opendocument.text' => 'odt',
			'application/rtf' => 'rtf',
			'text/rtf' => 'rtf',
		);
		$candidates = array(
			strtolower(pathinfo((string) $file->getLocalizedData('name'), PATHINFO_EXTENSION)),
			strtolower(pathinfo((string) $file->getData('path'), PATHINFO_EXTENSION)),
		);
		$mime = strtolower(trim((string) $file->getData('mimetype')));
		if (isset($byMime[$mime])) {
			$candidates[] = $byMime[$mime];
		}
		foreach ($candidates as $ext) {
			if (in_array($ext, self::MANUSCRIPT_EXTENSIONS, true)) {
				return $ext;
			}
		}
		return '';
	}

	/**
	 * Paragraphs of a PDF: poppler's pdftotext when the server has it, otherwise
	 * (or when it gives no text) EducativeGate's own PDF reader in PHP.
	 * PDFs keep no citation field codes, so they serve the language, author
	 * and length checks only.
	 */
	protected function pdfParagraphs($path) {
		$text = '';
		$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
		if (function_exists('shell_exec') && !in_array('shell_exec', $disabled, true)) {
			$bin = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));
			if ($bin !== '') {
				$text = (string) @shell_exec(escapeshellarg($bin) . ' -q -enc UTF-8 ' . escapeshellarg($path) . ' - 2>/dev/null');
			}
		}
		if (trim($text) === '') {
			try {
				$text = PdfParser::extractText($path);
			} catch (Throwable $e) {
				$text = '';
			}
		}
		return PdfParser::paragraphs($text);
	}

	/**
	 * Other submissions still in progress in this journal that share an author e-mail.
	 */
	protected function otherActiveSubmissions($submission, array $emails) {
		$clean = array();
		foreach ($emails as $e) {
			$e = strtolower(trim((string) $e));
			if ($e !== '') {
				$clean[$e] = true;
			}
		}
		if (!$clean) {
			return array();
		}
		try {
			$ids = Capsule::table('authors AS a')
				->join('publications AS p', 'a.publication_id', '=', 'p.publication_id')
				->join('submissions AS s', 'p.submission_id', '=', 's.submission_id')
				->where('s.context_id', (int) $submission->getData('contextId'))
				->where('s.status', STATUS_QUEUED)
				->where('s.submission_progress', 0)
				->where('s.submission_id', '<>', (int) $submission->getId())
				->whereIn(Capsule::raw('LOWER(a.email)'), array_keys($clean))
				->distinct()
				->limit(20)
				->pluck('s.submission_id');
		} catch (Throwable $e) {
			return array();
		}
		$out = array();
		foreach ($ids as $id) {
			$other = Services::get('submission')->get((int) $id);
			if ($other && $other->getCurrentPublication()) {
				$out[] = array('id' => (int) $id, 'title' => $this->plain((string) $other->getCurrentPublication()->getLocalizedTitle()));
			}
		}
		return $out;
	}

	protected function countryNames() {
		static $names = null;
		if ($names !== null) {
			return $names;
		}
		$names = array();
		try {
			$isoCodes = new \Sokil\IsoCodes\IsoCodesFactory();
			foreach ($isoCodes->getCountries() as $country) {
				$names[$country->getAlpha2()] = $country->getName();
			}
		} catch (Throwable $e) {
			$names = array('ID' => 'Indonesia');
		}
		return $names;
	}

	protected function plain($html) {
		$text = html_entity_decode(strip_tags(str_replace(array('</p>', '<br>', '<br/>', '<br />'), "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return trim((string) preg_replace('/\s+/u', ' ', $text));
	}
}
