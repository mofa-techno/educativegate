{**
 * templates/submissionStage.tpl
 *
 * EducativeGate panel at the top of the Submission stage: "Start EducativeGate" button,
 * progress bar and the result of every step as it finishes.
 *}
{assign var="egId" value="educativegateStage`$educativeGateStageSubmissionId`"}
<div class="pkp_controllers_grid educativegate-grid educativegate-stage" id="{$egId}">
	<div class="header">
		<h4>EducativeGate{if $educativeGateVersion}<span class="educativegate-version educativegate-stage__version">v{$educativeGateVersion|escape}</span>{/if}</h4>
		<ul class="actions">
			<li>
				<button type="button" class="pkp_button{if !$educativeGateStageReport} pkp_button_primary{/if} educativegate-stage__start"{if !$educativeGateStageCanRun} disabled{/if}>
					{if $educativeGateStageReport}{translate key="plugins.generic.educativeGate.stage.restart"}{else}{translate key="plugins.generic.educativeGate.stage.start"}{/if}
				</button>
			</li>
		</ul>
	</div>

	<div class="educativegate-body">
		<p class="educativegate-muted">{translate key="plugins.generic.educativeGate.stage.intro"}</p>
		{* The file the next check reads; a file that is only in a discussion is not read. *}
		<p class="educativegate-stage__next">{translate key="plugins.generic.educativeGate.stage.nextFile"} <strong class="educativegate-stage__next-name">{if $educativeGateStageNextFile}{$educativeGateStageNextFile|escape}{else}—{/if}</strong></p>
		{* Revised files the authors attached in a Submission stage discussion. *}
		{if $educativeGateStageFiles}
			<div class="educativegate-newfiles educativegate-stage__files">
				<strong>{translate key="plugins.generic.educativeGate.stage.files.title"}</strong>
				<ul class="educativegate-files">
					{foreach from=$educativeGateStageFiles item=f}
						<li class="educativegate-files__row" data-file="{$f.id|escape}">
							<span class="educativegate-files__info">
								<strong>{$f.name|escape}</strong>
								<span class="educativegate-meta">{if $f.by}{$f.by|escape} · {/if}{$f.date|escape}{if $f.discussion} · {$f.discussion|escape|truncate:60}{/if}</span>
							</span>
							<span class="educativegate-files__action">
								{if $f.moved}
									<span class="pkpBadge pkpBadge--isSuccess">{translate key="plugins.generic.educativeGate.stage.files.moved"}</span>
								{else}
									<button type="button" class="pkp_button educativegate-stage__move"{if !$educativeGateStageEditorAssigned} disabled{/if}>{translate key="plugins.generic.educativeGate.stage.files.move"}</button>
								{/if}
							</span>
						</li>
					{/foreach}
				</ul>
				<p class="educativegate-hint">{translate key="plugins.generic.educativeGate.stage.files.hint"}</p>
				<div class="educativegate-hint educativegate-stage__files-msg" aria-live="polite"></div>
			</div>
		{/if}
		{if $educativeGateStageReport}<p class="educativegate-muted educativegate-last educativegate-stage__last">{$educativeGateStageLast|escape}</p>{/if}
		<p class="educativegate-stage__deadline{if $educativeGateStageDeadline.late} educativegate-tone--fail{/if}"{if !$educativeGateStageDeadline} style="display:none"{/if}>{if $educativeGateStageDeadline}{$educativeGateStageDeadline.text|escape}{/if}</p>
		<p class="educativegate-note educativegate-stage__assign"{if $educativeGateStageEditorAssigned} style="display:none"{/if}>{translate key="plugins.generic.educativeGate.stage.assignFirst"}</p>
		<p class="educativegate-note educativegate-stage__notyours"{if !$educativeGateStageEditorAssigned || $educativeGateStageCanRun} style="display:none"{/if}>{translate key="plugins.generic.educativeGate.stage.notYourSubmission"}</p>
		{if $educativeGateStageFinal}{assign var="egPct" value=100}{else}{assign var="egPct" value=0}{/if}
		{* The progress and the steps stay hidden until the editor presses Start (shown at once when a saved report exists). *}
		<div class="educativegate-stage__process"{if !$educativeGateStageReport} style="display:none"{/if}>
		<div class="educativegate-progress educativegate-stage__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{$egPct}" aria-label="{translate key="plugins.generic.educativeGate.stage.progress"}">
			<div class="educativegate-progress__bar educativegate-stage__bar" style="width:{$egPct}%"></div>
		</div>
		<div class="educativegate-progress__label educativegate-stage__percent">{$egPct}%</div>
		</div>
	</div>

	<table class="educativegate-stage__process"{if !$educativeGateStageReport} style="display:none"{/if}>
		<thead>
			<tr>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.check"}</th>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.status"}</th>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.result"}</th>
			</tr>
		</thead>
		<tbody class="educativegate-stage__steps">
			{foreach from=$educativeGateStageSteps item=step}
				<tr class="gridRow" data-step="{$step.key|escape}">
					<td class="educativegate-col-name">{$step.label|escape}</td>
					<td class="educativegate-col-status">
						{if $step.status}
							<span class="educativegate-icon educativegate-stage__icon educativegate-tone--{$step.status|escape}">{$step.icon}</span><span class="educativegate-stage__badge">{if $step.statusLabel}<span class="{$step.badge}">{$step.statusLabel|escape}</span>{/if}</span>
						{else}
							<span class="educativegate-icon educativegate-stage__icon">○</span><span class="educativegate-stage__badge"><span class="pkpBadge">{translate key="plugins.generic.educativeGate.stage.waiting"}</span></span>
						{/if}
						{* A failed check the assigned editor may ignore (it then no longer affects the label). *}
						{if $step.ignorable && $educativeGateStageCanRun}<form method="post" class="educativegate-ignore" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignoreCheck" submissionId=$educativeGateStageSubmissionId}" onsubmit="return confirm(this.getAttribute('data-confirm'));" data-confirm="{translate|escape key="plugins.generic.educativeGate.action.ignoreCheck.confirm"}">{csrf}<input type="hidden" name="check" value="{$step.key|escape}"><button type="submit" class="pkp_button educativegate-ignore__button">{translate key="plugins.generic.educativeGate.action.ignoreCheck"}</button></form>{/if}
					</td>
					<td class="educativegate-stage__summary">{if $step.status}{if $step.items}<ul class="educativegate-items">{foreach from=$step.items item=it}<li class="educativegate-item" data-check="{$it.key|escape}"><span class="educativegate-item__head"><strong>{$it.name|escape}</strong> <span class="{$it.badge}">{$it.statusLabel|escape}</span></span>{if $it.issues}<ul class="educativegate-item__points">{foreach from=$it.issues item=point}<li>{$point|escape}</li>{/foreach}</ul>{elseif $it.text}<div class="educativegate-item__text">{$it.text|escape}</div>{/if}{if $it.ignorable && $educativeGateStageCanRun}<form method="post" class="educativegate-ignore" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignoreCheck" submissionId=$educativeGateStageSubmissionId}" onsubmit="return confirm(this.getAttribute('data-confirm'));" data-confirm="{translate|escape key="plugins.generic.educativeGate.action.ignoreCheck.confirm"}">{csrf}<input type="hidden" name="check" value="{$it.key|escape}"><button type="submit" class="pkp_button educativegate-ignore__button">{translate key="plugins.generic.educativeGate.action.ignoreCheck"}</button></form>{/if}{if $it.ignoredNote}<div class="educativegate-muted educativegate-ignored-note">{$it.ignoredNote|escape}{if $educativeGateStageCanRun} <form method="post" class="educativegate-ignore" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignoreCheck" submissionId=$educativeGateStageSubmissionId}">{csrf}<input type="hidden" name="check" value="{$it.key|escape}"><input type="hidden" name="undo" value="1"><button type="submit" class="pkp_button educativegate-ignore__button">{translate key="plugins.generic.educativeGate.action.unignoreCheck"}</button></form>{/if}</div>{/if}</li>{/foreach}</ul>{else}{$step.summary|escape}{/if}{/if}{if $step.ignoredNote}<div class="educativegate-muted educativegate-ignored-note">{$step.ignoredNote|escape}{if $educativeGateStageCanRun} <form method="post" class="educativegate-ignore" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignoreCheck" submissionId=$educativeGateStageSubmissionId}">{csrf}<input type="hidden" name="check" value="{$step.key|escape}"><input type="hidden" name="undo" value="1"><button type="submit" class="pkp_button educativegate-ignore__button">{translate key="plugins.generic.educativeGate.action.unignoreCheck"}</button></form>{/if}</div>{/if}</td>
				</tr>
			{/foreach}
		</tbody>
	</table>

	{* Copied by the script next to the failed rows of a run that just finished. *}
	{if $educativeGateStageCanRun}<div class="educativegate-stage__ignore-template" style="display:none"><form method="post" class="educativegate-ignore" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignoreCheck" submissionId=$educativeGateStageSubmissionId}" onsubmit="return confirm(this.getAttribute('data-confirm'));" data-confirm="{translate|escape key="plugins.generic.educativeGate.action.ignoreCheck.confirm"}">{csrf}<input type="hidden" name="check" value=""><button type="submit" class="pkp_button educativegate-ignore__button">{translate key="plugins.generic.educativeGate.action.ignoreCheck"}</button></form></div>{/if}

	<div class="footer">
		{if $educativeGateStageFinal}
			<div class="educativegate-result educativegate-tone-border--{$educativeGateStageFinal.status|escape} educativegate-stage__result" aria-live="polite" style="display:block">
				<span class="{$educativeGateStageFinal.badge}">{$educativeGateStageFinal.statusLabel|escape}</span>
				{$educativeGateStageFinal.summary|escape}
				<a href="#" class="educativegate-stage__open">{translate key="plugins.generic.educativeGate.stage.openReport"}</a>
				{if $educativeGateStageFinal.comparison}<div class="educativegate-stage__compare">{$educativeGateStageFinal.comparison|escape}</div>{/if}
			</div>
		{else}
			<div class="educativegate-result educativegate-stage__result" aria-live="polite" style="display:none"></div>
		{/if}

		{* Perlu Revisi: e-mail the author what to fix. *}
		<div class="educativegate-next educativegate-stage__email"{if !$educativeGateStageReport || $educativeGateStageReport.status != 'revise'} style="display:none"{/if}>
			<div class="educativegate-next__head">
				<span class="educativegate-next__title">
					{translate key="plugins.generic.educativeGate.stage.email.title"}
					<span class="educativegate-meta educativegate-stage__email-state">{if $educativeGateStageEmailed}{translate key="plugins.generic.educativeGate.stage.email.sentAt" date=$educativeGateStageEmailed|escape}{else}{translate key="plugins.generic.educativeGate.stage.email.notSent"}{/if}</span>
				</span>
				<button type="button" class="pkp_button educativegate-stage__email-open"{if !$educativeGateStageEditorAssigned} disabled{/if}>{translate key="plugins.generic.educativeGate.stage.email.open"}</button>
			</div>
			<form class="educativegate-email-form educativegate-stage__email-form" style="display:none" onsubmit="return false;">
				<label>{translate key="plugins.generic.educativeGate.stage.email.from"}</label>
				<div class="educativegate-stage__email-from"></div>
				<label>{translate key="plugins.generic.educativeGate.stage.email.to"}</label>
				<div class="educativegate-stage__email-to"></div>
				<label for="{$egId}-subject">{translate key="plugins.generic.educativeGate.settings.emailSubject"}</label>
				<input type="text" id="{$egId}-subject" class="educativegate-stage__email-subject">
				<label for="{$egId}-body">{translate key="plugins.generic.educativeGate.settings.emailBody"}</label>
				<textarea id="{$egId}-body" class="educativegate-stage__email-body"></textarea>
				<div class="educativegate-actions">
					<button type="button" class="pkp_button pkp_button_primary educativegate-stage__email-send">{translate key="plugins.generic.educativeGate.stage.email.send"}</button>
					<button type="button" class="pkp_button educativegate-stage__email-cancel">{translate key="common.cancel"}</button>
				</div>
			</form>
			<div class="educativegate-hint educativegate-stage__email-msg" aria-live="polite"></div>
		</div>

		{* Tidak Memenuhi Syarat: decline with the EducativeGate message. *}
		<div class="educativegate-next educativegate-stage__decline"{if !$educativeGateStageCanDecide || !$educativeGateStageReport || $educativeGateStageReport.status != 'fail' || !$educativeGateStageDeclineOn} style="display:none"{/if}>
			<button type="button" class="pkp_button educativegate-button--danger educativegate-stage__decline-open">{translate key="plugins.generic.educativeGate.stage.decline.button"}</button>
			<p class="educativegate-hint">{translate key="plugins.generic.educativeGate.stage.decline.hint"}</p>
			<div class="educativegate-hint educativegate-stage__decline-msg" aria-live="polite"></div>
		</div>

		{* Perlu Revisi / Tidak Memenuhi Syarat: ask for a revised file in a discussion. *}
		<div class="educativegate-next educativegate-stage__discuss"{if !$educativeGateStageCanDecide || !$educativeGateStageReport || $educativeGateStageReport.status == 'pass'} style="display:none"{/if}>
			{* A PDF (or other unreadable format): the same revision button asks for the .docx. *}
			<button type="button" class="pkp_button educativegate-stage__discuss-open" data-label="{translate|escape key="plugins.generic.educativeGate.stage.discuss.button"}" data-label-docx="{translate|escape key="plugins.generic.educativeGate.stage.discuss.docxButton"}">{if $educativeGateStageNeedsDocx}{translate key="plugins.generic.educativeGate.stage.discuss.docxButton"}{else}{translate key="plugins.generic.educativeGate.stage.discuss.button"}{/if}</button>
			<p class="educativegate-hint educativegate-stage__discuss-hint" data-hint="{translate|escape key="plugins.generic.educativeGate.stage.discuss.hint"}" data-hint-docx="{translate|escape key="plugins.generic.educativeGate.stage.discuss.docxHint"}">{if $educativeGateStageNeedsDocx}{translate key="plugins.generic.educativeGate.stage.discuss.docxHint"}{else}{translate key="plugins.generic.educativeGate.stage.discuss.hint"}{/if}</p>
			<div class="educativegate-hint educativegate-stage__discuss-msg" aria-live="polite"></div>
		</div>

		{* Lolos: on to review. *}
		<div class="educativegate-next educativegate-stage__review"{if !$educativeGateStageCanDecide || !$educativeGateStageReport || $educativeGateStageReport.status != 'pass'} style="display:none"{/if}>
			<button type="button" class="pkp_button pkp_button_primary educativegate-stage__review-open">{translate key="plugins.generic.educativeGate.stage.review.button"}</button>
			<p class="educativegate-hint">{translate key="plugins.generic.educativeGate.stage.review.hint"}</p>
			<div class="educativegate-hint educativegate-stage__review-msg" aria-live="polite"></div>
		</div>
	</div>
</div>

<script>
(function ($) {ldelim}
	var root = $('#{$egId}');
	if (!root.length || root.data('educativegateReady')) {ldelim} return; {rdelim}
	root.data('educativegateReady', true);

	var url = {$educativeGateStageRunUrl};
	var token = {csrf type="json"};
	var submissionId = {$educativeGateStageSubmissionId};
	// OJS badge classes per status (pkpBadge; orange = OJS review-stage colour).
	var badges = {ldelim} pass: 'pkpBadge pkpBadge--isSuccess', revise: 'pkpBadge educativegate-badge--revise', manual: 'pkpBadge educativegate-badge--revise', fail: 'pkpBadge pkpBadge--isWarnable', info: 'pkpBadge', skipped: 'pkpBadge', ignored: 'pkpBadge' {rdelim};
	var icons = {ldelim} pass: '✓', revise: '!', manual: '!', fail: '✕', info: 'i', skipped: '–', ignored: '–' {rdelim};
	var text = {$educativeGateStageText};
	var items = root.find('.educativegate-stage__steps tr');
	var steps = items.map(function () {ldelim} return $(this).data('step'); {rdelim}).get();
	var button = root.find('.educativegate-stage__start');
	// What the panel offers depends on the latest result and on the stage
	// (editor assigned, still undecided). OJS refreshes only the sidebar when an
	// editor is assigned, so the panel asks the server again when it changes.
	var state = {$educativeGateStageState};
	var running = false;
	function applyState() {ldelim}
		button.prop('disabled', running || !state.canRun);
		root.find('.educativegate-stage__assign').toggle(!state.editorAssigned);
		root.find('.educativegate-stage__notyours').toggle(state.editorAssigned && !state.canRun);
		root.find('.educativegate-stage__email-open').prop('disabled', !state.editorAssigned);
		root.find('.educativegate-stage__email').toggle(state.status === 'revise');
		root.find('.educativegate-stage__decline').toggle(state.canDecide && state.status === 'fail' && state.declineOn);
		root.find('.educativegate-stage__review').toggle(state.canDecide && state.status === 'pass');
		root.find('.educativegate-stage__discuss').toggle(state.canDecide && (state.status === 'revise' || state.status === 'fail'));
	{rdelim}
	var refreshTimer = null;
	function refreshState() {ldelim}
		$.ajax({ldelim} url: state.stateUrl, type: 'GET', dataType: 'json', data: {ldelim} submissionId: submissionId {rdelim} {rdelim})
			.done(function (r) {ldelim}
				if (r && r.status && r.content) {ldelim}
					// Nothing runs by itself: the assigned editor presses Start.
					state.editorAssigned = !!r.content.editorAssigned;
					state.canRun = !!r.content.canRun;
					state.canDecide = !!r.content.canDecide;
					applyState();
				{rdelim}
			{rdelim});
	{rdelim}
	var sidebar = root.closest('.pkp_workflow_content').siblings('.pkp_workflow_sidebar').get(0);
	if (sidebar && window.MutationObserver) {ldelim}
		new MutationObserver(function () {ldelim}
			clearTimeout(refreshTimer);
			refreshTimer = setTimeout(refreshState, 600);
		{rdelim}).observe(sidebar, {ldelim} childList: true, subtree: true {rdelim});
	{rdelim}

	function esc(s) {ldelim}
		return $('<div>').text(s == null ? '' : String(s)).html();
	{rdelim}
	function setProgress(done) {ldelim}
		var pct = Math.round(done * 100 / steps.length);
		root.find('.educativegate-stage__bar').css('width', pct + '%');
		root.find('.educativegate-stage__track').attr('aria-valuenow', pct);
		root.find('.educativegate-stage__percent').text(pct + '%');
	{rdelim}
	function badge(status, label) {ldelim}
		return '<span class="' + (badges[status] || 'pkpBadge') + '">' + esc(label) + '</span>';
	{rdelim}
	function mark(i, data) {ldelim}
		var row = items.eq(i);
		row.find('.educativegate-stage__icon').attr('class', 'educativegate-icon educativegate-stage__icon educativegate-tone--' + data.status).text(icons[data.status] || '•');
		row.find('.educativegate-stage__badge').html(data.statusLabel ? badge(data.status, data.statusLabel) : '');
		var cell = row.find('.educativegate-stage__summary');
		if (data.items && data.items.length) {ldelim}
			// One item per additional check: name and status, then one line per point.
			cell.html('<ul class="educativegate-items">' + $.map(data.items, function (it) {ldelim}
				var body = it.issues && it.issues.length
					? '<ul class="educativegate-item__points">' + $.map(it.issues, function (p) {ldelim} return '<li>' + esc(p) + '</li>'; {rdelim}).join('') + '</ul>'
					: (it.text ? '<div class="educativegate-item__text">' + esc(it.text) + '</div>' : '');
				var note = it.ignoredNote ? '<div class="educativegate-muted educativegate-ignored-note">' + esc(it.ignoredNote) + '</div>' : '';
				return '<li class="educativegate-item" data-check="' + esc(it.key) + '"><span class="educativegate-item__head"><strong>' + esc(it.name) + '</strong> '
					+ badge(it.status, it.statusLabel) + '</span>' + body + note + '</li>';
			{rdelim}).join('') + '</ul>');
		{rdelim} else {ldelim}
			cell.text(data.summary || '');
		{rdelim}
	{rdelim}
	function fail(i, message) {ldelim}
		mark(i, {ldelim} status: 'fail', summary: message || text.error {rdelim});
		root.find('.educativegate-stage__bar').addClass('is-failed');
		running = false;
		button.prop('disabled', !state.canRun).text(text.restart);
	{rdelim}
	var emailUrl = {$educativeGateStageEmailUrl};
	var email = root.find('.educativegate-stage__email');
	function emailCall(data) {ldelim}
		return $.ajax({ldelim} url: emailUrl, type: 'POST', dataType: 'json', data: $.extend({ldelim} csrfToken: token, submissionId: submissionId {rdelim}, data) {rdelim});
	{rdelim}
	email.on('click', '.educativegate-stage__email-open', function () {ldelim}
		var msg = email.find('.educativegate-stage__email-msg').text(text.emailLoading);
		emailCall({ldelim} action: 'preview' {rdelim}).done(function (r) {ldelim}
			if (!r || !r.status) {ldelim} msg.text((r && r.content) || text.error); return; {rdelim}
			msg.text('');
			email.find('.educativegate-stage__email-from').text(r.content.from);
			email.find('.educativegate-stage__email-to').text(r.content.to);
			email.find('.educativegate-stage__email-subject').val(r.content.subject);
			email.find('.educativegate-stage__email-body').val(r.content.body);
			email.find('.educativegate-stage__email-form').show();
		{rdelim}).fail(function () {ldelim} msg.text(text.error); {rdelim});
	{rdelim});
	email.on('click', '.educativegate-stage__email-cancel', function () {ldelim}
		email.find('.educativegate-stage__email-form').hide();
	{rdelim});
	email.on('click', '.educativegate-stage__email-send', function () {ldelim}
		var btn = $(this).prop('disabled', true);
		var msg = email.find('.educativegate-stage__email-msg').text(text.emailLoading);
		emailCall({ldelim}
			action: 'send',
			subject: email.find('.educativegate-stage__email-subject').val(),
			body: email.find('.educativegate-stage__email-body').val()
		{rdelim}).done(function (r) {ldelim}
			btn.prop('disabled', false);
			if (!r || !r.status) {ldelim} msg.text((r && r.content) || text.emailFailed); return; {rdelim}
			email.find('.educativegate-stage__email-form').hide();
			email.find('.educativegate-stage__email-state').text(text.emailSent + ' ' + r.content.sentAt);
			msg.text(text.emailSent + ' ' + r.content.sentAt);
			root.find('.educativegate-stage__deadline').removeClass('educativegate-tone--fail').text(r.content.deadline || '').toggle(!!r.content.deadline);
		{rdelim}).fail(function () {ldelim} btn.prop('disabled', false); msg.text(text.emailFailed); {rdelim});
	{rdelim});

	// Click one of OJS's own decision buttons in the sidebar (its id starts
	// with "<name>-button-" or contains "-<name>-button-").
	function openDecision(name, msg) {ldelim}
		var selector = '[id^="' + name + '-button-"], [id*="-' + name + '-button-"]';
		var target = $(selector).filter(':visible').first();
		if (!target.length) {ldelim}
			target = $(selector).first();
		{rdelim}
		if (target.length) {ldelim}
			msg.text('');
			target.trigger('click');
		{rdelim} else {ldelim}
			msg.text(text.declineMissing);
		{rdelim}
	{rdelim}
	root.on('click', '.educativegate-stage__decline-open', function () {ldelim}
		openDecision('decline', root.find('.educativegate-stage__decline-msg'));
	{rdelim});
	root.on('click', '.educativegate-stage__review-open', function () {ldelim}
		openDecision('externalReview', root.find('.educativegate-stage__review-msg'));
	{rdelim});

	// Ask for a revised file in a discussion: the server remembers the request,
	// then OJS's own "Add discussion" (Pre-Review Discussions) opens with the
	// EducativeGate reasons and the authors ticked.
	var discussUrl = {$educativeGateStageDiscussUrl};
	root.on('click', '.educativegate-stage__discuss-open', function () {ldelim}
		var btn = $(this).prop('disabled', true);
		var msg = root.find('.educativegate-stage__discuss-msg').text('');
		$.ajax({ldelim} url: discussUrl, type: 'POST', dataType: 'json', data: {ldelim} csrfToken: token, submissionId: submissionId {rdelim} {rdelim})
			.done(function (r) {ldelim}
				btn.prop('disabled', false);
				if (!r || !r.status) {ldelim} msg.text((r && r.content) || text.error); return; {rdelim}
				var scope = root.closest('.pkp_workflow_content');
				if (!scope.length) {ldelim} scope = $(document); {rdelim}
				var target = scope.find('[id*="-addQuery-button-"]').filter(':visible').first();
				if (!target.length) {ldelim}
					target = scope.find('[id*="-addQuery-button-"]').first();
				{rdelim}
				if (target.length) {ldelim}
					target.trigger('click');
				{rdelim} else {ldelim}
					msg.text(text.discussMissing);
				{rdelim}
			{rdelim})
			.fail(function () {ldelim} btn.prop('disabled', false); msg.text(text.error); {rdelim});
	{rdelim});

	// Move a revised discussion file to Submission Files. EducativeGate does not run:
	// the editor presses "Run EducativeGate again" when ready.
	var moveUrl = {$educativeGateStageMoveUrl};
	root.on('click', '.educativegate-stage__move', function () {ldelim}
		var btn = $(this).prop('disabled', true);
		var row = btn.closest('.educativegate-files__row');
		var msg = root.find('.educativegate-stage__files-msg').text(text.moving);
		$.ajax({ldelim} url: moveUrl, type: 'POST', dataType: 'json', data: {ldelim} csrfToken: token, submissionId: submissionId, submissionFileId: row.data('file') {rdelim} {rdelim})
			.done(function (r) {ldelim}
				if (!r || !r.status) {ldelim} btn.prop('disabled', false); msg.text((r && r.content) || text.error); return; {rdelim}
				row.find('.educativegate-files__action').html('<span class="pkpBadge pkpBadge--isSuccess">' + esc(text.movedState) + '</span>');
				msg.text(text.moved);
				if (r.content && r.content.nextFile) {ldelim} root.find('.educativegate-stage__next-name').text(r.content.nextFile); {rdelim}
				button.addClass('pkp_button_primary');
				// Refresh OJS's Submission Files grid on this page.
				var scope = root.closest('.pkp_workflow_content');
				(scope.length ? scope : $(document)).find('#submissionFilesGridDiv .pkp_controllers_grid').trigger('dataChanged');
			{rdelim})
			.fail(function () {ldelim} btn.prop('disabled', false); msg.text(text.error); {rdelim});
	{rdelim});

	function finish(data) {ldelim}
		// Next steps per result: revise -> e-mail or discussion, fail -> decline or discussion, pass -> review.
		running = false;
		state.status = data.status;
		var discussBtn = root.find('.educativegate-stage__discuss-open');
		var discussHint = root.find('.educativegate-stage__discuss-hint');
		discussBtn.text(discussBtn.data(data.needsDocx ? 'label-docx' : 'label'));
		discussHint.text(discussHint.data(data.needsDocx ? 'hint-docx' : 'hint'));
		// Checks of this run that hold the label back: offer "Ignore" next to them
		// (in the row of a main check, or in its item under Additional checks).
		root.find('.educativegate-stage__steps .educativegate-ignore').remove();
		$.each(data.ignorable || [], function (n, key) {ldelim}
			var form = root.find('.educativegate-stage__ignore-template form').first().clone();
			form.find('input[name=check]').val(key);
			var target = root.find('.educativegate-stage__steps tr[data-step="' + key + '"] .educativegate-col-status');
			if (!target.length) {ldelim}
				target = root.find('.educativegate-stage__steps li[data-check="' + key + '"]');
			{rdelim}
			target.first().append(form);
		{rdelim});
		if (data.status === 'revise') {ldelim}
			email.find('.educativegate-stage__email-state').text('');
		{rdelim}
		applyState();
		root.find('.educativegate-stage__result')
			.attr('class', 'educativegate-result educativegate-stage__result educativegate-tone-border--' + data.status)
			.html(badge(data.status, data.statusLabel) + ' ' + esc(data.summary)
				+ ' <a href="#" class="educativegate-stage__open">' + esc(text.openReport) + '</a>'
				+ (data.comparison ? '<div class="educativegate-stage__compare">' + esc(data.comparison) + '</div>' : ''))
			.show();
		button.prop('disabled', !state.canRun).text(text.restart).removeClass('pkp_button_primary');
	{rdelim}
	function run(i) {ldelim}
		var li = items.eq(i);
		li.find('.educativegate-stage__icon').attr('class', 'educativegate-icon educativegate-stage__icon').html('<span class="pkp_spinner"></span>');
		li.find('.educativegate-stage__badge').html('');
		li.find('.educativegate-stage__summary').text(text.running);
		$.ajax({ldelim}
			url: url,
			type: 'POST',
			dataType: 'json',
			data: {ldelim} csrfToken: token, submissionId: submissionId, step: steps[i] {rdelim}
		{rdelim}).done(function (r) {ldelim}
			if (!r || !r.status) {ldelim}
				fail(i, r && r.content);
				return;
			{rdelim}
			mark(i, r.content);
			setProgress(i + 1);
			if (i + 1 < steps.length) {ldelim}
				run(i + 1);
			{rdelim} else {ldelim}
				finish(r.content);
			{rdelim}
		{rdelim}).fail(function () {ldelim}
			fail(i);
		{rdelim});
	{rdelim}

	button.on('click', function () {ldelim}
		running = true;
		button.prop('disabled', true);
		root.find('.educativegate-stage__process').show();
		root.find('.educativegate-stage__steps .educativegate-ignore, .educativegate-stage__steps .educativegate-ignored-note').remove();
		root.find('.educativegate-stage__bar').removeClass('is-failed');
		root.find('.educativegate-stage__result').hide().empty();
		items.each(function () {ldelim}
			$(this).find('.educativegate-stage__icon').attr('class', 'educativegate-icon educativegate-stage__icon').text('○');
			$(this).find('.educativegate-stage__badge').html(badge('skipped', text.waiting));
			$(this).find('.educativegate-stage__summary').text('');
		{rdelim});
		setProgress(0);
		run(0);
	{rdelim});

	root.on('click', '.educativegate-stage__open', function (e) {ldelim}
		e.preventDefault();
		// The EducativeGate tab was rendered with the page: reload it to show the new report.
		window.location.hash = 'educativegate';
		window.location.reload();
	{rdelim});
{rdelim})(jQuery);
</script>
