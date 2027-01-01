<?php

/**
 * @file EducativeGateSettingsForm.inc.php
 *
 * @class EducativeGateSettingsForm
 *
 * @brief Journal Manager settings: Website Settings → Plugins → EducativeGate → Settings.
 */

import('lib.pkp.classes.form.Form');
// Used when the form is opened and when it is saved (two separate requests).
require_once(dirname(__FILE__) . '/classes/EducativeGateMailer.inc.php');

use EducativeGate\EducativeGateSettings;

class EducativeGateSettingsForm extends Form {

	/** Marker so the checklist item is only added once */
	const CHECKLIST_MARKER = 'data-educativegate="checklist"';

	/** @var EducativeGatePlugin */
	public $plugin;

	/** @var int */
	public $contextId;

	public function __construct($plugin, $contextId) {
		$this->plugin = $plugin;
		$this->contextId = (int) $contextId;
		parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

		$isPercent = function ($v) {
			return is_numeric($v) && $v >= 0 && $v <= 100;
		};
		$isNumber = function ($v) {
			return is_numeric($v) && $v >= 0;
		};
		foreach (array('langPassThreshold', 'langReviseThreshold', 'refPassThreshold') as $field) {
			$this->addCheck(new FormValidatorCustom($this, $field, 'required', 'plugins.generic.educativeGate.settings.percentInvalid', $isPercent));
		}
		$form = $this;
		$this->addCheck(new FormValidatorCustom($this, 'langReviseThreshold', 'required', 'plugins.generic.educativeGate.settings.thresholdOrder', function ($v) use ($form) {
			return (int) $v <= (int) $form->getData('langPassThreshold');
		}));
		$this->addCheck(new FormValidatorRegExp($this, 'homeCountry', 'required', 'plugins.generic.educativeGate.settings.countryInvalid', '/^[A-Za-z]{2}$/'));
		foreach (array('minForeignAuthors', 'wordCountMin', 'wordCountMax', 'abstractMin', 'abstractMax', 'refMinCount', 'titleMaxWords', 'keywordsMin', 'keywordsMax', 'revisionDays') as $field) {
			$this->addCheck(new FormValidatorCustom($this, $field, 'required', 'plugins.generic.educativeGate.settings.numberInvalid', $isNumber));
		}
		$this->addCheck(new FormValidatorPost($this));
		$this->addCheck(new FormValidatorCSRF($this));
	}

	public function initData() {
		$this->_data = $this->plugin->getSettings($this->contextId);
		$this->_data['orcidRequired'] = EducativeGateSettings::orcidMode($this->_data);
		// Empty e-mail fields = the default text, in the author's language
		// (see "Language of the messages"). Old saved copies of the default text count as empty.
		foreach (array('Revise', 'Fail') as $kind) {
			foreach (array('Subject', 'Body') as $part) {
				$name = 'email' . $kind . $part;
				if (EducativeGateMailer::isDefaultText((string) $this->_data[$name], 'email.' . strtolower($kind) . '.' . strtolower($part))) {
					$this->_data[$name] = '';
				}
			}
		}
	}

	public function readInputData() {
		$this->readUserVars(array_merge(array_keys(EducativeGateSettings::DEFINITIONS), array('addToChecklist')));
	}

	public function fetch($request, $template = null, $display = false) {
		$templateMgr = TemplateManager::getManager($request);
		$templateMgr->assign(array(
			'pluginName' => $this->plugin->getName(),
			'countries' => $this->countryOptions(),
			'messageLanguageOptions' => array(
				'auto' => __('plugins.generic.educativeGate.settings.messageLanguage.auto'),
				'en_US' => __('plugins.generic.educativeGate.settings.messageLanguage.en_US'),
				'id_ID' => __('plugins.generic.educativeGate.settings.messageLanguage.id_ID'),
			),
			'orcidOptions' => array(
				'none' => __('plugins.generic.educativeGate.settings.orcidRequired.none'),
				'foreign' => __('plugins.generic.educativeGate.settings.orcidRequired.foreign'),
				'all' => __('plugins.generic.educativeGate.settings.orcidRequired.all'),
			),
		));
		return parent::fetch($request, $template, $display);
	}

	public function execute(...$functionArgs) {
		foreach (EducativeGateSettings::DEFINITIONS as $name => $def) {
			$type = $def[0];
			$value = $this->getData($name);
			if ($name === 'homeCountry') {
				$value = strtoupper(trim((string) $value));
			}
			if ($name === 'messageLanguage' && !in_array($value, array('auto', 'en_US', 'id_ID'), true)) {
				$value = 'auto';
			}
			if (preg_match('/^email(Revise|Fail)(Subject|Body)$/', $name, $mm)
				&& EducativeGateMailer::isDefaultText((string) $value, 'email.' . strtolower($mm[1]) . '.' . strtolower($mm[2]))) {
				$value = '';
			}
			if ($name === 'orcidRequired' && !in_array($value, EducativeGateSettings::ORCID_MODES, true)) {
				$value = 'none';
			}
			if ($name === 'requireOrcid') {
				// Kept in step with the new choice (the old checkbox is gone from the form).
				$value = in_array($this->getData('orcidRequired'), array('foreign', 'all'), true);
			}
			$this->plugin->updateSetting($this->contextId, $name, EducativeGateSettings::cast($type, $type === 'bool' ? !empty($value) : $value), $type);
		}
		if ($this->getData('addToChecklist')) {
			$this->appendSubmissionChecklist();
		}
		parent::execute(...$functionArgs);
	}

	/**
	 * Add the three EducativeGate requirements to the journal's Submission Checklist
	 * (OJS 3.3 stores it as a list of {order, content} items per locale).
	 */
	protected function appendSubmissionChecklist() {
		$request = Application::get()->getRequest();
		$context = Application::getContextDAO()->getById($this->contextId);
		if (!$context) {
			return;
		}
		$checklist = (array) $context->getData('submissionChecklist');
		$locales = (array) $context->getSupportedSubmissionLocales();
		if (!$locales) {
			$locales = array($context->getPrimaryLocale());
		}
		$changed = false;
		foreach ($locales as $locale) {
			$items = isset($checklist[$locale]) ? (array) $checklist[$locale] : array();
			AppLocale::requireComponents(LOCALE_COMPONENT_APP_COMMON, $locale);
			$this->plugin->addLocaleData($locale);
			$itemsText = self::plainText(__('plugins.generic.educativeGate.checklist.items', array(), $locale));
			$maxOrder = 0;
			foreach ($items as $item) {
				// OJS may strip the marker when the checklist is saved: also compare the text.
				if (isset($item['content']) && (strpos((string) $item['content'], self::CHECKLIST_MARKER) !== false
					|| self::plainText($item['content']) === $itemsText)) {
					continue 2;
				}
				$maxOrder = max($maxOrder, isset($item['order']) ? (int) $item['order'] : 0);
			}
			$items[] = array(
				'order' => $maxOrder + 1,
				'content' => '<ul ' . self::CHECKLIST_MARKER . '>' . __('plugins.generic.educativeGate.checklist.items', array(), $locale) . '</ul>',
			);
			$checklist[$locale] = array_values($items);
			$changed = true;
		}
		if ($changed) {
			Services::get('context')->edit($context, array('submissionChecklist' => $checklist), $request);
		}
	}

	private static function plainText($html) {
		return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8')));
	}

	protected function countryOptions() {
		$options = array();
		try {
			$isoCodes = new \Sokil\IsoCodes\IsoCodesFactory();
			foreach ($isoCodes->getCountries() as $country) {
				$options[$country->getAlpha2()] = $country->getLocalName();
			}
			asort($options);
		} catch (Throwable $e) {
			$options = array('ID' => 'Indonesia');
		}
		return $options;
	}
}
