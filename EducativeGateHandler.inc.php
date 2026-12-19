<?php

/**
 * @file EducativeGateHandler.inc.php
 *
 * @class EducativeGateHandler
 *
 * @brief /educativegate/... pages and actions:
 *  - index: recap of all screened submissions and monthly statistics
 *  - recheck, sendEmail, ignore: buttons of the "EducativeGate" workflow tab
 *  - run: the "Start EducativeGate" button of the Submission stage panel
 *
 * A check runs only when an assigned editor starts it (no automatic runs).
 */

import('classes.handler.Handler');

use EducativeGate\checks\CheckResult;
use EducativeGate\EducativeGateEngine;

class EducativeGateHandler extends Handler {

	/** @var EducativeGatePlugin Set by EducativeGatePlugin::setPageHandler() */
	public static $plugin;

	public function __construct() {
		parent::__construct();
		// Load the editorial backend UI (styles, scripts, navigation menu).
		$this->_isBackendPage = true;
		$this->addRoleAssignment(
			array(ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER),
			array('index', 'recheck', 'sendEmail', 'ignore', 'ignoreCheck', 'run', 'email', 'discussion', 'moveFile', 'state')
		);
		$this->addRoleAssignment(
			array(ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT),
			array('recheck', 'sendEmail', 'ignore', 'ignoreCheck', 'run', 'email', 'discussion', 'moveFile', 'state')
		);
		// Running a check (recheck, run) also needs the user to be assigned to the
		// submission as an editor: see EducativeGatePlugin::canRunCheck().
	}

	public function authorize($request, &$args, $roleAssignments) {
		import('lib.pkp.classes.security.authorization.ContextAccessPolicy');
		$this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
		$op = $request->getRouter()->getRequestedOp($request);
		if (in_array($op, array('recheck', 'sendEmail', 'ignore', 'ignoreCheck', 'run', 'email', 'discussion', 'moveFile', 'state'), true)) {
			// Editors may only act on submissions they can access.
			import('lib.pkp.classes.security.authorization.SubmissionAccessPolicy');
			$this->addPolicy(new SubmissionAccessPolicy($request, $args, $roleAssignments, 'submissionId'));
		}
		return parent::authorize($request, $args, $roleAssignments);
	}

	/**
	 * Recap page: latest status of every submission + monthly statistics.
	 */
	public function index($args, $request) {
		$this->setupTemplate($request);
		$plugin = self::$plugin;
		$context = $request->getContext();
		$reports = $plugin->getReportDao()->getLatestForContext($context->getId());

		$filter = (string) $request->getUserVar('status');
		$rows = array();
		$months = array();
		$reasons = array();
		$totals = array('pass' => 0, 'revise' => 0, 'fail' => 0);
		foreach ($reports as $r) {
			$status = $r['status'];
			$totals[$status] = (isset($totals[$status]) ? $totals[$status] : 0) + 1;
			$month = substr((string) $r['date_created'], 0, 7);
			$months[$month][$status] = (isset($months[$month][$status]) ? $months[$month][$status] : 0) + 1;
			foreach (EducativeGateEngine::reasons($r['details']) as $reason) {
				$reasons[$reason] = (isset($reasons[$reason]) ? $reasons[$reason] : 0) + 1;
			}
			if ($filter !== '' && $filter !== $status) {
				continue;
			}
			if (count($rows) >= 200) {
				continue;
			}
			$submission = Services::get('submission')->get((int) $r['submission_id']);
			if (!$submission || !$submission->getCurrentPublication()) {
				continue;
			}
			$publication = $submission->getCurrentPublication();
			$rows[] = array(
				'submissionId' => (int) $r['submission_id'],
				'title' => strip_tags((string) $publication->getLocalizedTitle()),
				'authors' => strip_tags((string) $publication->getShortAuthorString()),
				'status' => $status,
				'language' => $r['score_language'],
				'authorsScore' => $r['score_authors'],
				'references' => $r['score_references'],
				'date' => $r['date_created'],
				'editorAction' => $r['editor_action'],
				'url' => $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'workflow', 'access', array((int) $r['submission_id'])),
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

		$templateMgr = TemplateManager::getManager($request);
		$templateMgr->assign(array(
			'pageTitle' => __('plugins.generic.educativeGate.dashboard.title'),
			'educativeGateRows' => $rows,
			'educativeGateMonths' => array_slice($months, 0, 12, true),
			'educativeGateTotals' => $totals,
			'educativeGateReasons' => $reasonRows,
			'educativeGateFilter' => $filter,
			'educativeGateVersion' => $plugin->getVersionLabel(),
			'educativeGateSelfStats' => $plugin->getReportDao()->getSelfCheckStats($context->getId()),
		));
		$templateMgr->display($plugin->getTemplateResource('dashboard.tpl'));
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
			$message = $mailer->compose($submission, $context, $latest['details'], self::$plugin->getSettings($context->getId()));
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
			return new JSONMessage(true, array('sentAt' => substr(Core::getCurrentDate(), 0, 16)));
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
		return new JSONMessage(true, array('name' => (string) $file->getLocalizedData('name')));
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
