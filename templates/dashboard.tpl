{**
 * templates/dashboard.tpl
 *
 * EducativeGate recap: status of every screened submission and monthly statistics,
 * laid out with OJS 3.3 grids (pkp_controllers_grid) and pkpBadge labels.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	{assign var="egBadges" value=['pass'=>'pkpBadge pkpBadge--isSuccess','revise'=>'pkpBadge educativegate-badge--revise','fail'=>'pkpBadge pkpBadge--isWarnable']}
	<h1 class="app__pageHeading">{translate key="plugins.generic.educativeGate.dashboard.title"}{if $educativeGateVersion} <span class="educativegate-version">v{$educativeGateVersion|escape}</span>{/if}</h1>

	<div class="app__contentPanel" v-pre>
		<p class="educativegate-accr__intro"><a href="{url page="educativegate" op="accreditation"}">{translate key="plugins.generic.educativeGate.accreditation.link"}</a></p>
		<div class="educativegate-totals">
			{foreach from=$educativeGateTotals key=status item=n}
				<div class="pkp_controllers_grid">
					<a href="{url page="educativegate" op="index" status=$status}"{if $educativeGateFilter == $status} class="is-current"{/if}>
						<span class="educativegate-total__number">{$n}</span>
						<span class="{$egBadges[$status]}">{translate key="plugins.generic.educativeGate.status.`$status`"}</span>
					</a>
				</div>
			{/foreach}
		</div>

		{if $educativeGateSelfStats && $educativeGateSelfStats.checked}
			<div class="pkp_controllers_grid educativegate-grid educativegate-selfstats">
				<div class="header"><h4>{translate key="plugins.generic.educativeGate.self.stats.title"}</h4></div>
				<table>
					<tbody>
						<tr class="gridRow"><td>{translate key="plugins.generic.educativeGate.self.stats.checked"}</td><td class="educativegate-num"><strong>{$educativeGateSelfStats.checked}</strong></td></tr>
						<tr class="gridRow"><td>{translate key="plugins.generic.educativeGate.self.stats.submitted"}</td><td class="educativegate-num"><strong>{$educativeGateSelfStats.submitted}</strong></td></tr>
						<tr class="gridRow"><td>{translate key="plugins.generic.educativeGate.self.stats.notSubmitted"}</td><td class="educativegate-num"><strong>{$educativeGateSelfStats.notSubmitted}</strong></td></tr>
						<tr class="gridRow"><td>{translate key="plugins.generic.educativeGate.self.stats.runs"}</td><td class="educativegate-num"><strong>{$educativeGateSelfStats.runs}</strong></td></tr>
					</tbody>
				</table>
				<div class="footer"><p class="educativegate-muted">{translate key="plugins.generic.educativeGate.self.stats.note"}</p></div>
			</div>
		{/if}

		{* Filters: status, editor, period. The CSV export uses the same filters. *}
		<form class="educativegate-filters" method="get" action="{url page="educativegate" op="index"}">
			<label>{translate key="plugins.generic.educativeGate.dashboard.filter.status"}
				<select name="status">
					<option value="">{translate key="plugins.generic.educativeGate.dashboard.filter.all"}</option>
					{foreach from=$educativeGateTotals key=status item=n}
						<option value="{$status|escape}"{if $educativeGateFilters.status == $status} selected{/if}>{translate key="plugins.generic.educativeGate.status.`$status`"}</option>
					{/foreach}
				</select>
			</label>
			<label>{translate key="plugins.generic.educativeGate.dashboard.filter.editor"}
				<select name="editor">
					<option value="">{translate key="plugins.generic.educativeGate.dashboard.filter.all"}</option>
					{foreach from=$educativeGateEditors key=uid item=name}
						<option value="{$uid|escape}"{if $educativeGateFilters.editor == $uid} selected{/if}>{$name|escape}</option>
					{/foreach}
				</select>
			</label>
			<label>{translate key="plugins.generic.educativeGate.dashboard.filter.from"} <input type="date" name="from" value="{$educativeGateFilters.from|escape}"></label>
			<label>{translate key="plugins.generic.educativeGate.dashboard.filter.to"} <input type="date" name="to" value="{$educativeGateFilters.to|escape}"></label>
			<label class="educativegate-filters__check"><input type="checkbox" name="late" value="1"{if $educativeGateFilters.late} checked{/if}> {translate key="plugins.generic.educativeGate.dashboard.filter.late" count=$educativeGateLate}</label>
			<button type="submit" class="pkp_button">{translate key="plugins.generic.educativeGate.dashboard.filter.apply"}</button>
			<a class="pkp_button" href="{url page="educativegate" op="export" status=$educativeGateFilters.status editor=$educativeGateFilters.editor from=$educativeGateFilters.from to=$educativeGateFilters.to late=$educativeGateFilters.late}">{translate key="plugins.generic.educativeGate.dashboard.export"}</a>
			{if $educativeGateFilters.status || $educativeGateFilters.editor || $educativeGateFilters.from || $educativeGateFilters.to || $educativeGateFilters.late}
				<a href="{url page="educativegate" op="index"}">{translate key="plugins.generic.educativeGate.dashboard.showAll"}</a>
			{/if}
		</form>

		<div class="pkp_controllers_grid educativegate-grid educativegate-recap">
			<div class="header">
				<h4>{translate key="plugins.generic.educativeGate.dashboard.submissions"}{if $educativeGateFilter} · {translate key="plugins.generic.educativeGate.status.`$educativeGateFilter`"}{/if} ({$educativeGateMatched})</h4>
				{* Re-check the listed submissions the user is assigned to as an editor, one after the other. *}
				{assign var="egMine" value=0}
				{foreach from=$educativeGateRows item=r}{if $r.canRun}{assign var="egMine" value=$egMine+1}{/if}{/foreach}
				{if $egMine}
					<ul class="actions"><li>
						<button type="button" class="pkp_button educativegate-bulk" data-count="{$egMine}" data-confirm="{translate|escape key="plugins.generic.educativeGate.dashboard.bulk.confirm" count=$egMine}">{translate key="plugins.generic.educativeGate.dashboard.bulk.button" count=$egMine}</button>
						<span class="educativegate-bulk__progress educativegate-muted"></span>
					</li></ul>
				{/if}
			</div>
			{if $educativeGateRows}
				<div class="educativegate-scroll">
				<table class="educativegate-recap__table">
					<thead>
						<tr>
							<th scope="col" class="educativegate-recap__id">ID</th>
							<th scope="col">{translate key="plugins.generic.educativeGate.dashboard.submission"}</th>
							<th scope="col" class="educativegate-recap__status">EducativeGate</th>
							<th scope="col" class="educativegate-num educativegate-recap__score">{translate key="plugins.generic.educativeGate.checkName.language"}</th>
							<th scope="col" class="educativegate-num educativegate-recap__score">{translate key="plugins.generic.educativeGate.dashboard.foreignAuthors"}</th>
							<th scope="col" class="educativegate-num educativegate-recap__score">{translate key="plugins.generic.educativeGate.checkName.references"}</th>
							<th scope="col" class="educativegate-recap__date">{translate key="plugins.generic.educativeGate.dashboard.checked"}</th>
							<th scope="col" class="educativegate-recap__editors">{translate key="plugins.generic.educativeGate.dashboard.editors"}</th>
						</tr>
					</thead>
					<tbody>
						{foreach from=$educativeGateRows item=r}
							<tr class="gridRow" data-submission="{$r.submissionId}"{if $r.canRun} data-can-run="1"{/if}>
								<td class="educativegate-recap__id">{$r.submissionId}</td>
								<td><a class="educativegate-recap__title" href="{$r.url|escape}#educativegate" title="{$r.title|escape}">{$r.title|escape}</a><div class="educativegate-muted">{$r.authors|escape}</div></td>
								<td class="educativegate-recap__status">
									<span class="{$egBadges[$r.status]|default:'pkpBadge'}">{translate key="plugins.generic.educativeGate.status.`$r.status`"}</span>
									{if $r.editorAction}<div class="educativegate-muted">{translate key="plugins.generic.educativeGate.editorAction.`$r.editorAction`"}</div>{/if}
									{if $r.deadline}<div class="{if $r.deadline.late}educativegate-tone--fail{else}educativegate-muted{/if}">{$r.deadline.text|escape}</div>{/if}
								</td>
								<td class="educativegate-num">{if isset($r.language)}{$r.language}%{else}—{/if}</td>
								<td class="educativegate-num">{if isset($r.authorsScore)}{$r.authorsScore}{else}—{/if}</td>
								<td class="educativegate-num">{if isset($r.references)}{$r.references}%{else}—{/if}</td>
								<td class="educativegate-recap__date" title="{$r.date|escape}">{$r.day|escape}<div class="educativegate-muted">{$r.time|escape}</div></td>
								<td>{$r.editorsText|escape}</td>
							</tr>
						{/foreach}
					</tbody>
				</table>
				</div>
			{else}
				<div class="educativegate-body"><p>{translate key="plugins.generic.educativeGate.dashboard.empty"}</p></div>
			{/if}
		</div>

		<div class="educativegate-columns">
			<div class="pkp_controllers_grid educativegate-grid">
				<div class="header"><h4>{translate key="plugins.generic.educativeGate.dashboard.perMonth"}</h4></div>
				<table>
					<thead><tr>
						<th scope="col">{translate key="plugins.generic.educativeGate.dashboard.month"}</th>
						{foreach from=$educativeGateTotals key=status item=n}<th scope="col" class="educativegate-num">{translate key="plugins.generic.educativeGate.status.`$status`"}</th>{/foreach}
					</tr></thead>
					<tbody>
						{foreach from=$educativeGateMonths key=month item=counts}
							<tr class="gridRow">
								<td>{$month|escape}</td>
								{foreach from=$educativeGateTotals key=status item=n}<td class="educativegate-num">{$counts[$status]|default:0}</td>{/foreach}
							</tr>
						{/foreach}
					</tbody>
				</table>
			</div>
			<div class="pkp_controllers_grid educativegate-grid">
				<div class="header"><h4>{translate key="plugins.generic.educativeGate.dashboard.topReasons"}</h4></div>
				{if $educativeGateReasons}
					<table>
						<tbody>
							{foreach from=$educativeGateReasons item=reason}
								<tr class="gridRow"><td>{$reason.label|escape}</td><td class="educativegate-num"><strong>{$reason.count}</strong></td></tr>
							{/foreach}
						</tbody>
					</table>
				{else}
					<div class="educativegate-body"><p>—</p></div>
				{/if}
			</div>
		</div>
	</div>

	<script>
	(function ($) {ldelim}
		var button = $('.educativegate-bulk');
		if (!button.length) {ldelim} return; {rdelim}
		var url = {$educativeGateBulkUrl|json_encode};
		var token = {csrf type="json"};
		var badges = {ldelim} pass: 'pkpBadge pkpBadge--isSuccess', revise: 'pkpBadge educativegate-badge--revise', fail: 'pkpBadge pkpBadge--isWarnable' {rdelim};
		var progress = $('.educativegate-bulk__progress');
		button.on('click', function () {ldelim}
			if (!window.confirm(button.data('confirm'))) {ldelim} return; {rdelim}
			var rows = $('.educativegate-recap tr[data-can-run]').toArray();
			var done = 0, failed = 0;
			button.prop('disabled', true);
			// One submission after the other: the server checks one manuscript at a time.
			var next = function () {ldelim}
				if (!rows.length) {ldelim}
					progress.text(done + ' / ' + button.data('count') + (failed ? ' · ' + failed + ' ✕' : '') + ' ✓');
					button.prop('disabled', false);
					return;
				{rdelim}
				var row = $(rows.shift());
				progress.text((done + failed + 1) + ' / ' + button.data('count') + ' …');
				$.ajax({ldelim} url: url, type: 'POST', dataType: 'json', data: {ldelim} csrfToken: token, submissionId: row.data('submission') {rdelim} {rdelim})
					.done(function (r) {ldelim}
						if (r && r.status && r.content) {ldelim}
							done++;
							row.find('.educativegate-recap__status').html('<span class="' + (badges[r.content.status] || 'pkpBadge') + '"></span>')
								.find('span').text(r.content.statusLabel);
							row.find('.educativegate-recap__date').text('✓');
						{rdelim} else {ldelim}
							failed++;
						{rdelim}
					{rdelim})
					.fail(function () {ldelim} failed++; {rdelim})
					.always(next);
			{rdelim};
			next();
		{rdelim});
	{rdelim})(jQuery);
	</script>
{/block}
