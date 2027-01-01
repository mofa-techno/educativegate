<?php

/**
 * @file classes/EducativeGateReportDAO.inc.php
 *
 * @class EducativeGateReportDAO
 *
 * @brief Stores EducativeGate reports (one row per check run) in educativegate_reports.
 */

require_once(__DIR__ . '/EducativeGateSchemaMigration.inc.php');

use EducativeGate\EducativeGateEngine;
use Illuminate\Database\Capsule\Manager as Capsule;

class EducativeGateReportDAO {

	/** Trigger of the author's own check in the submission wizard (not an editorial report) */
	const SELF_CHECK = 'selfcheck';

	/** @var bool */
	private static $tableChecked = false;

	/**
	 * Create the table if the plugin was copied in without running its
	 * installation migration (e.g. deployed by FTP, not via the plugin gallery).
	 */
	public function ensureTable() {
		if (!self::$tableChecked) {
			self::$tableChecked = true;
			$migration = new EducativeGateSchemaMigration();
			if (!Capsule::schema()->hasTable(EducativeGateSchemaMigration::TABLE)) {
				$migration->up();
			} else {
				$migration->upgrade();
			}
		}
	}

	public function insert($submissionId, $contextId, array $report, $trigger) {
		$this->ensureTable();
		$scores = EducativeGateEngine::scores($report);
		$json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		return (int) Capsule::table(EducativeGateSchemaMigration::TABLE)->insertGetId(array(
			'submission_id' => (int) $submissionId,
			'context_id' => (int) $contextId,
			'status' => $report['status'],
			'score_language' => $scores['language'],
			'score_authors' => $scores['authors'],
			'score_references' => $scores['references'],
			'details' => $json === false ? '{}' : $json,
			'trigger_name' => substr((string) $trigger, 0, 32),
			'date_created' => Core::getCurrentDate(),
		), 'report_id');
	}

	/**
	 * Latest report of a submission, with `details` decoded.
	 */
	public function getLatest($submissionId) {
		$this->ensureTable();
		$row = Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('submission_id', (int) $submissionId)
			->where('trigger_name', '<>', self::SELF_CHECK)
			->orderBy('report_id', 'desc')
			->first();
		return $row ? $this->toArray($row) : null;
	}

	/**
	 * The editorial report just before this one (to compare before/after a revision).
	 */
	public function getPrevious($submissionId, $reportId) {
		$this->ensureTable();
		$row = Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('submission_id', (int) $submissionId)
			->where('trigger_name', '<>', self::SELF_CHECK)
			->where('report_id', '<', (int) $reportId)
			->orderBy('report_id', 'desc')
			->first();
		return $row ? $this->toArray($row) : null;
	}

	/**
	 * The author's self-checks of a submission: how many and the last one.
	 *
	 * @return array{count: int, last: array|null}
	 */
	public function getSelfChecks($submissionId) {
		$this->ensureTable();
		$query = Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('submission_id', (int) $submissionId)
			->where('trigger_name', self::SELF_CHECK);
		$count = (int) (clone $query)->count();
		$row = $count ? $query->orderBy('report_id', 'desc')->first() : null;
		return array('count' => $count, 'last' => $row ? $this->toArray($row) : null);
	}

	/**
	 * Self-check statistics of a context: submissions the authors checked
	 * themselves, and how many of them were then submitted.
	 *
	 * @return array{checked: int, submitted: int, notSubmitted: int, runs: int}
	 */
	public function getSelfCheckStats($contextId) {
		$this->ensureTable();
		$table = EducativeGateSchemaMigration::TABLE;
		$rows = Capsule::table($table . ' as e')
			->leftJoin('submissions as s', 's.submission_id', '=', 'e.submission_id')
			->where('e.context_id', (int) $contextId)
			->where('e.trigger_name', self::SELF_CHECK)
			->groupBy('e.submission_id', 's.submission_progress')
			->selectRaw('e.submission_id, s.submission_progress, COUNT(*) as runs')
			->get();
		$out = array('checked' => 0, 'submitted' => 0, 'notSubmitted' => 0, 'runs' => 0);
		foreach ($rows as $r) {
			$out['checked']++;
			$out['runs'] += (int) $r->runs;
			if ($r->submission_progress !== null && (int) $r->submission_progress === 0) {
				$out['submitted']++;
			} else {
				$out['notSubmitted']++;
			}
		}
		return $out;
	}

	/**
	 * All reports of a submission, newest first (without details).
	 */
	public function getHistory($submissionId, $limit = 20) {
		$this->ensureTable();
		$rows = Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('submission_id', (int) $submissionId)
			->where('trigger_name', '<>', self::SELF_CHECK)
			->orderBy('report_id', 'desc')
			->limit($limit)
			->get(array('report_id', 'status', 'trigger_name', 'editor_action', 'date_created'));
		$out = array();
		foreach ($rows as $r) {
			$out[] = (array) $r;
		}
		return $out;
	}

	/**
	 * Save a changed report (e.g. a check ignored by the editor): details, status and scores.
	 */
	public function updateReport($reportId, array $report) {
		$this->ensureTable();
		$scores = EducativeGateEngine::scores($report);
		$json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('report_id', (int) $reportId)
			->update(array(
				'status' => $report['status'],
				'score_language' => $scores['language'],
				'score_authors' => $scores['authors'],
				'score_references' => $scores['references'],
				'details' => $json === false ? '{}' : $json,
			));
	}

	public function setEditorAction($reportId, $action, $userId) {
		$this->ensureTable();
		Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('report_id', (int) $reportId)
			->update(array('editor_action' => substr((string) $action, 0, 16), 'editor_user_id' => $userId));
	}

	/**
	 * Record that this report was e-mailed to the authors.
	 *
	 * @param string $due Last day for the revised manuscript (Y-m-d), '' when none was given
	 */
	public function markEmailed($reportId, $due = '') {
		$this->ensureTable();
		Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('report_id', (int) $reportId)
			->update(array('date_emailed' => Core::getCurrentDate(), 'date_due' => $due !== '' ? $due : null));
	}

	/**
	 * Latest report that was e-mailed to the authors (what the author may see).
	 */
	public function getLatestEmailed($submissionId) {
		$this->ensureTable();
		$row = Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('submission_id', (int) $submissionId)
			->whereNotNull('date_emailed')
			->orderBy('report_id', 'desc')
			->first();
		return $row ? $this->toArray($row) : null;
	}

	/**
	 * Submissions whose latest message to the authors gave a last day for the revision.
	 *
	 * @return array<int,bool> submission id => true
	 */
	public function getWithDeadline($contextId) {
		$this->ensureTable();
		$ids = Capsule::table(EducativeGateSchemaMigration::TABLE)
			->where('context_id', (int) $contextId)
			->whereNotNull('date_due')
			->distinct()
			->pluck('submission_id')
			->all();
		return array_fill_keys(array_map('intval', $ids), true);
	}

	/**
	 * Editors assigned to the submissions of a journal: users in a Journal
	 * Manager or Section Editor group with a stage assignment, in any stage.
	 *
	 * @return array<int,int[]> submission id => user ids
	 */
	public function getEditorAssignments($contextId) {
		$rows = Capsule::table('stage_assignments as sa')
			->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
			->join('submissions as s', 's.submission_id', '=', 'sa.submission_id')
			->where('s.context_id', (int) $contextId)
			->whereIn('ug.role_id', array(defined('ROLE_ID_MANAGER') ? ROLE_ID_MANAGER : 16, defined('ROLE_ID_SUB_EDITOR') ? ROLE_ID_SUB_EDITOR : 17))
			->select('sa.submission_id', 'sa.user_id')
			->distinct()
			->get();
		$out = array();
		foreach ($rows as $r) {
			$out[(int) $r->submission_id][] = (int) $r->user_id;
		}
		return $out;
	}

	/**
	 * Latest status (not the author's self-checks) of some submissions of a journal.
	 *
	 * @return array<int,string> submission id => status
	 */
	public function getLatestStatuses($contextId, array $submissionIds) {
		$this->ensureTable();
		if (!$submissionIds) {
			return array();
		}
		$table = EducativeGateSchemaMigration::TABLE;
		$rows = Capsule::table($table)
			->whereIn('report_id', function ($q) use ($table, $contextId, $submissionIds) {
				$q->from($table)
					->selectRaw('MAX(report_id)')
					->where('context_id', (int) $contextId)
					->whereIn('submission_id', array_map('intval', $submissionIds))
					->where('trigger_name', '<>', self::SELF_CHECK)
					->groupBy('submission_id');
			})
			->get(array('submission_id', 'status'));
		$out = array();
		foreach ($rows as $r) {
			$out[(int) $r->submission_id] = (string) $r->status;
		}
		return $out;
	}

	/** Submissions of a journal the user has any stage assignment on. */
	public function getAssignedSubmissionIds($contextId, $userId) {
		return Capsule::table('stage_assignments as sa')
			->join('submissions as s', 's.submission_id', '=', 'sa.submission_id')
			->where('s.context_id', (int) $contextId)
			->where('sa.user_id', (int) $userId)
			->distinct()
			->pluck('sa.submission_id')
			->map(function ($id) {
				return (int) $id;
			})
			->all();
	}

	/**
	 * Latest report of every submission in a context, newest first.
	 */
	public function getLatestForContext($contextId, $limit = 2000) {
		$this->ensureTable();
		$table = EducativeGateSchemaMigration::TABLE;
		$rows = Capsule::table($table)
			->whereIn('report_id', function ($q) use ($table, $contextId) {
				$q->from($table)
					->selectRaw('MAX(report_id)')
					->where('context_id', (int) $contextId)
					->where('trigger_name', '<>', self::SELF_CHECK)
					->groupBy('submission_id');
			})
			->orderBy('report_id', 'desc')
			->limit($limit)
			->get();
		$out = array();
		foreach ($rows as $r) {
			$out[] = $this->toArray($r);
		}
		return $out;
	}

	private function toArray($row) {
		$a = (array) $row;
		$details = json_decode((string) $a['details'], true);
		$a['details'] = is_array($details) ? $details : array();
		return $a;
	}
}
