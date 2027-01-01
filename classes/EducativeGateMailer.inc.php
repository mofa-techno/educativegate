<?php

/**
 * @file classes/EducativeGateMailer.inc.php
 *
 * @class EducativeGateMailer
 *
 * @brief Builds and sends the "Perlu Revisi" / "Tidak Memenuhi Syarat" e-mail
 *  to the authors, with the specific reasons and how to fix them.
 */

import('lib.pkp.classes.mail.Mail');

use EducativeGate\checks\CheckResult;
use EducativeGate\RevisionDeadline;

class EducativeGateMailer {

	/**
	 * @return array{subject:string, body:string, recipients:array}
	 */
	public function compose($submission, $context, array $report, array $settings) {
		$locale = $this->messageLocale($submission, $settings);
		$isFail = $report['status'] === CheckResult::FAIL;
		$subject = trim((string) $settings[$isFail ? 'emailFailSubject' : 'emailReviseSubject']);
		$body = trim((string) $settings[$isFail ? 'emailFailBody' : 'emailReviseBody']);
		// The journal's own text (one language) wins; otherwise the text in the author's language.
		if ($subject === '' || self::isDefaultText($subject, $isFail ? 'email.fail.subject' : 'email.revise.subject')) {
			$subject = __($isFail ? 'plugins.generic.educativeGate.email.fail.subject' : 'plugins.generic.educativeGate.email.revise.subject', array(), $locale);
		}
		if ($body === '' || self::isDefaultText($body, $isFail ? 'email.fail.body' : 'email.revise.body')) {
			$body = __($isFail ? 'plugins.generic.educativeGate.email.fail.body' : 'plugins.generic.educativeGate.email.revise.body', array(), $locale);
		}
		return $this->fill($subject, $body, $submission, $context, $report, $locale, $isFail || empty($settings['revisionDue']) ? '' : $settings['revisionDue']);
	}

	/**
	 * Language of the messages to the author:
	 *  - "en_US" or "id_ID" when the journal chose one in the settings;
	 *  - "auto": Indonesian when the corresponding author's country is
	 *    Indonesia, English otherwise (foreign authors, unknown country).
	 */
	public function messageLocale($submission, array $settings) {
		$choice = isset($settings['messageLanguage']) ? (string) $settings['messageLanguage'] : 'auto';
		if (in_array($choice, array('en_US', 'id_ID'), true)) {
			$locale = $choice;
		} else {
			$country = '';
			$publication = $submission->getCurrentPublication();
			$primaryId = (int) $publication->getData('primaryContactId');
			$first = null;
			foreach ((array) $publication->getData('authors') as $author) {
				$first = $first ?: $author;
				if ((int) $author->getId() === $primaryId) {
					$first = $author;
					break;
				}
			}
			if ($first) {
				$country = strtoupper((string) $first->getData('country'));
			}
			$locale = $country === 'ID' ? 'id_ID' : 'en_US';
		}
		self::loadLocale($locale);
		return $locale;
	}

	/** Make the plugin's texts in $locale available, whatever the editor's interface language. */
	public static function loadLocale($locale) {
		$file = dirname(__DIR__) . '/locale/' . $locale . '/locale.po';
		if (is_file($file)) {
			try {
				AppLocale::registerLocaleFile($locale, $file);
			} catch (Throwable $e) {
			}
		}
	}

	/**
	 * Is $text the plugin's default text in one of its languages (so not the
	 * journal's own)? Texts saved by earlier versions count as default too.
	 */
	public static function isDefaultText($text, $key) {
		if (strpos($text, 'The screening is run again automatically when the revised file is uploaded.') !== false) {
			return true;
		}
		foreach (array('en_US', 'id_ID') as $l) {
			self::loadLocale($l);
			if (trim(str_replace("\r", '', __('plugins.generic.educativeGate.' . $key, array(), $l))) === trim(str_replace("\r", '', $text))) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Opening message of a Submission-stage discussion that asks the authors
	 * for a revised file, with the same reasons as the e-mail.
	 *
	 * @return array{subject:string, body:string, recipients:array}
	 */
	public function composeDiscussion($submission, $context, array $report, array $settings = array()) {
		$locale = $this->messageLocale($submission, $settings);
		return $this->fill(
			__(EducativeGatePlugin::needsDocx($report) ? 'plugins.generic.educativeGate.discussion.subjectDocx' : 'plugins.generic.educativeGate.discussion.subject', array(), $locale),
			__('plugins.generic.educativeGate.discussion.body', array(), $locale),
			$submission,
			$context,
			$report,
			$locale,
			empty($settings['revisionDue']) ? '' : $settings['revisionDue']
		);
	}

	/**
	 * Put the submission's details and the reasons into a subject and body.
	 */
	protected function fill($subject, $body, $submission, $context, array $report, $locale = null, $due = '') {

		$publication = $submission->getCurrentPublication();
		$primaryId = (int) $publication->getData('primaryContactId');
		$primary = null;
		$all = array();
		foreach ((array) $publication->getData('authors') as $author) {
			if (!$author->getEmail()) {
				continue;
			}
			$entry = array('email' => $author->getEmail(), 'name' => $author->getFullName());
			$all[] = $entry;
			if ((int) $author->getId() === $primaryId) {
				$primary = $entry;
			}
		}
		// Write to the corresponding author; fall back to everyone listed.
		$recipients = $primary ? array($primary) : $all;

		$names = array();
		foreach ($recipients as $r) {
			$names[] = $r['name'];
		}
		$journalUrl = '';
		try {
			$request = Application::get()->getRequest();
			$journalUrl = $request->getDispatcher()->url($request, ROUTE_PAGE, $context->getPath());
		} catch (Throwable $e) {
		}
		$sender = $this->sender($submission, $context);
		$reasons = $this->reasons($report, $locale);
		$dueText = $due !== '' ? RevisionDeadline::text($due, (string) $locale) : '';
		// The last day follows the reasons, unless the journal's own text places it.
		if ($dueText !== '' && strpos($body, '{$revisionDeadline}') === false) {
			$reasons .= "\n\n" . __('plugins.generic.educativeGate.email.deadline', array('date' => $dueText), $locale);
		}
		$vars = array(
			'{$revisionDeadline}' => $dueText,
			'{$authorName}' => implode(', ', $names),
			'{$editorName}' => $sender['name'],
			'{$submissionTitle}' => strip_tags((string) $publication->getLocalizedTitle()),
			'{$submissionId}' => (string) $submission->getId(),
			'{$journalName}' => (string) $context->getLocalizedName(),
			'{$journalUrl}' => $journalUrl,
			'{$reasons}' => $reasons,
			'{$editorialContactSignature}' => $sender['signature'],
		);
		return array(
			'subject' => strtr($subject, $vars),
			'body' => strtr($body, $vars),
			'recipients' => $recipients,
			'from' => array('email' => $sender['email'], 'name' => $sender['name']),
			'locale' => $locale,
		);
	}

	/**
	 * Who the e-mail comes from: the editor handling the submission (assigned
	 * to the Submission stage), not the journal's general contact.
	 *  1. the current user, when they are one of the assigned editors;
	 *  2. otherwise the first assigned editor;
	 *  3. otherwise the journal contact.
	 *
	 * @return array{name:string, email:string, signature:string}
	 */
	public function sender($submission, $context) {
		$editors = array();
		try {
			$stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO');
			$userDao = DAORegistry::getDAO('UserDAO');
			foreach (array(ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR) as $roleId) {
				$assignments = $stageAssignmentDao->getBySubmissionAndRoleId($submission->getId(), $roleId, WORKFLOW_STAGE_ID_SUBMISSION);
				while ($assignment = $assignments->next()) {
					$user = $userDao->getById($assignment->getUserId());
					if ($user && $user->getEmail()) {
						$editors[(int) $user->getId()] = $user;
					}
				}
			}
		} catch (Throwable $e) {
			$editors = array();
		}
		$current = null;
		try {
			$current = Application::get()->getRequest()->getUser();
		} catch (Throwable $e) {
		}
		$editor = null;
		if ($current && isset($editors[(int) $current->getId()])) {
			$editor = $current;
		} elseif ($editors) {
			$editor = reset($editors);
		}
		if (!$editor) {
			$name = (string) $context->getData('contactName');
			return array('name' => $name, 'email' => (string) $context->getData('contactEmail'), 'signature' => $name);
		}
		$signature = trim(strip_tags((string) $editor->getLocalizedSignature()));
		return array(
			'name' => $editor->getFullName(),
			'email' => (string) $editor->getEmail(),
			'signature' => $signature !== '' ? $signature : $editor->getFullName() . "\n" . $context->getLocalizedName(),
		);
	}

	public function send($context, array $message) {
		if (!$message['recipients']) {
			return false;
		}
		$mail = new Mail();
		$from = isset($message['from']['email']) && $message['from']['email'] !== ''
			? $message['from']
			: array('email' => $context->getData('contactEmail'), 'name' => $context->getData('contactName'));
		// OJS applies the server's DMARC/envelope settings to this address when sending.
		$mail->setFrom($from['email'], $from['name']);
		$mail->setReplyTo($from['email'], $from['name']);
		foreach ($message['recipients'] as $r) {
			$mail->addRecipient($r['email'], $r['name']);
		}
		$mail->setSubject($message['subject']);
		$mail->setBody($this->toHtml($message['body']));
		return (bool) $mail->send();
	}

	/**
	 * One bullet per check that held the submission back, with what to do.
	 */
	public function reasons(array $report, $locale = null) {
		$lines = array();
		// After a revision: say what is already fixed, so the author sees progress.
		if (!empty($report['comparison']['rows'])) {
			$fixed = array();
			foreach ($report['comparison']['rows'] as $r) {
				if ($r['change'] === 'improved' && !$r['open']) {
					$fixed[] = __('plugins.generic.educativeGate.checkName.' . $r['key'], array(), $locale);
				}
			}
			if ($fixed) {
				$lines[] = __('plugins.generic.educativeGate.compare.emailFixed', array('checks' => implode(', ', $fixed)), $locale);
				$lines[] = __('plugins.generic.educativeGate.compare.emailStill', array(), $locale);
			}
		}
		// PDF (or another format that cannot be checked): ask for the .docx first,
		// once, in place of the "could not be checked" lines of each check.
		$needsDocx = EducativeGatePlugin::needsDocx($report);
		if ($needsDocx) {
			$lines[] = '- ' . __('plugins.generic.educativeGate.email.reason.docx', array('fileType' => strtoupper((string) $report['fileType'])), $locale);
		}
		foreach ($report['checks'] as $c) {
			if (empty($c['affectsDecision']) || !in_array($c['status'], array(CheckResult::FAIL, CheckResult::REVISE, CheckResult::MANUAL), true)) {
				continue;
			}
			if ($needsDocx && $c['status'] === CheckResult::MANUAL && in_array($c['key'], array('language', 'references'), true)) {
				continue;
			}
			$key = 'plugins.generic.educativeGate.email.reason.' . $c['key'] . ($c['status'] === CheckResult::MANUAL ? '.manual' : '');
			$params = array();
			foreach ((array) (isset($c['summaryParams']) ? $c['summaryParams'] : array()) as $k => $v) {
				$params[$k] = is_scalar($v) ? (string) $v : '';
			}
			$lines[] = '- ' . __($key, $params, $locale);
			foreach (EducativeGatePlugin::issueTexts($c, $locale) as $issue) {
				$lines[] = '    • ' . $issue;
			}
		}
		return implode("\n", $lines);
	}

	public function toHtml($text) {
		if (preg_match('/<(p|br|ul|div)\b/i', $text)) {
			return $text;
		}
		return nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
	}
}
