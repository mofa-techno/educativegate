<?php

/**
 * @file EducativeGateHandler.inc.php
 *
 * @class EducativeGateHandler
 *
 * @brief /educativegate/... pages and actions:
 *  - index: recap of all screened submissions and monthly statistics
 *  - accreditation, saveProvinces, exportAccreditation: provinces and countries of
 *    authors, editors and reviewers for the accreditation application
 *  - recheck, sendEmail, ignore: buttons of the "EducativeGate" workflow tab
 *  - run: the "Start EducativeGate" button of the Submission stage panel
 *
 * A check runs only when an assigned editor starts it (no automatic runs).
 */

import('classes.handler.Handler');

use EducativeGate\checks\CheckResult;
use EducativeGate\AccreditationSummary;
use EducativeGate\EducativeGateEngine;
use EducativeGate\Provinces;

class EducativeGateHandler extends Handler {

	/** @var EducativeGatePlugin Set by EducativeGatePlugin::setPageHandler() */
	public static $plugin;

	public function __construct() {
		parent::__construct();
		// Load the editorial backend UI (styles, scripts, navigation menu).
		$this->_isBackendPage = true;
		$this->addRoleAssignment(
			array(ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER),
			array('index', 'export', 'accreditation', 'saveProvinces', 'exportAccreditation', 'statuses', 'recheck', 'sendEmail', 'ignore', 'ignoreCheck', 'run', 'bulkRun', 'email', 'discussion', 'moveFile', 'state')
		);
		$this->addRoleAssignment(
			array(ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT),
			array('statuses', 'recheck', 'sendEmail', 'ignore', 'ignoreCheck', 'run', 'bulkRun', 'email', 'discussion', 'moveFile', 'state')
		);
		// Running a check (recheck, run) also needs the user to be assigned to the
		// submission as an editor: see EducativeGatePlugin::canRunCheck().
	}

	public function authorize($request, &$args, $roleAssignments) {
		import('lib.pkp.classes.security.authorization.ContextAccessPolicy');
		$this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
		$op = $request->getRouter()->getRequestedOp($request);
		if (in_array($op, array('recheck', 'sendEmail', 'ignore', 'ignoreCheck', 'run', 'bulkRun', 'email', 'discussion', 'moveFile', 'state'), true)) {
			// Editors may only act on submissions they can access.
			import('lib.pkp.classes.security.authorization.SubmissionAccessPolicy');
			$this->addPolicy(new SubmissionAccessPolicy($request, $args, $roleAssignments, 'submissionId'));
		}
		return parent::authorize($request, $args, $roleAssignments);
	}

	/**
	 * Recap page: latest status of every submission + monthly statistics,
	 * with filters (status, editor, period), a CSV export and a re-check of
	 * several submissions (only those the user is assigned to as an editor).
	 */
	public function index($args, $request) {
		$this->setupTemplate($request);
		$plugin = self::$plugin;
		$context = $request->getContext();
		$data = $this->recapData($request, 200);

		$templateMgr = TemplateManager::getManager($request);
		$templateMgr->assign(array(
			'pageTitle' => __('plugins.generic.educativeGate.dashboard.title'),
			'educativeGateRows' => $data['rows'],
			'educativeGateMonths' => array_slice($data['months'], 0, 12, true),
			'educativeGateTotals' => $data['totals'],
			'educativeGateReasons' => $data['reasons'],
			'educativeGateFilter' => $data['filters']['status'],
			'educativeGateFilters' => $data['filters'],
			'educativeGateLate' => $data['late'],
			'educativeGateEditors' => $data['editors'],
			'educativeGateMatched' => $data['matched'],
			'educativeGateVersion' => $plugin->getVersionLabel(),
			'educativeGateSelfStats' => $plugin->getReportDao()->getSelfCheckStats($context->getId()),
			'educativeGateBulkUrl' => $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'bulkRun'),
		));
		$templateMgr->display($plugin->getTemplateResource('dashboard.tpl'));
	}

	/**
	 * CSV of the recap with the same filters (all matching submissions).
	 */
	public function export($args, $request) {
		$data = $this->recapData($request, 5000);
		$name = 'educativegate-' . date('Y-m-d') . '.csv';
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $name . '"');
		$out = fopen('php://output', 'w');
		fwrite($out, "\xEF\xBB\xBF");   // BOM: Excel opens the file as UTF-8
		fputcsv($out, array(
			'ID', __('plugins.generic.educativeGate.dashboard.submission'), __('plugins.generic.educativeGate.dashboard.authors'),
			'EducativeGate', __('plugins.generic.educativeGate.checkName.language') . ' (%)',
			__('plugins.generic.educativeGate.dashboard.foreignAuthors'), __('plugins.generic.educativeGate.checkName.references') . ' (%)',
			__('plugins.generic.educativeGate.dashboard.checked'), __('plugins.generic.educativeGate.deadline.title'), __('plugins.generic.educativeGate.dashboard.editorAction'),
			__('plugins.generic.educativeGate.dashboard.editors'), __('plugins.generic.educativeGate.dashboard.reasons'), 'URL',
		));
		foreach ($data['rows'] as $r) {
			fputcsv($out, array(
				$r['submissionId'], $r['title'], $r['authors'], __('plugins.generic.educativeGate.status.' . $r['status']),
				$r['language'], $r['authorsScore'], $r['references'], $r['date'], $r['deadline'] ? $r['deadline']['date'] : '',
				$r['editorAction'] ? __('plugins.generic.educativeGate.editorAction.' . $r['editorAction']) : '',
				implode('; ', $r['editors']), implode('; ', $r['reasons']), $r['url'],
			));
		}
		fclose($out);
		exit;
	}

	/** Institutions shown (and saved) at a time; PHP accepts 1000 form fields by default */
	const INSTITUTION_LIMIT = 400;

	/**
	 * Accreditation recap: provinces and countries of the journal's authors
	 * (articles published in the period), editors and reviewers.
	 */
	public function accreditation($args, $request) {
		$this->setupTemplate($request);
		$data = $this->accreditationData($request);
		$summary = $data['summary'];
		$templateMgr = TemplateManager::getManager($request);
		$templateMgr->assign(array(
			'pageTitle' => __('plugins.generic.educativeGate.accreditation.title'),
			'egSummary' => $summary,
			'egFilters' => $data['filters'],
			'egRoles' => $data['roles'],
			'egArticles' => $data['articles'],
			'egLists' => array(
				'pending' => array_slice($summary['pending'], 0, self::INSTITUTION_LIMIT, true),
				'confirmed' => array_slice($summary['confirmed'], 0, self::INSTITUTION_LIMIT, true),
			),
			'egCounts' => array('pending' => count($summary['pending']), 'confirmed' => count($summary['confirmed'])),
			'egTables' => array('provinces' => $summary['provinces'], 'countries' => $summary['countries']),
			'egLimit' => self::INSTITUTION_LIMIT,
			'egProvinces' => Provinces::NAMES,
			'egSaved' => $request->getUserVar('saved') === null ? '' : (int) $request->getUserVar('saved'),
			'egExportUrl' => $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'exportAccreditation', null, $data['filters']),
		));
		$templateMgr->display(self::$plugin->getTemplateResource('accreditation.tpl'));
	}

	/** Keep the provinces chosen on the page, then show it again. */
	public function saveProvinces($args, $request) {
		if (!$request->isPost() || !$request->checkCSRF()) {
			$request->redirect(null, 'educativegate', 'accreditation');
		}
		$data = $this->accreditationData($request);
		$known = $data['summary']['pending'] + $data['summary']['confirmed'];
		$saved = 0;
		foreach ((array) $request->getUserVar('p') as $key => $choice) {
			$choice = is_string($choice) ? trim($choice) : '';
			if (!isset($known[$key]) || $choice === $known[$key]['choice'] || ($choice !== '' && !AccreditationSummary::validChoice($choice))) {
				continue;
			}
			$data['dao']->confirm($request->getContext()->getId(), $key, $known[$key]['label'] !== '' ? $known[$key]['label'] : implode(', ', $known[$key]['names']), $choice, $request->getUser()->getId());
			$saved++;
		}
		$request->redirect(null, 'educativegate', 'accreditation', null, $data['filters'] + array('saved' => $saved));
	}

	/** CSV: the totals, then one line per person. */
	public function exportAccreditation($args, $request) {
		$data = $this->accreditationData($request);
		$t = function ($key, $params = array()) {
			return __('plugins.generic.educativeGate.accreditation.' . $key, $params);
		};
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="accreditation-' . date('Y-m-d') . '.csv"');
		$out = fopen('php://output', 'w');
		fwrite($out, "\xEF\xBB\xBF");   // BOM: Excel opens the file as UTF-8
		fputcsv($out, array($t('from'), $data['filters']['from'], $t('to'), $data['filters']['to']));
		fputcsv($out, array('', $t('provinces'), $t('countries'), $t('csv.people'), $t('csv.open')));
		foreach ($data['summary']['groups'] as $group => $g) {
			fputcsv($out, array($t('group.' . $group), $g['provinces'], $g['countries'], $g['people'], $g['open']));
		}
		fputcsv($out, array());
		fputcsv($out, array($t('csv.group'), $t('csv.name'), $t('institution'), $t('province'), $t('countries.one'), $t('csv.source')));
		foreach ($data['summary']['rows'] as $r) {
			fputcsv($out, array_map(array('EducativeGate\\AccreditationSummary', 'csvCell'), array(
				$t('group.' . $r['group']), $r['name'], $r['affiliation'], $r['province'], $r['country'],
				$t('csv.source.' . ($r['source'] !== '' ? $r['source'] : ($r['suggestion'] !== '' ? 'suggestion' : 'none')), array('province' => $r['suggestion'])),
			)));
		}
		fclose($out);
		exit;
	}

	protected function accreditationData($request) {
		require_once(__DIR__ . '/classes/EducativeGateAccreditationDAO.inc.php');
		$dao = new EducativeGateAccreditationDAO();
		$contextId = (int) $request->getContext()->getId();
		$locale = $request->getContext()->getPrimaryLocale();
		$date = function ($name, $default) use ($request) {
			$value = $request->getUserVar($name);
			return $value === null ? $default : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? (string) $value : '');
		};
		$roles = $dao->editorRoles($contextId, $locale);
		$chosen = $request->getUserVar('roles');
		if (is_array($chosen)) {
			$chosen = array_values(array_intersect(array_keys($roles), array_map('intval', $chosen)));
		} else {
			// At first: the roles called "editor", without copyeditors and the like.
			$chosen = array_keys(array_filter($roles, function ($name) {
				return preg_match('/editor|penyunting/iu', $name) && !preg_match('/copy|layout|production|produksi/iu', $name);
			}));
		}
		$filters = array(
			'from' => $date('from', (date('Y') - 1) . '-01-01'),
			'to' => $date('to', date('Y-m-d')),
			'reviewers' => $request->getUserVar('reviewers') === 'all' ? 'all' : 'active',
			'roles' => $chosen ? $chosen : array(0),
		);
		$articles = 0;
		$people = array_merge(
			$dao->authors($contextId, $filters['from'], $filters['to'], $locale, $articles),
			$dao->editors($chosen, $locale),
			$dao->reviewers($contextId, $filters['from'], $filters['to'], $filters['reviewers'] === 'all', $locale)
		);
		return array(
			'dao' => $dao,
			'summary' => AccreditationSummary::build($people, $dao->confirmed($contextId), $this->countryNames()),
			'filters' => $filters,
			'roles' => $roles,
			'articles' => $articles,
		);
	}

	/** Country names in the language of the page, by ISO code */
	protected function countryNames() {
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

	/**
	 * Latest EducativeGate status of the submissions shown in the dashboard
	 * list (?ids=1,2,3), for js/submissionsList.js. A Journal Manager sees
	 * every submission of the journal; other editors only those they are
	 * assigned to.
	 */
	public function statuses($args, $request) {
		import('lib.pkp.classes.core.JSONMessage');
		$context = $request->getContext();
		$user = $request->getUser();
		$ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->getUserVar('ids')))), 0, 200);
		if (!$context || !$user || !$ids) {
			return new JSONMessage(true, (object) array());
		}
		$roleDao = DAORegistry::getDAO('RoleDAO');
		$all = $roleDao->userHasRole($context->getId(), $user->getId(), ROLE_ID_MANAGER)
			|| $roleDao->userHasRole(CONTEXT_SITE, $user->getId(), ROLE_ID_SITE_ADMIN);
		$dao = self::$plugin->getReportDao();
		if (!$all) {
			$ids = array_values(array_intersect($ids, $dao->getAssignedSubmissionIds($context->getId(), $user->getId())));
		}
		$out = array();
		foreach ($dao->getLatestStatuses($context->getId(), $ids) as $id => $status) {
			$out[$id] = array('status' => $status, 'label' => __('plugins.generic.educativeGate.status.' . $status));
		}
		return new JSONMessage(true, (object) $out);
	}

	/**
	 * Re-check one submission from the recap (called once per submission by
	 * the page). Only for an editor assigned to that submission.
	 */
	public function bulkRun($args, $request) {
		import('lib.pkp.classes.core.JSONMessage');
		if (!$request->isPost() || !$request->checkCSRF()) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.error'));
		}
		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		if (!self::$plugin->canRunCheck($submission, $request->getUser())) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.notYourSubmission'));
		}
		try {
			$report = self::$plugin->runCheck($submission, 'manual');
			return new JSONMessage(true, array(
				'status' => $report['status'],
				'statusLabel' => __('plugins.generic.educativeGate.status.' . $report['status']),
			));
		} catch (Throwable $e) {
			error_log('EducativeGate: re-check of submission ' . $submission->getId() . ' failed: ' . $e->getMessage());
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.error'));
		}
	}

	/**
	 * Rows and statistics of the recap, filtered by the request:
	 * status, editor (user id), from / to (Y-m-d, date of the check).
	 */
	protected function recapData($request, $limit) {
		$plugin = self::$plugin;
		$context = $request->getContext();
		$user = $request->getUser();
		$dao = $plugin->getReportDao();
		$reports = $dao->getLatestForContext($context->getId());
		$filters = array(
			'status' => (string) $request->getUserVar('status'),
			'editor' => (int) $request->getUserVar('editor'),
			'late' => $request->getUserVar('late') ? 1 : 0,
			'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->getUserVar('from')) ? (string) $request->getUserVar('from') : '',
			'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->getUserVar('to')) ? (string) $request->getUserVar('to') : '',
		);
		// Editors assigned to each submission (Journal Manager / Section Editor groups): one query.
		$assigned = $dao->getEditorAssignments($context->getId());
		$editorNames = array();
		$userDao = DAORegistry::getDAO('UserDAO');
		foreach ($assigned as $sid => $userIds) {
			foreach ($userIds as $uid) {
				if (!isset($editorNames[$uid])) {
					$u = $userDao->getById($uid);
					$editorNames[$uid] = $u ? $u->getFullName() : '#' . $uid;
				}
			}
		}
		asort($editorNames);

		$rows = array();
		$months = array();
		$reasons = array();
		$totals = array('pass' => 0, 'revise' => 0, 'fail' => 0);
		$matched = 0;
		$withDeadline = $dao->getWithDeadline($context->getId());
		$late = 0;
		foreach ($reports as $r) {
			$sid = (int) $r['submission_id'];
			$status = $r['status'];
			$day = substr((string) $r['date_created'], 0, 10);
			$editors = isset($assigned[$sid]) ? $assigned[$sid] : array();
			// Period and editor narrow everything; status narrows the list only.
			if (($filters['from'] !== '' && $day < $filters['from']) || ($filters['to'] !== '' && $day > $filters['to'])
				|| ($filters['editor'] && !in_array($filters['editor'], $editors, true))) {
				continue;
			}
			$totals[$status] = (isset($totals[$status]) ? $totals[$status] : 0) + 1;
			$month = substr((string) $r['date_created'], 0, 7);
			$months[$month][$status] = (isset($months[$month][$status]) ? $months[$month][$status] : 0) + 1;
			$rowReasons = array();
			foreach (EducativeGateEngine::reasons($r['details']) as $reason) {
				$reasons[$reason] = (isset($reasons[$reason]) ? $reasons[$reason] : 0) + 1;
				list($key, $st) = explode(':', $reason);
				$rowReasons[] = __('plugins.generic.educativeGate.checkName.' . $key);
			}
			// Waiting for a revision: until when, and is it late?
			$deadline = null;
			if (isset($withDeadline[$sid]) && $status !== CheckResult::PASS && ($submission = Services::get('submission')->get($sid))) {
				$deadline = $plugin->revisionDeadline($submission);
				$late += $deadline && $deadline['late'] ? 1 : 0;
			}
			if (($filters['status'] !== '' && $filters['status'] !== $status) || ($filters['late'] && !($deadline && $deadline['late']))) {
				continue;
			}
			$matched++;
			if (count($rows) >= $limit) {
				continue;
			}
			$submission = Services::get('submission')->get($sid);
			if (!$submission || !$submission->getCurrentPublication()) {
				continue;
			}
			$publication = $submission->getCurrentPublication();
			$rows[] = array(
				'submissionId' => $sid,
				'title' => strip_tags((string) $publication->getLocalizedTitle()),
				'authors' => strip_tags((string) $publication->getShortAuthorString()),
				'status' => $status,
				'deadline' => $deadline,
				'language' => $r['score_language'],
				'authorsScore' => $r['score_authors'],
				'references' => $r['score_references'],
				'date' => $r['date_created'],
				'day' => $day,
				'time' => substr((string) $r['date_created'], 11, 5),
				'editorAction' => $r['editor_action'],
				'editors' => array_values(array_intersect_key($editorNames, array_flip($editors))),
				'editorsText' => implode(', ', array_intersect_key($editorNames, array_flip($editors))),
				'reasons' => array_values(array_unique($rowReasons)),
				// The user may re-check it: assigned to it as an editor.
				'canRun' => $user && in_array((int) $user->getId(), $editors, true),
				'url' => $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'workflow', 'access', array($sid)),
			);
		}
		krsort($months);
		arsort($reasons);
		$reasonRows = array();
		foreach (array_slice($reasons, 0, 8, true) as $reason => $n) {
			list($key, $status) = explode(':', $reason);
			$reasonRows[] = array(
				'label' => __('plugins.generic.educativeGate.checkName.' . $key) . ' — ' . __('plugins.generic.educativeGate.status.' . $status),
				'count' => $n,
			);
		}
		return array(
			'rows' => $rows,
			'months' => $months,
			'totals' => $totals,
			'reasons' => $reasonRows,
			'filters' => $filters,
			'late' => $late,
			'editors' => $editorNames,
			'matched' => $matched,
		);
	}

	public function recheck($args, $request) {
		$submission = $this->requireSubmissionPost($request);
		if (!self::$plugin->canRunCheck($submission, $request->getUser())) {
			$this->notifyError($request, 'plugins.generic.educativeGate.stage.notYourSubmission');
			$this->backToWorkflow($request, $submission->getId());
		}
		self::$plugin->runCheck($submission, 'manual');
		$this->backToWorkflow($request, $submission->getId());
	}

	/**
	 * One step of "Start EducativeGate" (Submission stage panel). Returns JSON.
	 */
	public function run($args, $request) {
		import('lib.pkp.classes.core.JSONMessage');
		if (!$request->isPost() || !$request->checkCSRF()) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.error'));
		}
		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		if (!self::$plugin->editorAssigned($submission)) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.assignFirst'));
		}
		if (!self::$plugin->canRunCheck($submission, $request->getUser())) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.notYourSubmission'));
		}
		$step = (string) $request->getUserVar('step');
		$allowed = array('read', 'language', 'authors', 'references', 'extra', 'save');
		if (!in_array($step, $allowed, true)) {
			return new JSONMessage(false, 'Unknown step');
		}
		try {
			return new JSONMessage(true, self::$plugin->runStep($submission, $step));
		} catch (Throwable $e) {
			error_log('EducativeGate: step ' . $step . ' failed for submission ' . $submission->getId() . ': ' . $e->getMessage());
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.error'));
		}
	}

	/**
	 * Current stage state for the Submission stage panel (read-only JSON):
	 * is an editor assigned, can a decision still be taken.
	 */
	public function state($args, $request) {
		import('lib.pkp.classes.core.JSONMessage');
		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		// The submission object may be cached from before the assignment.
		$submission = Services::get('submission')->get($submission->getId());
		return new JSONMessage(true, self::$plugin->stageState($submission));
	}

	/**
	 * E-mail to the author from the Submission stage panel. Returns JSON.
	 *  action=preview: recipients, subject and body of the latest result
	 *  action=send: send it (subject/body as edited by the editor)
	 */
	public function email($args, $request) {
		import('lib.pkp.classes.core.JSONMessage');
		if (!$request->isPost() || !$request->checkCSRF()) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.error'));
		}
		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		if (!self::$plugin->editorAssigned($submission)) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.assignFirst'));
		}
		$dao = self::$plugin->getReportDao();
		$latest = $dao->getLatest($submission->getId());
		if (!$latest || $latest['status'] === CheckResult::PASS) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.email.notNeeded'));
		}
		$action = (string) $request->getUserVar('action');
		if ($action === 'preview') {
			require_once(dirname(__FILE__) . '/classes/EducativeGateMailer.inc.php');
			$context = $request->getContext();
			$mailer = new EducativeGateMailer();
			$message = $mailer->compose($submission, $context, $latest['details'], self::$plugin->mailSettings($submission, $context->getId()));
			$to = array();
			foreach ($message['recipients'] as $r) {
				$to[] = $r['name'] . ' <' . $r['email'] . '>';
			}
			return new JSONMessage(true, array(
				'from' => $message['from']['name'] . ' <' . $message['from']['email'] . '>',
				'to' => implode(', ', $to),
				'subject' => $message['subject'],
				'body' => $message['body'],
			));
		}
		if ($action === 'send') {
			$sent = self::$plugin->sendResultEmail($submission, $latest['details'], $latest['report_id'], array(
				'subject' => (string) $request->getUserVar('subject'),
				'body' => (string) $request->getUserVar('body'),
			));
			if (!$sent) {
				return new JSONMessage(false, __('plugins.generic.educativeGate.stage.email.failed'));
			}
			$dao->setEditorAction($latest['report_id'], 'emailed', $this->userId($request));
			return new JSONMessage(true, array(
				'sentAt' => substr(Core::getCurrentDate(), 0, 16),
				'deadline' => ($deadline = self::$plugin->revisionDeadline($submission)) ? $deadline['text'] : '',
			));
		}
		return new JSONMessage(false, 'Unknown action');
	}

	/**
	 * "Ask for a revision in a discussion" in the Submission stage panel: the
	 * next "Add discussion" form opens with the EducativeGate reasons. Returns JSON;
	 * the panel then opens OJS's own Add discussion.
	 */
	public function discussion($args, $request) {
		import('lib.pkp.classes.core.JSONMessage');
		if (!$request->isPost() || !$request->checkCSRF()) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.error'));
		}
		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		if (!self::$plugin->editorAssigned($submission)) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.assignFirst'));
		}
		$latest = self::$plugin->getReportDao()->getLatest($submission->getId());
		if (!$latest || $latest['status'] === CheckResult::PASS) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.email.notNeeded'));
		}
		self::$plugin->requestDiscussion($submission, $latest);
		return new JSONMessage(true, array());
	}

	/**
	 * "Move to Submission Files" for a revised file attached in a Submission
	 * stage discussion. Returns JSON. EducativeGate is not run: the editor runs it.
	 */
	public function moveFile($args, $request) {
		import('lib.pkp.classes.core.JSONMessage');
		if (!$request->isPost() || !$request->checkCSRF()) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.error'));
		}
		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		if (!self::$plugin->editorAssigned($submission)) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.assignFirst'));
		}
		try {
			$file = self::$plugin->moveDiscussionFile($submission, (int) $request->getUserVar('submissionFileId'));
		} catch (Throwable $e) {
			error_log('EducativeGate: could not move the discussion file: ' . $e->getMessage());
			$file = null;
		}
		if (!$file) {
			return new JSONMessage(false, __('plugins.generic.educativeGate.stage.files.failed'));
		}
		return new JSONMessage(true, array(
			'name' => (string) $file->getLocalizedData('name'),
			'nextFile' => self::$plugin->fileToCheck($submission),
		));
	}

	public function sendEmail($args, $request) {
		$submission = $this->requireSubmissionPost($request);
		$dao = self::$plugin->getReportDao();
		$latest = $dao->getLatest($submission->getId());
		if ($latest && $latest['status'] !== CheckResult::PASS) {
			if (self::$plugin->sendResultEmail($submission, $latest['details'], $latest['report_id'])) {
				$dao->setEditorAction($latest['report_id'], 'emailed', $this->userId($request));
			}
		}
		$this->backToWorkflow($request, $submission->getId());
	}

	public function ignore($args, $request) {
		$submission = $this->requireSubmissionPost($request);
		$dao = self::$plugin->getReportDao();
		$latest = $dao->getLatest($submission->getId());
		if ($latest) {
			$dao->setEditorAction($latest['report_id'], 'ignored', $this->userId($request));
			self::$plugin->logEvent($submission, 'plugins.generic.educativeGate.log.ignored', array(
				'status' => __('plugins.generic.educativeGate.status.' . $latest['status']),
			));
		}
		$this->backToWorkflow($request, $submission->getId());
	}

	/**
	 * Ignore one failed check (or undo that with undo=1): it keeps its result but
	 * no longer affects the label. Kept when EducativeGate runs again.
	 * Only an editor assigned to the submission may do this.
	 */
	public function ignoreCheck($args, $request) {
		$submission = $this->requireSubmissionPost($request);
		if (!self::$plugin->canRunCheck($submission, $request->getUser())) {
			$this->notifyError($request, 'plugins.generic.educativeGate.stage.notYourSubmission');
			$this->backToWorkflow($request, $submission->getId());
		}
		$key = (string) $request->getUserVar('check');
		$undo = (bool) $request->getUserVar('undo');
		$dao = self::$plugin->getReportDao();
		$latest = $dao->getLatest($submission->getId());
		$keys = $latest ? array_column(isset($latest['details']['checks']) ? $latest['details']['checks'] : array(), 'key') : array();
		if ($latest && in_array($key, $keys, true)) {
			$user = $request->getUser();
			$info = $undo ? null : array('by' => $user ? $user->getFullName() : '', 'date' => Core::getCurrentDate());
			$report = EducativeGatePlugin::setIgnored($latest['details'], $key, $info);
			$dao->updateReport($latest['report_id'], $report);
			self::$plugin->logEvent($submission, $undo ? 'plugins.generic.educativeGate.log.checkUnignored' : 'plugins.generic.educativeGate.log.checkIgnored', array(
				'check' => __('plugins.generic.educativeGate.checkName.' . $key),
				'status' => __('plugins.generic.educativeGate.status.' . $report['status']),
			));
		}
		$this->backToWorkflow($request, $submission->getId());
	}

	/**
	 * Actions change data: POST + CSRF token only.
	 */
	protected function requireSubmissionPost($request) {
		if (!$request->isPost() || !$request->checkCSRF()) {
			$request->getDispatcher()->handle404();
		}
		$submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
		if (!self::$plugin->editorAssigned($submission)) {
			// Same rule as OJS decisions: assign an editor first.
			$this->notifyError($request, 'plugins.generic.educativeGate.stage.assignFirst');
			$this->backToWorkflow($request, $submission->getId());
		}
		return $submission;
	}

	protected function notifyError($request, $messageKey) {
		import('classes.notification.NotificationManager');
		$user = $request->getUser();
		if ($user) {
			(new NotificationManager())->createTrivialNotification($user->getId(), NOTIFICATION_TYPE_ERROR, array(
				'contents' => __($messageKey),
			));
		}
	}

	protected function backToWorkflow($request, $submissionId) {
		$request->redirect(null, 'workflow', 'access', array($submissionId), null, 'educativegate');
	}

	protected function userId($request) {
		$user = $request->getUser();
		return $user ? (int) $user->getId() : null;
	}
}
