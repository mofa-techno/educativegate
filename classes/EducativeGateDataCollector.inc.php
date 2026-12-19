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

		return $m;
	}

	protected function readManuscriptFile(Manuscript $m, $submission, $preferRevision) {
		$file = $this->findManuscriptFile($submission, $preferRevision);
		if (!$file) {
			$m->fileType = 'none';
			return;
		}
		$name = (string) $file->getLocalizedData('name');
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		$m->fileName = $name;
		$m->fileType = $ext === 'docx' ? 'docx' : ($ext === 'pdf' ? 'pdf' : 'other');

		$tmp = tempnam(sys_get_temp_dir(), 'educativegate');
		try {
			$contents = Services::get('file')->fs->read($file->getData('path'));
			file_put_contents($tmp, $contents);
			if ($m->fileType === 'docx') {
				$parsed = DocxParser::parseFile($tmp);
				$m->paragraphs = $parsed['paragraphs'];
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

	protected function findManuscriptFile($submission, $preferRevision) {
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
				$ext = strtolower(pathinfo((string) $file->getLocalizedData('name'), PATHINFO_EXTENSION));
				$rank = array_search($ext, self::MANUSCRIPT_EXTENSIONS, true);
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
	 * Text of a PDF via poppler's pdftotext, when the server has it.
	 * Used only for the language check; PDFs keep no citation field codes.
	 */
	protected function pdfParagraphs($path) {
		$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
		if (!function_exists('shell_exec') || in_array('shell_exec', $disabled, true)) {
			return array();
		}
		$bin = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));
		if ($bin === '') {
			return array();
		}
		$text = (string) @shell_exec(escapeshellarg($bin) . ' -q -enc UTF-8 ' . escapeshellarg($path) . ' - 2>/dev/null');
		$paragraphs = array();
		foreach (preg_split('/\n\s*\n/u', $text) ?: array() as $block) {
			$t = trim((string) preg_replace('/\s+/u', ' ', $block));
			if ($t !== '') {
				$paragraphs[] = array('text' => $t, 'manualText' => $t, 'style' => '');
			}
		}
		return $paragraphs;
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
