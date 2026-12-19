<?php

/**
 * @file classes/EducativeGateSchemaMigration.inc.php
 *
 * @class EducativeGateSchemaMigration
 *
 * @brief Creates the educativegate_reports table.
 *  No foreign key on submissions: older OJS installations may still have
 *  MyISAM tables, where a foreign key cannot be created.
 */

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

class EducativeGateSchemaMigration extends Migration {

	const TABLE = 'educativegate_reports';

	public function up() {
		if (Capsule::schema()->hasTable(self::TABLE)) {
			$this->upgrade();
			return;
		}
		Capsule::schema()->create(self::TABLE, function (Blueprint $table) {
			$table->bigIncrements('report_id');
			$table->bigInteger('submission_id');
			$table->bigInteger('context_id');
			$table->string('status', 16);
			$table->float('score_language')->nullable();
			$table->integer('score_authors')->nullable();
			$table->float('score_references')->nullable();
			$table->longText('details');
			$table->string('trigger_name', 32)->default('submit');
			$table->string('editor_action', 16)->nullable();
			$table->bigInteger('editor_user_id')->nullable();
			$table->dateTime('date_emailed')->nullable();
			$table->dateTime('date_created');
			$table->index(array('submission_id'), 'educativegate_reports_submission_idx');
			$table->index(array('context_id', 'date_created'), 'educativegate_reports_context_date_idx');
		});
	}

	/**
	 * Columns added after 1.1.0 (the table may already exist on a journal).
	 */
	public function upgrade() {
		if (!Capsule::schema()->hasColumn(self::TABLE, 'date_emailed')) {
			Capsule::schema()->table(self::TABLE, function (Blueprint $table) {
				$table->dateTime('date_emailed')->nullable();
			});
		}
	}

	public function down() {
		Capsule::schema()->dropIfExists(self::TABLE);
	}
}
