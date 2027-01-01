<?php

/**
 * @file EducativeGatePlugin.inc.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @class EducativeGatePlugin
 *
 * @brief EducativeGate screens every new submission to Jurnal Educative before an
 *  editor reads it: English language, at least one foreign co-author and
 *  citations made with a reference manager. It labels the submission
 *  Lolos / Perlu Revisi / Tidak Memenuhi Syarat; the editor decides.
 *
 *  Target: OJS 3.3.0.x, PHP 7.3+.
 */

import('lib.pkp.classes.plugins.GenericPlugin');
import('lib.pkp.classes.core.JSONMessage');
import('lib.pkp.classes.linkAction.LinkAction');

// Autoloader for the plugin's own OJS-independent classes (namespace EducativeGate\).
if (!defined('EDUCATIVEGATE_AUTOLOADER')) {
	define('EDUCATIVEGATE_AUTOLOADER', 1);
	spl_autoload_register(function ($class) {
		if (strpos($class, 'EducativeGate\\') !== 0) {
			return;
		}
		$file = __DIR__ . '/classes/' . str_replace('\\', '/', substr($class, strlen('EducativeGate\\'))) . '.php';
		if (is_file($file)) {
			require_once($file);
		}
	});
}

use EducativeGate\checks\CheckResult;
use EducativeGate\RevisionDeadline;
use EducativeGate\checks\Manuscript;
use EducativeGate\EducativeGateEngine;
use EducativeGate\EducativeGateSettings;

class EducativeGatePlugin extends GenericPlugin {

	/** Event log type for EducativeGate entries in the submission's Activity Log */
	const LOG_EVENT_TYPE = 0x10000E01;

	/** Session keys: discussion asked for from the panel / opened with the EducativeGate reasons. */
	const SESSION_DISCUSSION = 'educativeGateDiscussion';
	const SESSION_DISCUSSION_QUERY = 'educativeGateDiscussionQuery';

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		$success = parent::register($category, $path, $mainContextId);
		if (!$success || !Config::getVar('general', 'installed') || defined('RUNNING_UPGRADE')) {
			return $success;
		}
		if ($this->getEnabled($mainContextId)) {
			HookRegistry::register('Template::Workflow', array($this, 'addWorkflowTab'));
			HookRegistry::register('TemplateManager::fetch', array($this, 'addSubmissionStagePanel'));
			HookRegistry::register('sendreviewsform::initdata', array($this, 'prefillDeclineMessage'));
			HookRegistry::register('sendreviewsform::execute', array($this, 'onDecline'));
			HookRegistry::register('queryform::initdata', array($this, 'prefillDiscussion'));
			HookRegistry::register('queryform::execute', array($this, 'onDiscussionSaved'));
			HookRegistry::register('LoadHandler', array($this, 'setPageHandler'));
			HookRegistry::register('TemplateManager::display', array($this, 'addStyles'));
			// The theme adds the Province field to the contributor form; here it is only read.
			// Registered by the plugin too, so the value is also kept when a new version is made.
			HookRegistry::register('Schema::get::author', array($this, 'addProvinceToSchema'));
		}
		return $success;
	}

	public function getDisplayName() {
		return __('plugins.generic.educativeGate.displayName');
	}

	public function getDescription() {
		$version = $this->getVersionLabel();
		return __('plugins.generic.educativeGate.description') . ($version !== '' ? ' (v' . $version . ')' : '');
	}

	public function getInstallMigration() {
		require_once(__DIR__ . '/classes/EducativeGateSchemaMigration.inc.php');
		return new EducativeGateSchemaMigration();
	}

	/**
	 * The running version: release from version.xml, plus the build
	 * (commit and date) that the deploy writes to build.json.
	 *
	 * @return string e.g. "1.3.0 · build 1a2b3c4 (2026-11-30)"
	 */
	public function getVersionLabel() {
		static $label = null;
		if ($label !== null) {
			return $label;
		}
		$label = '';
		$xml = @file_get_contents(__DIR__ . '/version.xml');
		if ($xml && preg_match('#<release>([0-9.]+)</release>#', $xml, $m)) {
			$parts = explode('.', $m[1]);
			// 1.3.0.0 -> 1.3.0
			$label = implode('.', array_slice($parts, 0, 3));
		}
		$build = @json_decode((string) @file_get_contents(__DIR__ . '/build.json'), true);
		if (is_array($build) && !empty($build['commit'])) {
			$label .= ' · build ' . substr(preg_replace('/[^0-9a-f]/i', '', $build['commit']), 0, 7)
				. (!empty($build['date']) ? ' (' . substr(preg_replace('/[^0-9T:\- ]/', '', $build['date']), 0, 10) . ')' : '');
		}
		return $label;
	}

	/** Province of a contributor (author_settings), entered in the contributor form of the journal's theme. */
	public function addProvinceToSchema($hookName, $args) {
		$schema =& $args[0];
		$schema->properties->province = (object) array('type' => 'string', 'validation' => array('nullable'));
		return false;
	}

	/**
	 * Does the journal's theme have the Province field? Without it authors
	 * cannot fill it in, so the province is not checked.
	 */
	public function themeAsksProvince($contextId) {
		$context = Services::get('context')->get((int) $contextId);
		$theme = $context ? basename((string) $context->getData('themePluginPath')) : '';
		return $theme !== '' && is_file(Core::getBaseDir() . '/plugins/themes/' . $theme . '/classes/ContributorProvince.inc.php');
	}

	/**
	 * Has an editor (Journal Manager or Section Editor) been assigned to the
	 * Submission stage? Manual EducativeGate actions require one, so it is clear
	 * who is responsible for the submission.
	 */
	public function editorAssigned($submission) {
		$dao = DAORegistry::getDAO('StageAssignmentDAO');
		return (bool) $dao->editorAssignedToStage($submission->getId(), WORKFLOW_STAGE_ID_SUBMISSION);
	}

	/**
	 * Was the manuscript sent in a format EducativeGate cannot fully check
	 * (PDF, ODT, RTF, unknown)? Then the revision asks for a Word (.docx) file.
	 *
	 * @param array $details Report details (engine output)
	 */
	public static function needsDocx(array $details) {
		$type = isset($details['fileType']) ? (string) $details['fileType'] : 'none';
		return !in_array($type, array('docx', 'doc', 'odt', 'rtf', 'none'), true);
	}

	/** @see EducativeGateEngine::ignorableKeys() */
	public static function ignorableKeys(array $report, array $keys) {
		return EducativeGateEngine::ignorableKeys($report, $keys);
	}

	/** @see EducativeGateEngine::setIgnored() */
	public static function setIgnored(array $report, $key, $info) {
		return EducativeGateEngine::setIgnored($report, $key, $info);
	}

	/**
	 * May this user run EducativeGate on this submission? Only an editor who is
	 * logged in and is himself assigned to the submission as an editor
	 * (Journal Manager or Section Editor user group), in any stage. It does not
	 * matter who made the assignment: an editor assigned by another editor
	 * can run the check; the editor who only made the assignment cannot.
	 *
	 * @param Submission $submission
	 * @param User|null $user Default: the logged-in user
	 */
	public function canRunCheck($submission, $user = null) {
		if ($user === null) {
			$user = Application::get()->getRequest()->getUser();
		}
		if (!$user || !$submission) {
			return false;
		}
		$stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO');
		$userGroupDao = DAORegistry::getDAO('UserGroupDAO');
		$contextId = (int) $submission->getData('contextId');
		$assignments = $stageAssignmentDao->getBySubmissionAndStageId($submission->getId(), null, null, $user->getId());
		while ($assignment = $assignments->next()) {
			$group = $userGroupDao->getById($assignment->getUserGroupId(), $contextId);
			if ($group && in_array((int) $group->getRoleId(), array(ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR), true)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Who handles the submission and whether a decision can still be taken.
	 *
	 * @return array{editorAssigned:bool, canRun:bool, canDecide:bool}
	 */
	public function stageState($submission) {
		$assigned = $this->editorAssigned($submission);
		return array(
			'editorAssigned' => $assigned,
			'canRun' => $this->canRunCheck($submission),
			'canDecide' => $assigned
				&& (int) $submission->getData('status') === STATUS_QUEUED
				&& (int) $submission->getData('stageId') === WORKFLOW_STAGE_ID_SUBMISSION,
		);
	}

	/**
	 * All settings of a context, with defaults.
	 */
	public function getSettings($contextId) {
		$plugin = $this;
		$settings = EducativeGateSettings::load(function ($name) use ($plugin, $contextId) {
			return $plugin->getSetting((int) $contextId, $name);
		});
		return $settings;
	}

	/** Settings for a message to the author, with the last day for the revision ('' = no limit). */
	public function mailSettings($submission, $contextId) {
		$settings = $this->getSettings($contextId);
		$earlier = $this->getReportDao()->getLatestEmailed($submission->getId());
		$earlierDue = $earlier && !empty($earlier['date_due']) ? (string) $earlier['date_due'] : '';
		$answered = $earlierDue !== '' && $this->newFilesSince($submission, array('date_created' => $earlier['date_emailed']));
		$settings['revisionDue'] = RevisionDeadline::due(substr(Core::getCurrentDate(), 0, 10), (int) $settings['revisionDays'], $earlierDue, (bool) $answered);
		return $settings;
	}

	/**
	 * The last day for a revision the editor is still waiting for, or null:
	 * nothing was asked, the author has sent a file, the latest result is
	 * Passed, or the submission has left the Submission stage.
	 *
	 * @return array{date:string, daysLeft:int, late:bool, text:string}|null
	 */
	public function revisionDeadline($submission) {
		if ((int) $submission->getData('status') !== STATUS_QUEUED || (int) $submission->getData('stageId') !== WORKFLOW_STAGE_ID_SUBMISSION) {
			return null;
		}
		$dao = $this->getReportDao();
		$asked = $dao->getLatestEmailed($submission->getId());
		if (!$asked || empty($asked['date_due'])) {
			return null;
		}
		$latest = $dao->getLatest($submission->getId());
		if (($latest && $latest['status'] === CheckResult::PASS) || $this->newFilesSince($submission, array('date_created' => $asked['date_emailed']))) {
			return null;
		}
		$due = substr((string) $asked['date_due'], 0, 10);
		$left = RevisionDeadline::daysLeft(substr(Core::getCurrentDate(), 0, 10), $due);
		return array(
			'date' => $due,
			'daysLeft' => $left,
			'late' => $left < 0,
			'text' => __('plugins.generic.educativeGate.deadline.' . ($left < 0 ? 'late' : ($left === 0 ? 'today' : 'left')), array(
				'date' => RevisionDeadline::text($due, AppLocale::getLocale()),
				'days' => abs($left),
			)),
		);
	}

	/** Settings for running the checks: the province only when the theme has the field. */
	public function checkSettings($contextId) {
		$settings = $this->getSettings($contextId);
		$settings['checkProvince'] = $settings['checkProvince'] && $this->themeAsksProvince($contextId);
		return $settings;
	}

	/**
	 * Localized findings of a check (details['issues']).
	 *
	 * @return string[]
	 */
	public static function issueTexts(array $check, $locale = null) {
		$out = array();
		$issues = isset($check['details']['issues']) ? (array) $check['details']['issues'] : array();
		foreach ($issues as $issue) {
			if (!isset($issue['key'])) {
				continue;
			}
			$params = array();
			foreach ($issue as $k => $v) {
				if ($k !== 'key' && is_scalar($v)) {
					$params[$k] = (string) $v;
				}
			}
			$params['name'] = isset($params['name']) ? $params['name'] : '';
			if ($issue['key'] === 'sectionMissing') {
				$params['name'] = __('plugins.generic.educativeGate.section.' . $params['name'], array(), $locale);
			} elseif (in_array($issue['key'], array('declarationMissing', 'declarationEmpty', 'declarationUnfinished', 'ethicsNumber'), true)) {
				$params['name'] = __('plugins.generic.educativeGate.declaration.' . $params['name'], array(), $locale);
			}
			$out[] = __('plugins.generic.educativeGate.issue.' . $issue['key'], $params, $locale);
		}
		return $out;
	}

	/**
	 * @return EducativeGateReportDAO
	 */
	public function getReportDao() {
		require_once(__DIR__ . '/classes/EducativeGateReportDAO.inc.php');
		return new EducativeGateReportDAO();
	}

	// ------------------------------------------------------------------
	// Running a check
	// ------------------------------------------------------------------
	//
	// EducativeGate never runs on its own: not on submit, not when a file is
	// uploaded, not when an editor is assigned. A check is started only by an
	// editor who is logged in and assigned to the submission (see canRunCheck()).

	/**
	 * Screen a submission now and store the report.
	 *
	 * @param Submission|int $submission
	 *
	 * @return array|null The report
	 */
	public function runCheck($submission, $trigger = 'manual') {
		if (!is_object($submission)) {
			$submission = Services::get('submission')->get((int) $submission);
		}
		if (!$submission) {
			return null;
		}
		$contextId = (int) $submission->getData('contextId');
		$settings = $this->checkSettings($contextId);

		require_once(__DIR__ . '/classes/EducativeGateDataCollector.inc.php');
		try {
			$collector = new EducativeGateDataCollector();
			$manuscript = $collector->collect($submission, $trigger === 'revision' || $trigger === 'manual');
		} catch (Throwable $e) {
			error_log('EducativeGate: data collection failed for submission ' . $submission->getId() . ': ' . $e->getMessage());
			$manuscript = new Manuscript();
		}
		$engine = new EducativeGateEngine();
		$report = $engine->run($manuscript, $settings);
		$report['trigger'] = $trigger;
		// Who ran it: the editor who started the check.
		$user = in_array($trigger, array('manual', 'stage'), true) ? Application::get()->getRequest()->getUser() : null;
		$report['runBy'] = $user ? $user->getFullName() : '';
		$previous = $this->getReportDao()->getLatest($submission->getId());
		// Checks the editor chose to ignore stay ignored in the new run.
		if ($previous && !empty($previous['details']['ignored'])) {
			foreach ((array) $previous['details']['ignored'] as $key => $info) {
				$report = self::setIgnored($report, $key, (array) $info);
			}
		}
		// Before/after: what changed since the previous editorial report.
		if ($previous) {
			$report['comparison'] = self::comparisonData($previous, $report);
		}
		$reportId = $this->getReportDao()->insert($submission->getId(), $contextId, $report, $trigger);

		$this->logEvent($submission, 'plugins.generic.educativeGate.log.checked', array(
			'status' => __('plugins.generic.educativeGate.status.' . $report['status']),
			'trigger' => __('plugins.generic.educativeGate.trigger.' . $trigger),
		));

		return $report;
	}

	/**
	 * E-mail the authors the reasons and the steps to fix them.
	 */
	public function sendResultEmail($submission, array $report, $reportId = null, $override = null) {
		$contextDao = Application::getContextDAO();
		$context = $contextDao->getById($submission->getData('contextId'));
		if (!$context) {
			return false;
		}
		require_once(__DIR__ . '/classes/EducativeGateMailer.inc.php');
		$mailer = new EducativeGateMailer();
		try {
			$settings = $this->mailSettings($submission, $context->getId());
			$message = $mailer->compose($submission, $context, $report, $settings);
			// Subject and body edited by the editor in the preview.
			if (is_array($override)) {
				foreach (array('subject', 'body') as $field) {
					if (isset($override[$field]) && trim((string) $override[$field]) !== '') {
						$message[$field] = (string) $override[$field];
					}
				}
			}
			$sent = $mailer->send($context, $message);
		} catch (Throwable $e) {
			error_log('EducativeGate: e-mail failed for submission ' . $submission->getId() . ': ' . $e->getMessage());
			$sent = false;
		}
		if ($sent) {
			if ($reportId) {
				// From now on the author sees this result on their dashboard.
				$due = $settings['revisionDue'];
				$this->getReportDao()->markEmailed($reportId, $due !== '' && $report['status'] !== CheckResult::FAIL && RevisionDeadline::isIn($message['body'], $due) ? $due : '');
			}
			$this->logEvent($submission, 'plugins.generic.educativeGate.log.emailSent', array(
				'status' => __('plugins.generic.educativeGate.status.' . $report['status']),
			));
		}
		return $sent;
	}

	/**
	 * When the editor opens "Decline Submission" in the Submission stage and the
	 * latest EducativeGate result is Not Eligible, put the EducativeGate e-mail (reasons and
	 * what to fix) in the decline message. The editor can still edit it.
	 */
	public function prefillDeclineMessage($hookName, $args) {
		$form = $args[0];
		try {
			$report = $this->declineReport($form);
			if (!$report) {
				return false;
			}
			$submission = $form->getSubmission();
			$context = Application::getContextDAO()->getById($submission->getData('contextId'));
			require_once(__DIR__ . '/classes/EducativeGateMailer.inc.php');
			$mailer = new EducativeGateMailer();
			$message = $mailer->compose($submission, $context, $report['details'], $this->getSettings($context->getId()));
			$form->setData('personalMessage', $mailer->toHtml($message['body']));
		} catch (Throwable $e) {
			error_log('EducativeGate: could not prefill the decline message: ' . $e->getMessage());
		}
		return false;
	}

	/**
	 * The editor declined with the EducativeGate message: the author now sees the
	 * result on their dashboard, and the Activity Log says so.
	 */
	public function onDecline($hookName, $args) {
		$form = $args[0];
		try {
			$report = $this->declineReport($form);
			if (!$report || $form->getData('skipEmail')) {
				return false;
			}
			$dao = $this->getReportDao();
			$dao->markEmailed($report['report_id']);
			$user = Application::get()->getRequest()->getUser();
			$dao->setEditorAction($report['report_id'], 'declined', $user ? (int) $user->getId() : null);
			$this->logEvent($form->getSubmission(), 'plugins.generic.educativeGate.log.declined', array(
				'status' => __('plugins.generic.educativeGate.status.' . $report['status']),
			));
		} catch (Throwable $e) {
			error_log('EducativeGate: could not record the decline: ' . $e->getMessage());
		}
		return false;
	}

	/**
	 * The editor pressed "Ask for a revision in a discussion" in the EducativeGate
	 * panel: the next new discussion they open in this submission's Submission
	 * stage (within a few minutes) starts with the EducativeGate reasons.
	 */
	public function requestDiscussion($submission, array $report) {
		$session = Application::get()->getRequest()->getSession();
		$session->setSessionVar(self::SESSION_DISCUSSION, array(
			'submissionId' => (int) $submission->getId(),
			'reportId' => (int) $report['report_id'],
			'time' => time(),
		));
	}

	/**
	 * Fill OJS's "Add discussion" form with the EducativeGate reasons and tick the
	 * authors as participants, when the editor asked for it from the panel.
	 * The editor can still edit everything before sending.
	 */
	public function prefillDiscussion($hookName, $args) {
		$form = $args[0];
		try {
			$request = Application::get()->getRequest();
			$session = $request->getSession();
			$pending = $session ? $session->getSessionVar(self::SESSION_DISCUSSION) : null;
			$query = method_exists($form, 'getQuery') ? $form->getQuery() : null;
			if (!is_array($pending) || !$query || empty($form->_isNew)
				|| (int) $query->getAssocType() !== ASSOC_TYPE_SUBMISSION
				|| (int) $query->getStageId() !== WORKFLOW_STAGE_ID_SUBMISSION
				|| (int) $query->getAssocId() !== (int) $pending['submissionId']) {
				return false;
			}
			// Used once, and only shortly after the button was pressed.
			$session->unsetSessionVar(self::SESSION_DISCUSSION);
			if (time() - (int) $pending['time'] > 600) {
				return false;
			}
			$report = $this->getReportDao()->getLatest((int) $pending['submissionId']);
			if (!$report || (int) $report['report_id'] !== (int) $pending['reportId'] || $report['status'] === CheckResult::PASS) {
				return false;
			}
			$submission = Services::get('submission')->get((int) $pending['submissionId']);
			$context = Application::getContextDAO()->getById($submission->getData('contextId'));
			require_once(__DIR__ . '/classes/EducativeGateMailer.inc.php');
			$mailer = new EducativeGateMailer();
			$message = $mailer->composeDiscussion($submission, $context, $report['details'], $settings = $this->mailSettings($submission, $context->getId()));
			$form->setData('subject', $message['subject']);
			$form->setData('comment', $mailer->toHtml($message['body']));

			// The form ticks the query's participants: add the authors of this stage.
			$queryDao = DAORegistry::getDAO('QueryDAO');
			$stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO');
			$current = $queryDao->getParticipantIds($query->getId());
			$authors = $stageAssignmentDao->getBySubmissionAndRoleId($submission->getId(), ROLE_ID_AUTHOR, WORKFLOW_STAGE_ID_SUBMISSION);
			while ($assignment = $authors->next()) {
				$userId = (int) $assignment->getUserId();
				if (!in_array($userId, array_map('intval', $current), true)) {
					$queryDao->insertParticipant($query->getId(), $userId);
					$current[] = $userId;
				}
			}
			$form->setData('userIds', $current);
			$session->setSessionVar(self::SESSION_DISCUSSION_QUERY, array(
				'queryId' => (int) $query->getId(),
				'reportId' => (int) $report['report_id'],
				'due' => $settings['revisionDue'],
			));
		} catch (Throwable $e) {
			error_log('EducativeGate: could not prefill the discussion: ' . $e->getMessage());
		}
		return false;
	}

	/**
	 * The EducativeGate discussion was sent: the author can now see the result on
	 * their dashboard, and the report and Activity Log say so.
	 */
	public function onDiscussionSaved($hookName, $args) {
		$form = $args[0];
		try {
			$session = Application::get()->getRequest()->getSession();
			$pending = $session ? $session->getSessionVar(self::SESSION_DISCUSSION_QUERY) : null;
			$query = method_exists($form, 'getQuery') ? $form->getQuery() : null;
			if (!is_array($pending) || !$query || (int) $query->getId() !== (int) $pending['queryId']) {
				return false;
			}
			$session->unsetSessionVar(self::SESSION_DISCUSSION_QUERY);
			$submission = Services::get('submission')->get((int) $query->getAssocId());
			$report = $submission ? $this->getReportDao()->getLatest($submission->getId()) : null;
			if (!$report || (int) $report['report_id'] !== (int) $pending['reportId']) {
				return false;
			}
			$dao = $this->getReportDao();
			$due = isset($pending['due']) ? (string) $pending['due'] : '';
			$dao->markEmailed($report['report_id'], $due !== '' && RevisionDeadline::isIn((string) $form->getData('comment'), $due) ? $due : '');
			$user = Application::get()->getRequest()->getUser();
			$dao->setEditorAction($report['report_id'], 'discussion', $user ? (int) $user->getId() : null);
			$this->logEvent($submission, 'plugins.generic.educativeGate.log.discussion', array(
				'status' => __('plugins.generic.educativeGate.status.' . $report['status']),
			));
		} catch (Throwable $e) {
			error_log('EducativeGate: could not record the discussion: ' . $e->getMessage());
		}
		return false;
	}

	/**
	 * Manuscript files uploaded after the last EducativeGate report: in
	 * Submission Files, as a revision, or attached to a Submission stage
	 * discussion. EducativeGate does not run by itself, so the editor is told
	 * that there is something new to check.
	 *
	 * @param array|null $report Latest report (with date_created)
	 * @return array[] name, date, where (submission|revision|discussion)
	 */
	public function newFilesSince($submission, $report) {
		if (!$report || empty($report['date_created'])) {
			return array();
		}
		require_once(__DIR__ . '/classes/EducativeGateDataCollector.inc.php');
		$since = (string) $report['date_created'];
		$rows = array();
		$stages = array(SUBMISSION_FILE_SUBMISSION => 'submission', SUBMISSION_FILE_REVIEW_REVISION => 'revision');
		foreach ($stages as $stage => $where) {
			foreach (Services::get('submissionFile')->getMany(array('submissionIds' => array($submission->getId()), 'fileStages' => array($stage))) as $file) {
				$name = (string) $file->getLocalizedData('name');
				$date = (string) ($file->getData('updatedAt') ?: $file->getData('createdAt'));
				if ($date > $since && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), EducativeGateDataCollector::MANUSCRIPT_EXTENSIONS, true)) {
					$rows[] = array('name' => $name, 'date' => substr($date, 0, 16), 'where' => $where);
				}
			}
		}
		foreach ($this->discussionFiles($submission) as $file) {
			if ($file['date'] > substr($since, 0, 16) && !$file['moved']) {
				$rows[] = array('name' => $file['name'], 'date' => $file['date'], 'where' => 'discussion');
			}
		}
		usort($rows, function ($a, $b) {
			return strcmp($b['date'], $a['date']);
		});
		return $rows;
	}

	/**
	 * Name of the file the next check reads (not a file that is only in a discussion).
	 */
	public function fileToCheck($submission) {
		require_once(__DIR__ . '/classes/EducativeGateDataCollector.inc.php');
		$collector = new EducativeGateDataCollector();
		$file = $collector->findManuscriptFile($submission, true);
		return $file ? (string) $file->getLocalizedData('name') : '';
	}

	/**
	 * Manuscript files attached to the Submission stage discussions
	 * (Pre-Review Discussions), newest first, with whether each is already
	 * in Submission Files.
	 *
	 * @return array[] id, name, by, date, discussion, moved
	 */
	public function discussionFiles($submission) {
		require_once(__DIR__ . '/classes/EducativeGateDataCollector.inc.php');
		$service = Services::get('submissionFile');
		$moved = array();
		foreach ($service->getMany(array('submissionIds' => array($submission->getId()), 'fileStages' => array(SUBMISSION_FILE_SUBMISSION))) as $file) {
			if ($file->getData('sourceSubmissionFileId')) {
				$moved[(int) $file->getData('sourceSubmissionFileId')] = true;
			}
		}
		$rows = array();
		$userDao = DAORegistry::getDAO('UserDAO');
		foreach ($service->getMany(array('submissionIds' => array($submission->getId()), 'fileStages' => array(SUBMISSION_FILE_QUERY))) as $file) {
			$query = $this->fileQuery($file);
			if (!$query || (int) $query->getStageId() !== WORKFLOW_STAGE_ID_SUBMISSION) {
				continue;
			}
			$name = (string) $file->getLocalizedData('name');
			if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), EducativeGateDataCollector::MANUSCRIPT_EXTENSIONS, true)) {
				continue;
			}
			$uploader = $file->getData('uploaderUserId') ? $userDao->getById((int) $file->getData('uploaderUserId')) : null;
			$head = $query->getHeadNote();
			$rows[] = array(
				'id' => (int) $file->getId(),
				'name' => $name,
				'by' => $uploader ? $uploader->getFullName() : '',
				'date' => substr((string) $file->getData('createdAt'), 0, 16),
				'discussion' => $head ? (string) $head->getTitle() : '',
				'moved' => isset($moved[(int) $file->getId()]),
			);
		}
		usort($rows, function ($a, $b) {
			return $b['id'] - $a['id'];
		});
		return $rows;
	}

	/**
	 * The discussion (query) a discussion file is attached to.
	 */
	protected function fileQuery($file) {
		if ((int) $file->getData('assocType') !== ASSOC_TYPE_NOTE) {
			return null;
		}
		$note = DAORegistry::getDAO('NoteDAO')->getById((int) $file->getData('assocId'));
		if (!$note || (int) $note->getAssocType() !== ASSOC_TYPE_QUERY) {
			return null;
		}
		$query = DAORegistry::getDAO('QueryDAO')->getById((int) $note->getAssocId());
		return $query && (int) $query->getAssocType() === ASSOC_TYPE_SUBMISSION
			&& (int) $query->getAssocId() === (int) $file->getData('submissionId') ? $query : null;
	}

	/**
	 * Put a copy of a discussion file in Submission Files as Article Text
	 * (the discussion keeps its attachment). EducativeGate does not run here: the
	 * editor runs it again from the panel.
	 *
	 * @return SubmissionFile|null The new file, or null when it cannot be moved
	 */
	public function moveDiscussionFile($submission, $submissionFileId) {
		$service = Services::get('submissionFile');
		$file = $service->get((int) $submissionFileId);
		if (!$file || (int) $file->getData('submissionId') !== (int) $submission->getId()
			|| (int) $file->getData('fileStage') !== SUBMISSION_FILE_QUERY) {
			return null;
		}
		$query = $this->fileQuery($file);
		if (!$query || (int) $query->getStageId() !== WORKFLOW_STAGE_ID_SUBMISSION) {
			return null;
		}
		// Already moved: no second copy.
		foreach ($service->getMany(array('submissionIds' => array($submission->getId()), 'fileStages' => array(SUBMISSION_FILE_SUBMISSION))) as $existing) {
			if ((int) $existing->getData('sourceSubmissionFileId') === (int) $file->getId()) {
				return null;
			}
		}
		$copy = clone $file;
		$copy->setData('fileStage', SUBMISSION_FILE_SUBMISSION);
		$copy->setData('sourceSubmissionFileId', (int) $file->getId());
		$copy->setData('assocType', null);
		$copy->setData('assocId', null);
		// Discussion files may have no type: file it as the manuscript (Article Text).
		$genreDao = DAORegistry::getDAO('GenreDAO');
		$genre = $genreDao->getByKey('SUBMISSION', (int) $submission->getData('contextId'));
		if ($genre && (!$copy->getData('genreId') || !$genreDao->getById((int) $copy->getData('genreId'), (int) $submission->getData('contextId')))) {
			$copy->setData('genreId', (int) $genre->getId());
		}
		$new = $service->add($copy, Application::get()->getRequest());
		$this->logEvent($submission, 'plugins.generic.educativeGate.log.fileMoved', array('name' => (string) $new->getLocalizedData('name')));
		return $new;
	}

	/**
	 * The latest report when this form is an initial decline of a Not Eligible
	 * submission and the journal uses EducativeGate messages for declines.
	 */
	protected function declineReport($form) {
		if (!method_exists($form, 'getDecision') || (int) $form->getDecision() !== SUBMISSION_EDITOR_DECISION_INITIAL_DECLINE) {
			return null;
		}
		$submission = $form->getSubmission();
		if (!$submission || !$this->getSettings($submission->getData('contextId'))['declineWithEducativeGate']) {
			return null;
		}
		$report = $this->getReportDao()->getLatest($submission->getId());
		return $report && $report['status'] === CheckResult::FAIL ? $report : null;
	}

	/**
	 * Write to the submission's Activity Log.
	 */
	public function logEvent($submission, $messageKey, array $params) {
		try {
			import('lib.pkp.classes.log.SubmissionLog');
			SubmissionLog::logEvent(Application::get()->getRequest(), $submission, self::LOG_EVENT_TYPE, $messageKey, $params);
		} catch (Throwable $e) {
			error_log('EducativeGate: could not write the activity log: ' . $e->getMessage());
		}
	}

	// ------------------------------------------------------------------
	// Editor interface
	// ------------------------------------------------------------------

	/**
	 * Roles that see EducativeGate reports and can act on them.
	 */
	public static function editorRoles() {
		return array(ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT);
	}

	/**
	 * Add the "EducativeGate" tab to the submission workflow page.
	 */
	public function addWorkflowTab($hookName, $args) {
		$smarty = $args[1];
		$output =& $args[2];
		$request = Application::get()->getRequest();
		$context = $request->getContext();
		$user = $request->getUser();
		$submission = $smarty->getTemplateVars('submission');
		if (!$context || !$user || !$submission
			|| !($user->hasRole(self::editorRoles(), $context->getId()) || $user->hasRole(ROLE_ID_SITE_ADMIN, CONTEXT_SITE))) {
			return false;
		}
		try {
			$dao = $this->getReportDao();
			$report = $dao->getLatest($submission->getId());
			$smarty->assign(array(
				'educativeGateReport' => $report,
				'educativeGateNewFiles' => $this->newFilesSince($submission, $report),
				'educativeGateHistory' => $report ? $dao->getHistory($submission->getId()) : array(),
				'educativeGateChecks' => $report ? $this->presentChecks(isset($report['details']['checks']) ? $report['details']['checks'] : array()) : array(),
				'educativeGateSubmissionId' => $submission->getId(),
				'educativeGateVersion' => $this->getVersionLabel(),
				'educativeGateEditorAssigned' => $this->editorAssigned($submission),
				'educativeGateCanRun' => $this->canRunCheck($submission),
				'educativeGateComparison' => $report && ($egCmp = $this->comparisonFor($report)) ? array(
					'summary' => $this->comparisonSummary($egCmp),
					'rows' => $this->presentComparison($egCmp),
					'previousFile' => $egCmp['previousFile'],
				) : null,
				'educativeGateSelfChecks' => $this->selfCheckInfo($submission->getId()),
			));
			$output .= $smarty->fetch($this->getTemplateResource('workflowTab.tpl'));
		} catch (Throwable $e) {
			error_log('EducativeGate: could not show the workflow tab: ' . $e->getMessage());
		}
		return false;
	}

	/**
	 * Put the EducativeGate panel (Start button + progress bar) in the Submission
	 * stage of the workflow, below Submission Files. OJS 3.3 has no hook inside that
	 * template, so the panel is inserted into its rendered HTML.
	 */
	public function addSubmissionStagePanel($hookName, $args) {
		static $rendering = false;
		$templateMgr = $args[0];
		$template = $args[1];
		if ($rendering) {
			return false;
		}
		if ($template === 'controllers/tab/authorDashboard/submission.tpl') {
			return $this->addAuthorPanel($templateMgr, $args, $rendering);
		}
		if ($template !== 'controllers/tab/workflow/submission.tpl') {
			return false;
		}
		$request = Application::get()->getRequest();
		$context = $request->getContext();
		$user = $request->getUser();
		$submission = $templateMgr->getTemplateVars('submission');
		if (!$context || !$user || !$submission
			|| !($user->hasRole(self::editorRoles(), $context->getId()) || $user->hasRole(ROLE_ID_SITE_ADMIN, CONTEXT_SITE))) {
			return false;
		}

		$rendering = true;
		try {
			$html = $templateMgr->fetch($template, $args[2], $args[3]);
			$report = $this->getReportDao()->getLatest($submission->getId());
			$steps = array(array('key' => 'read', 'label' => __('plugins.generic.educativeGate.stage.step.read')));
			foreach (EducativeGateEngine::CORE_CHECKS as $key) {
				$steps[] = array('key' => $key, 'label' => __('plugins.generic.educativeGate.checkName.' . $key));
			}
			$steps[] = array('key' => 'extra', 'label' => __('plugins.generic.educativeGate.stage.step.extra'));
			$steps[] = array('key' => 'save', 'label' => __('plugins.generic.educativeGate.stage.step.save'));
			$last = $report ? $this->stepsFromReport($report) : array();
			foreach ($steps as $i => $step) {
				$steps[$i] = $step = array_merge(array('status' => '', 'statusLabel' => '', 'summary' => '', 'items' => array(), 'color' => '', 'badge' => 'pkpBadge', 'icon' => ''), $step);
				if (isset($last[$step['key']])) {
					$steps[$i] = array_merge($step, $last[$step['key']], self::stepLook($last[$step['key']]['status']));
				}
			}
			$finalLook = $report ? self::stepLook($report['status']) : null;
			$templateMgr->assign(array(
				'educativeGateStageReport' => $report,
				'educativeGateStageNeedsDocx' => $report && self::needsDocx($report['details']),
				'educativeGateStageSteps' => $steps,
				'educativeGateStageFinal' => $report ? array(
					'color' => $finalLook['color'],
					'badge' => $finalLook['badge'],
					'status' => $report['status'],
					'statusLabel' => __('plugins.generic.educativeGate.status.' . $report['status']),
					'summary' => __('plugins.generic.educativeGate.stage.done.' . $report['status']),
					'comparison' => ($egCmp = $this->comparisonFor($report)) ? $this->comparisonSummary($egCmp) : '',
				) : null,
				'educativeGateStageSubmissionId' => $submission->getId(),
				'educativeGateVersion' => $this->getVersionLabel(),
				// Decisions (decline / send to review) are offered while the submission is
				// still in the Submission stage and undecided, and an editor is assigned.
				'educativeGateStageCanDecide' => $this->stageState($submission)['canDecide'],
				'educativeGateStageDeclineOn' => (bool) $this->getSettings($context->getId())['declineWithEducativeGate'],
				'educativeGateStageState' => json_encode(array_merge($this->stageState($submission), array(
					'status' => $report ? $report['status'] : '',
					'declineOn' => (bool) $this->getSettings($context->getId())['declineWithEducativeGate'],
					'stateUrl' => $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'state'),
				)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES),
				'educativeGateStageEmailed' => $report && !empty($report['date_emailed']) ? substr((string) $report['date_emailed'], 0, 16) : '',
				'educativeGateStageDeadline' => $this->revisionDeadline($submission),
				'educativeGateStageLast' => $report ? __('plugins.generic.educativeGate.stage.last', array(
					'date' => $report['date_created'],
					'status' => __('plugins.generic.educativeGate.status.' . $report['status']),
					'by' => !empty($report['details']['runBy']) ? $report['details']['runBy'] : __('plugins.generic.educativeGate.stage.bySystem'),
				)) : '',
				'educativeGateStageEditorAssigned' => $this->editorAssigned($submission),
				'educativeGateStageCanRun' => $this->canRunCheck($submission),
				'educativeGateStageRunUrl' => json_encode($request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'run'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
				'educativeGateStageEmailUrl' => json_encode($request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'email'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
				// Only the files still waiting: once moved they are listed in Submission Files.
				'educativeGateStageFiles' => array_values(array_filter($this->discussionFiles($submission), function ($f) {
					return !$f['moved'];
				})),
				'educativeGateStageNextFile' => $this->fileToCheck($submission),
				'educativeGateStageMoveUrl' => json_encode($request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'moveFile'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
				'educativeGateStageDiscussUrl' => json_encode($request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'discussion'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
				'educativeGateStageText' => json_encode(array(
					'running' => __('plugins.generic.educativeGate.stage.running'),
					'waiting' => __('plugins.generic.educativeGate.stage.waiting'),
					'error' => __('plugins.generic.educativeGate.stage.error'),
					'openReport' => __('plugins.generic.educativeGate.stage.openReport'),
					'restart' => __('plugins.generic.educativeGate.stage.restart'),
					'emailLoading' => __('plugins.generic.educativeGate.stage.email.loading'),
					'emailSent' => __('plugins.generic.educativeGate.stage.email.sentNow'),
					'emailFailed' => __('plugins.generic.educativeGate.stage.email.failed'),
					'declineMissing' => __('plugins.generic.educativeGate.stage.decline.missing'),
					'discussMissing' => __('plugins.generic.educativeGate.stage.discuss.missing'),
					'moving' => __('plugins.generic.educativeGate.stage.files.moving'),
					'moved' => __('plugins.generic.educativeGate.stage.files.movedNow'),
					'movedState' => __('plugins.generic.educativeGate.stage.files.moved'),
				), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
			));
			$panel = $templateMgr->fetch($this->getTemplateResource('submissionStage.tpl'));
			$result =& $args[4];
			$result = \EducativeGate\PanelPosition::insert($html, $panel);
		} catch (Throwable $e) {
			error_log('EducativeGate: could not add the submission stage panel: ' . $e->getMessage());
			$rendering = false;
			return false;
		}
		$rendering = false;
		return true;
	}

	/**
	 * Read-only EducativeGate result on the author's dashboard (Submission stage),
	 * shown only once the editor has e-mailed that result to the author.
	 */
	protected function addAuthorPanel($templateMgr, array $args, &$rendering) {
		$submission = $templateMgr->getTemplateVars('submission');
		if (!$submission) {
			return false;
		}
		$rendering = true;
		try {
			$report = $this->getReportDao()->getLatestEmailed($submission->getId());
			$html = $templateMgr->fetch($args[1], $args[2], $args[3]);
			if (!$report) {
				$rendering = false;
				$result =& $args[4];
				$result = $html;
				return true;
			}
			$rows = $this->authorRows($report['details']);
			$final = self::stepLook($report['status']);
			$templateMgr->assign(array(
				'educativeGateAuthorRows' => $rows,
				'educativeGateAuthorStatus' => $report['status'],
				'educativeGateAuthorStatusLabel' => __('plugins.generic.educativeGate.status.' . $report['status']),
				'educativeGateAuthorColor' => $final['color'],
				'educativeGateAuthorBadge' => $final['badge'],
				'educativeGateAuthorDeadline' => $this->revisionDeadline($submission),
				'educativeGateAuthorDate' => substr((string) $report['date_emailed'], 0, 16),
			));
			$panel = $templateMgr->fetch($this->getTemplateResource('authorPanel.tpl'));
			$result =& $args[4];
			$result = $panel . $html;
		} catch (Throwable $e) {
			error_log('EducativeGate: could not add the author panel: ' . $e->getMessage());
			$rendering = false;
			return false;
		}
		$rendering = false;
		return true;
	}

	/**
	 * One step of the "Start EducativeGate" run in the Submission stage.
	 *
	 * @return array Data for the progress list
	 */
	public function runStep($submission, $step) {
		$contextId = (int) $submission->getData('contextId');
		$settings = $this->checkSettings($contextId);
		if ($step === 'save') {
			$report = $this->runCheck($submission, 'stage');
			return array(
				'status' => $report['status'],
				'statusLabel' => __('plugins.generic.educativeGate.status.' . $report['status']),
				'summary' => __('plugins.generic.educativeGate.stage.done.' . $report['status']),
				'comparison' => !empty($report['comparison']) ? $this->comparisonSummary($report['comparison']) : '',
				'needsDocx' => self::needsDocx($report),
				'ignorable' => self::ignorableKeys($report, array_column($report['checks'], 'key')),
			);
		}

		require_once(__DIR__ . '/classes/EducativeGateDataCollector.inc.php');
		$collector = new EducativeGateDataCollector();
		$manuscript = $collector->collect($submission, true);
		$engine = new EducativeGateEngine();

		if ($step === 'read') {
			$ok = $manuscript->fileType !== 'none';
			$readStatus = $ok ? ($manuscript->hasFileText() ? CheckResult::PASS : CheckResult::MANUAL) : CheckResult::FAIL;
			return array(
				'status' => $readStatus,
				'statusLabel' => __('plugins.generic.educativeGate.status.' . $readStatus),
				'summary' => $ok
					? __('plugins.generic.educativeGate.stage.read.summary', array(
						'file' => (string) $manuscript->fileName,
						'type' => strtoupper($manuscript->fileType),
						'words' => number_format(Manuscript::wordCount($manuscript->getBodyText())),
						'authors' => count($manuscript->authors),
					))
					: __('plugins.generic.educativeGate.check.references.noFile'),
			);
		}
		if (in_array($step, EducativeGateEngine::CORE_CHECKS, true)) {
			$check = $engine->check($step, $manuscript, $settings)->toArray();
			$latest = $this->getReportDao()->getLatest($submission->getId());
			if ($latest && !empty($latest['details']['ignored'][$step])) {
				$check = self::setIgnored(array('checks' => array($check)), $step, (array) $latest['details']['ignored'][$step])['checks'][0];
			}
			$rows = $this->presentChecks(array($check));
			return array('status' => $rows[0]['status'], 'statusLabel' => $rows[0]['statusLabel'], 'summary' => self::summaryWithIssues($rows[0]));
		}
		if ($step === 'extra') {
			$checks = array();
			foreach (EducativeGateEngine::enabledChecks($settings) as $key) {
				if (!in_array($key, EducativeGateEngine::CORE_CHECKS, true)) {
					$checks[] = $engine->check($key, $manuscript, $settings)->toArray();
				}
			}
			return $this->summarizeExtra($checks);
		}
		throw new InvalidArgumentException('Unknown step');
	}

	/** Summary of a main check with its findings, so the panel says why, not only how many. */
	public static function summaryWithIssues(array $row) {
		return trim($row['summary'] . ($row['issues'] ? ' — ' . implode(' ', $row['issues']) : ''));
	}

	/**
	 * One line for the "Additional checks" step from the optional check results.
	 */
	public function summarizeExtra(array $checks) {
		$lines = array();
		$worst = CheckResult::PASS;
		$items = array();
		foreach ($this->presentChecks($checks) as $row) {
			$lines[] = $row['name'] . ': ' . ($row['issues'] ? implode(' ', $row['issues']) : $row['summary']);
			// One item per check: its name and status, then one line per point.
			$items[] = array_merge(array(
				'key' => $row['key'],
				'name' => $row['name'],
				'status' => $row['status'],
				'statusLabel' => $row['statusLabel'],
				'text' => $row['issues'] ? '' : $row['summary'],
				'issues' => $row['issues'],
				'ignorable' => $row['ignorable'],
				'ignoredNote' => $row['ignoredNote'],
			), self::stepLook($row['status']));
			if ($row['affectsDecision'] && $row['status'] === CheckResult::REVISE) {
				$worst = CheckResult::REVISE;
			} elseif ($worst === CheckResult::PASS && $row['status'] === CheckResult::INFO) {
				$worst = CheckResult::INFO;
			}
		}
		$status = $lines ? $worst : CheckResult::SKIPPED;
		return array(
			'status' => $status,
			'statusLabel' => __('plugins.generic.educativeGate.status.' . $status),
			'summary' => $lines ? implode(' · ', $lines) : __('plugins.generic.educativeGate.stage.extra.none'),
			// One item per check, shown as a list (see submissionStage.tpl).
			'items' => $items,
		);
	}

	/**
	 * The result of every step, rebuilt from a stored report, so the panel
	 * shows the last run after the page is reloaded.
	 *
	 * @return array step key => {status, statusLabel?, summary}
	 */
	public function stepsFromReport(array $report) {
		$details = $report['details'];
		$checks = isset($details['checks']) ? $details['checks'] : array();
		$byKey = array();
		foreach ($checks as $c) {
			$byKey[$c['key']] = $c;
		}
		$out = array();

		$fileType = isset($details['fileType']) ? $details['fileType'] : 'none';
		if ($fileType === 'none') {
			$out['read'] = array('status' => CheckResult::FAIL, 'statusLabel' => __('plugins.generic.educativeGate.status.fail'), 'summary' => __('plugins.generic.educativeGate.check.references.noFile'));
		} else {
			$authors = isset($byKey['authors']['details']['authors']) ? count($byKey['authors']['details']['authors']) : 0;
			// Found but its text could not be read (e.g. .odt, a protected .doc): check manually.
			$readStatus = isset($byKey['language']['details']['bodyChecked']) && !$byKey['language']['details']['bodyChecked']
				? CheckResult::MANUAL : CheckResult::PASS;
			$out['read'] = array(
				'status' => $readStatus,
				'statusLabel' => __('plugins.generic.educativeGate.status.' . $readStatus),
				'summary' => __('plugins.generic.educativeGate.stage.read.summaryShort', array(
					'file' => isset($details['file']) ? (string) $details['file'] : '',
					'type' => strtoupper($fileType),
					'authors' => $authors,
				)),
			);
		}

		foreach (EducativeGateEngine::CORE_CHECKS as $key) {
			if (isset($byKey[$key])) {
				$rows = $this->presentChecks(array($byKey[$key]));
				$out[$key] = array(
					'status' => $rows[0]['status'],
					'statusLabel' => $rows[0]['statusLabel'],
					'summary' => self::summaryWithIssues($rows[0]),
					'ignorable' => $rows[0]['ignorable'],
					'ignoredNote' => $rows[0]['ignoredNote'],
				);
			}
		}

		$extra = array();
		foreach ($checks as $c) {
			if (!in_array($c['key'], EducativeGateEngine::CORE_CHECKS, true)) {
				$extra[] = $c;
			}
		}
		$out['extra'] = $this->summarizeExtra($extra);

		$out['save'] = array(
			'status' => $report['status'],
			'statusLabel' => __('plugins.generic.educativeGate.status.' . $report['status']),
			'summary' => __('plugins.generic.educativeGate.stage.done.' . $report['status']),
		);
		return $out;
	}

	/**
	 * Icon and colour of a step status, shared by the template and its script.
	 */
	public static function stepLook($status) {
		// OJS 3.3 palette: success green, review-stage orange, warnable pink-red, grey text.
		$colors = array('pass' => '#00B24E', 'revise' => '#e08914', 'manual' => '#e08914', 'fail' => '#D00A6C', 'info' => '#757575', 'skipped' => '#757575', 'ignored' => '#757575');
		$badges = array(
			'pass' => 'pkpBadge pkpBadge--isSuccess',
			'revise' => 'pkpBadge educativegate-badge--revise',
			'manual' => 'pkpBadge educativegate-badge--revise',
			'fail' => 'pkpBadge pkpBadge--isWarnable',
		);
		$icons = array('pass' => '✓', 'revise' => '!', 'manual' => '!', 'fail' => '✕', 'info' => 'i', 'skipped' => '–', 'ignored' => '–');
		return array(
			'color' => isset($colors[$status]) ? $colors[$status] : '#757575',
			'badge' => isset($badges[$status]) ? $badges[$status] : 'pkpBadge',
			'icon' => isset($icons[$status]) ? $icons[$status] : '•',
		);
	}

	/**
	 * Comparison of a report with an earlier one, as stored in the report.
	 *
	 * @param array $previous Stored report row (with decoded details)
	 * @param array $report Report details
	 */
	public static function comparisonData(array $previous, array $report) {
		$details = isset($previous['details']) ? $previous['details'] : array();
		return array_merge(EducativeGateEngine::compare($details, $report), array(
			'previousId' => isset($previous['report_id']) ? (int) $previous['report_id'] : 0,
			'previousDate' => substr((string) (isset($previous['date_created']) ? $previous['date_created'] : ''), 0, 16),
			'previousStatus' => isset($previous['status']) ? $previous['status'] : '',
			'previousFile' => isset($details['file']) ? (string) $details['file'] : '',
		));
	}

	/**
	 * Before/after comparison of a stored report: saved with the report, or
	 * worked out from the previous report for reports made before v1.9.
	 *
	 * @return array|null
	 */
	public function comparisonFor(array $report) {
		$cmp = isset($report['details']['comparison']) ? $report['details']['comparison'] : null;
		if (!$cmp && !empty($report['report_id'])) {
			$previous = $this->getReportDao()->getPrevious($report['submission_id'], $report['report_id']);
			$cmp = $previous ? self::comparisonData($previous, $report['details']) : null;
		}
		return $cmp ?: null;
	}

	/**
	 * Comparison rows for display: check name and before/after labels.
	 */
	public function presentComparison(array $cmp) {
		$rows = array();
		foreach ((array) $cmp['rows'] as $r) {
			// Show what changed and what still holds the submission back.
			if ($r['change'] === 'same' && !$r['open']) {
				continue;
			}
			if ($r['change'] === 'new' && !$r['open']) {
				continue;
			}
			$before = $r['before'] ? self::stepLook($r['before']) : null;
			$after = self::stepLook($r['after']);
			$rows[] = array(
				'key' => $r['key'],
				'name' => __('plugins.generic.educativeGate.checkName.' . $r['key']),
				'change' => $r['change'],
				'open' => $r['open'],
				'changeLabel' => __('plugins.generic.educativeGate.compare.change.' . ($r['change'] === 'same' ? 'open' : $r['change'])),
				'beforeLabel' => $r['before'] ? __('plugins.generic.educativeGate.status.' . $r['before']) : '—',
				'beforeBadge' => $before ? $before['badge'] : '',
				'afterLabel' => __('plugins.generic.educativeGate.status.' . $r['after']),
				'afterBadge' => $after['badge'],
			);
		}
		return $rows;
	}

	/**
	 * One sentence: "Compared with the check of <date>: 2 fixed, 1 still to fix (Keywords)."
	 */
	public function comparisonSummary(array $cmp) {
		$open = array();
		foreach ((array) $cmp['rows'] as $r) {
			if ($r['open']) {
				$open[] = __('plugins.generic.educativeGate.checkName.' . $r['key']);
			}
		}
		$text = __('plugins.generic.educativeGate.compare.summary', array(
			'date' => $cmp['previousDate'],
			'improved' => (int) $cmp['improved'],
			'worse' => (int) $cmp['worse'],
			'open' => (int) $cmp['open'],
		));
		if ($open) {
			$text .= ' ' . __('plugins.generic.educativeGate.compare.openList', array('checks' => implode(', ', $open)));
		}
		return $text;
	}

	/**
	 * What the editor needs to know about the author's self-checks.
	 *
	 * @return array|null {count, date, status, statusLabel, badge}
	 */
	public function selfCheckInfo($submissionId) {
		$info = $this->getReportDao()->getSelfChecks($submissionId);
		if (!$info['count']) {
			return null;
		}
		$last = $info['last'];
		return array(
			'count' => $info['count'],
			'date' => substr((string) $last['date_created'], 0, 16),
			'status' => $last['status'],
			'statusLabel' => __('plugins.generic.educativeGate.status.' . $last['status']),
			'badge' => self::stepLook($last['status'])['badge'],
		);
	}

	/**
	 * Rows an author sees: the requirements and anything that holds the
	 * submission back, each with what to do.
	 */
	public function authorRows(array $details) {
		$checks = isset($details['checks']) ? $details['checks'] : array();
		$rows = array();
		foreach ($this->presentChecks($checks) as $row) {
			if (!$row['core'] && !$row['affectsDecision']) {
				continue;
			}
			$advice = '';
			if (in_array($row['status'], array(CheckResult::FAIL, CheckResult::REVISE, CheckResult::MANUAL), true)) {
				$params = array();
				foreach ($checks as $c) {
					if ($c['key'] === $row['key']) {
						foreach ((array) (isset($c['summaryParams']) ? $c['summaryParams'] : array()) as $k => $v) {
							$params[$k] = is_scalar($v) ? (string) $v : '';
						}
					}
				}
				$advice = __('plugins.generic.educativeGate.email.reason.' . $row['key'] . ($row['status'] === CheckResult::MANUAL ? '.manual' : ''), $params);
			}
			if ($advice !== '' && $row['issues']) {
				$advice .= ' ' . implode(' ', $row['issues']);
			}
			$rows[] = array_merge($row, self::stepLook($row['status']), array('advice' => $advice));
		}
		return $rows;
	}

	/**
	 * Load the EducativeGate stylesheet (OJS grid/badge look) on backend pages.
	 */
	public function addStyles($hookName, $args) {
		$templateMgr = $args[0];
		$request = Application::get()->getRequest();
		$version = preg_replace('/[^0-9A-Za-z.]/', '', (string) $this->getVersionLabel());
		$templateMgr->addStyleSheet(
			'educativeGate',
			$request->getBaseUrl() . '/' . $this->getPluginPath() . '/styles/educativegate.css?v=' . $version,
			array('contexts' => 'backend')
		);
		// Badge on the submissions list of the dashboard (a Vue list without a hook).
		if (isset($args[1]) && $args[1] === 'dashboard/index.tpl' && $request->getContext()) {
			$labels = array();
			foreach (array('pass', 'revise', 'fail') as $status) {
				$labels[$status] = __('plugins.generic.educativeGate.status.' . $status);
			}
			$config = array(
				'url' => $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'statuses'),
				'title' => __('plugins.generic.educativeGate.list.badgeTitle'),
			);
			$templateMgr->addJavaScript(
				'educativeGateListConfig',
				'window.educativeGateList = ' . json_encode($config) . ';',
				array('inline' => true, 'contexts' => 'backend')
			);
			$templateMgr->addJavaScript(
				'educativeGateList',
				$request->getBaseUrl() . '/' . $this->getPluginPath() . '/js/submissionsList.js?v=' . $version,
				array('contexts' => 'backend')
			);
		}
		return false;
	}

	/**
	 * Turn stored check results into display rows (localized text).
	 */
	public function presentChecks(array $checks) {
		$rows = array();
		foreach ($checks as $c) {
			$params = array();
			foreach ((array) (isset($c['summaryParams']) ? $c['summaryParams'] : array()) as $k => $v) {
				$params[$k] = is_scalar($v) || $v === null ? (string) $v : json_encode($v);
			}
			$ignored = !empty($c['ignored']) ? (array) $c['ignored'] : null;
			$rows[] = array(
				'key' => $c['key'],
				'name' => __('plugins.generic.educativeGate.checkName.' . $c['key']),
				// An ignored check is shown as "Ignored"; its result stays visible.
				'status' => $ignored ? 'ignored' : $c['status'],
				'statusLabel' => __('plugins.generic.educativeGate.status.' . ($ignored ? 'ignored' : $c['status'])),
				// Red and orange results that count for the label can be ignored by the editor.
				'ignorable' => !$ignored && in_array($c['status'], array(CheckResult::FAIL, CheckResult::REVISE, CheckResult::MANUAL), true) && !empty($c['affectsDecision']),
				'ignoredNote' => $ignored ? __('plugins.generic.educativeGate.report.ignoredBy', array(
					'name' => isset($ignored['by']) ? (string) $ignored['by'] : '',
					'date' => isset($ignored['date']) ? (string) $ignored['date'] : '',
					'status' => __('plugins.generic.educativeGate.status.' . $c['status']),
				)) : '',
				'core' => in_array($c['key'], array('language', 'authors', 'references'), true),
				'affectsDecision' => !empty($c['affectsDecision']),
				'summary' => __($c['summaryKey'], $params),
				'details' => isset($c['details']) ? $c['details'] : array(),
				'issues' => self::issueTexts($c),
			);
		}
		return $rows;
	}

	/**
	 * Route /educativegate/* to EducativeGateHandler.
	 */
	public function setPageHandler($hookName, $args) {
		$page = $args[0];
		if ($page === 'educativegate') {
			require_once(__DIR__ . '/EducativeGateHandler.inc.php');
			EducativeGateHandler::$plugin = $this;
			define('HANDLER_CLASS', 'EducativeGateHandler');
			return true;
		}
		return false;
	}

	// ------------------------------------------------------------------
	// Settings
	// ------------------------------------------------------------------

	public function getActions($request, $actionArgs) {
		$actions = parent::getActions($request, $actionArgs);
		if (!$this->getEnabled()) {
			return $actions;
		}
		$router = $request->getRouter();
		import('lib.pkp.classes.linkAction.request.AjaxModal');
		import('lib.pkp.classes.linkAction.request.RedirectAction');
		array_unshift(
			$actions,
			new LinkAction(
				'settings',
				new AjaxModal(
					$router->url($request, null, null, 'manage', null, array('verb' => 'settings', 'plugin' => $this->getName(), 'category' => 'generic')),
					$this->getDisplayName()
				),
				__('manager.plugins.settings'),
				null
			),
			new LinkAction(
				'dashboard',
				new RedirectAction($request->getDispatcher()->url($request, ROUTE_PAGE, null, 'educativegate', 'index')),
				__('plugins.generic.educativeGate.dashboard.title'),
				null
			)
		);
		return $actions;
	}

	public function manage($args, $request) {
		if ($request->getUserVar('verb') === 'settings') {
			$context = $request->getContext();
			require_once(__DIR__ . '/EducativeGateSettingsForm.inc.php');
			$form = new EducativeGateSettingsForm($this, $context->getId());
			if ($request->getUserVar('save')) {
				$form->readInputData();
				if ($form->validate()) {
					$form->execute();
					return new JSONMessage(true);
				}
			} else {
				$form->initData();
			}
			return new JSONMessage(true, $form->fetch($request));
		}
		return parent::manage($args, $request);
	}
}
