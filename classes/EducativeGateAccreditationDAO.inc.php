<?php

/**
 * @file classes/EducativeGateAccreditationDAO.inc.php
 *
 * @class EducativeGateAccreditationDAO
 *
 * @brief Reads the authors, editors and reviewers of a journal for the
 *  Accreditation recap, and keeps the province an editor confirmed for an
 *  institution (educativegate_provinces). OJS's own data is only read.
 */

import('lib.pkp.classes.submission.PKPSubmission'); // STATUS_PUBLISHED
require_once(__DIR__ . '/EducativeGateSchemaMigration.inc.php');

use EducativeGate\AccreditationSummary;
use Illuminate\Database\Capsule\Manager as Capsule;

class EducativeGateAccreditationDAO {

	private static $tableChecked = false;

	private function ensureTable() {
		if (!self::$tableChecked) {
			self::$tableChecked = true;
			if (!Capsule::schema()->hasTable(EducativeGateSchemaMigration::PROVINCES)) {
				(new EducativeGateSchemaMigration())->createProvinces();
			}
		}
	}

	/** @return array key => province, or AccreditationSummary::ABROAD / SKIP */
	public function confirmed($contextId) {
		$this->ensureTable();
		$out = array();
		foreach (Capsule::table(EducativeGateSchemaMigration::PROVINCES)->where('context_id', (int) $contextId)->get(array('institution_key', 'province')) as $row) {
			$out[$row->institution_key] = (string) $row->province;
		}
		return $out;
	}

	/** Keep the choice for an institution; an empty choice removes it. */
	public function confirm($contextId, $key, $label, $choice, $userId) {
		$this->ensureTable();
		$where = array('context_id' => (int) $contextId, 'institution_key' => $key);
		if ($choice === '') {
			Capsule::table(EducativeGateSchemaMigration::PROVINCES)->where($where)->delete();
			return;
		}
		Capsule::table(EducativeGateSchemaMigration::PROVINCES)->updateOrInsert($where, array(
			'institution' => mb_substr((string) $label, 0, 250),
			'province' => $choice,
			'user_id' => (int) $userId,
			'date_confirmed' => Core::getCurrentDate(),
		));
	}

	/**
	 * Authors of the articles published in the period (current version of each).
	 *
	 * @return array[] rows for AccreditationSummary::build()
	 */
	public function authors($contextId, $from, $to, $locale, &$articles) {
		$query = Capsule::table('authors AS a')
			->join('publications AS p', 'p.publication_id', '=', 'a.publication_id')
			->join('submissions AS s', 's.current_publication_id', '=', 'p.publication_id')
			->where('s.context_id', (int) $contextId)
			->where('p.status', STATUS_PUBLISHED);
		if ($from !== '') {
			$query->where('p.date_published', '>=', $from);
		}
		if ($to !== '') {
			$query->where('p.date_published', '<=', $to);
		}
		$authors = array();
		$published = array();
		foreach ($query->get(array('a.author_id', 'a.email', 's.submission_id')) as $row) {
			$authors[(int) $row->author_id] = strtolower(trim((string) $row->email));
			$published[(int) $row->submission_id] = true;
		}
		$articles = count($published);
		$settings = $this->settings('author_settings', 'author_id', array_keys($authors), array('givenName', 'familyName', 'affiliation', 'country', 'province'), $locale);
		$rows = array();
		foreach ($authors as $id => $email) {
			$s = isset($settings[$id]) ? $settings[$id] : array();
			$name = $this->name($s);
			$rows[] = array(
				'group' => 'authors',
				// The same e-mail is often typed for several authors: the name tells them apart.
				'person' => 'a:' . $email . ':' . mb_strtolower($name),
				'name' => $name,
				'affiliation' => $this->value($s, 'affiliation'),
				'country' => $this->value($s, 'country'),
				'province' => $this->value($s, 'province'),
			);
		}
		return $this->onePerson($rows);
	}

	/** Journal roles that can hold editors: id => name */
	public function editorRoles($contextId, $locale) {
		$ids = Capsule::table('user_groups')->where('context_id', (int) $contextId)
			->whereIn('role_id', array(ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR))->orderBy('user_group_id')->pluck('user_group_id')->all();
		$names = $this->settings('user_group_settings', 'user_group_id', $ids, array('name'), $locale);
		$out = array();
		foreach ($ids as $id) {
			$out[(int) $id] = isset($names[(int) $id]) ? $this->value($names[(int) $id], 'name') : '#' . $id;
		}
		return $out;
	}

	public function editors($groupIds, $locale) {
		if (!$groupIds) {
			return array();
		}
		$ids = Capsule::table('user_user_groups AS uug')->join('users AS u', 'u.user_id', '=', 'uug.user_id')
			->whereIn('uug.user_group_id', array_map('intval', $groupIds))->where('u.disabled', 0)->distinct()->pluck('u.user_id')->all();
		return $this->users('editors', $ids, $locale);
	}

	/** Reviewers with a completed review in the period, or ($all) every user with the reviewer role. */
	public function reviewers($contextId, $from, $to, $all, $locale) {
		if ($all) {
			$query = Capsule::table('user_user_groups AS uug')->join('user_groups AS ug', 'ug.user_group_id', '=', 'uug.user_group_id')
				->join('users AS u', 'u.user_id', '=', 'uug.user_id')
				->where('ug.context_id', (int) $contextId)->where('ug.role_id', ROLE_ID_REVIEWER)->where('u.disabled', 0);
		} else {
			$query = Capsule::table('review_assignments AS r')->join('submissions AS s', 's.submission_id', '=', 'r.submission_id')
				->join('users AS u', 'u.user_id', '=', 'r.reviewer_id')
				->where('s.context_id', (int) $contextId)->whereNotNull('r.date_completed')->where('r.declined', 0)->where('r.cancelled', 0);
			if ($from !== '') {
				$query->where('r.date_completed', '>=', $from . ' 00:00:00');
			}
			if ($to !== '') {
				$query->where('r.date_completed', '<=', $to . ' 23:59:59');
			}
		}
		return $this->users('reviewers', $query->distinct()->pluck('u.user_id')->all(), $locale);
	}

	private function users($group, array $ids, $locale) {
		$settings = $this->settings('user_settings', 'user_id', $ids, array('givenName', 'familyName', 'affiliation'), $locale);
		$countries = array();
		foreach (array_chunk($ids, 500) as $chunk) {
			foreach (Capsule::table('users')->whereIn('user_id', $chunk)->get(array('user_id', 'country')) as $row) {
				$countries[(int) $row->user_id] = (string) $row->country;
			}
		}
		$rows = array();
		foreach ($ids as $id) {
			$s = isset($settings[(int) $id]) ? $settings[(int) $id] : array();
			$rows[] = array(
				'group' => $group,
				'person' => 'u:' . (int) $id,
				'name' => $this->name($s),
				'affiliation' => $this->value($s, 'affiliation'),
				'country' => isset($countries[(int) $id]) ? $countries[(int) $id] : '',
				'province' => '',
			);
		}
		return $rows;
	}

	/** @return array id => setting name => value (in $locale when there is one, else any language) */
	private function settings($table, $column, array $ids, array $names, $locale) {
		$out = array();
		$exact = array();
		foreach (array_chunk($ids, 500) as $chunk) {
			$rows = Capsule::table($table)->whereIn($column, $chunk)->whereIn('setting_name', $names)->get(array($column . ' AS id', 'setting_name', 'locale', 'setting_value'));
			foreach ($rows as $row) {
				$value = trim(strip_tags(html_entity_decode((string) $row->setting_value, ENT_QUOTES, 'UTF-8')));
				$id = (int) $row->id;
				if ($value === '' || !empty($exact[$id][$row->setting_name])) {
					continue;
				}
				$out[$id][$row->setting_name] = $value;
				$exact[$id][$row->setting_name] = $row->locale === $locale;
			}
		}
		return $out;
	}

	private function value(array $settings, $name) {
		return isset($settings[$name]) ? $settings[$name] : '';
	}

	private function name(array $settings) {
		return trim($this->value($settings, 'givenName') . ' ' . $this->value($settings, 'familyName'));
	}

	/** One row for the same author, institution, country and province in several articles */
	private function onePerson(array $rows) {
		$out = array();
		foreach ($rows as $row) {
			$out[md5(json_encode($row))] = $row;
		}
		return array_values($out);
	}
}
