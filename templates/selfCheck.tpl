{**
 * templates/selfCheck.tpl
 *
 * "Check my manuscript" on the last step of the submission wizard. The author
 * sees what EducativeGate finds before pressing Finish Submission. Advice only.
 *}
<div class="pkp_controllers_grid educativegate-grid educativegate-self" id="{$educativeGateSelfId|escape}">
	<div class="header">
		<h4>{translate key="plugins.generic.educativeGate.self.title"}</h4>
		<ul class="actions">
			<li><button type="button" class="pkp_button educativegate-self__run">{translate key="plugins.generic.educativeGate.self.run"}</button></li>
		</ul>
	</div>
	<div class="educativegate-body">
		<p class="educativegate-muted">{translate key="plugins.generic.educativeGate.self.intro"}</p>
		<p class="educativegate-self__status" aria-live="polite"></p>
		<div class="educativegate-result educativegate-self__result" style="display:none"></div>
	</div>
	<table class="educativegate-self__table" style="display:none">
		<thead>
			<tr>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.check"}</th>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.status"}</th>
				<th scope="col">{translate key="plugins.generic.educativeGate.self.whatToDo"}</th>
			</tr>
		</thead>
		<tbody class="educativegate-self__rows"></tbody>
	</table>
	<div class="footer">
		<p class="educativegate-muted">{translate key="plugins.generic.educativeGate.self.howToFix"}</p>
	</div>
</div>
<script>
(function ($) {ldelim}
	var root = $('#{$educativeGateSelfId|escape:"javascript"}');
	if (!root.length || root.data('educativegateReady')) {ldelim} return; {rdelim}
	root.data('educativegateReady', true);
	var url = {$educativeGateSelfUrl};
	var token = {csrf type="json"};
	var submissionId = {$educativeGateSelfSubmissionId|escape};
	var text = {$educativeGateSelfText};
	var button = root.find('.educativegate-self__run');
	var status = root.find('.educativegate-self__status');

	function esc(s) {ldelim}
		return $('<div>').text(s == null ? '' : String(s)).html();
	{rdelim}
	function show(data) {ldelim}
		root.find('.educativegate-self__result')
			.attr('class', 'educativegate-result educativegate-self__result educativegate-tone-border--' + esc(data.status))
			.html('<span class="' + esc(data.badge) + '">' + esc(data.statusLabel) + '</span> ' + esc(data.summary))
			.show();
		var rows = $.map(data.rows || [], function (r) {ldelim}
			return '<tr class="gridRow">'
				+ '<td class="educativegate-col-name">' + esc(r.name) + '</td>'
				+ '<td class="educativegate-col-status"><span class="educativegate-icon educativegate-tone--' + esc(r.status) + '">' + esc(r.icon) + '</span>'
				+ '<span class="' + esc(r.badge) + '">' + esc(r.statusLabel) + '</span></td>'
				+ '<td>' + esc(r.summary) + (r.advice ? '<div class="educativegate-advice">' + esc(r.advice) + '</div>' : '') + '</td>'
				+ '</tr>';
		{rdelim});
		root.find('.educativegate-self__rows').html(rows.join(''));
		root.find('.educativegate-self__table').show();
	{rdelim}
	function run() {ldelim}
		button.prop('disabled', true);
		status.html('<span class="pkp_spinner"></span> ' + esc(text.running));
		$.ajax({ldelim} url: url, type: 'POST', dataType: 'json', data: {ldelim} csrfToken: token, submissionId: submissionId {rdelim} {rdelim})
			.done(function (r) {ldelim}
				if (!r || !r.status) {ldelim}
					status.text((r && r.content) || text.error);
					return;
				{rdelim}
				status.text('');
				show(r.content);
			{rdelim})
			.fail(function () {ldelim} status.text(text.error); {rdelim})
			.always(function () {ldelim} button.prop('disabled', false).text(text.again); {rdelim});
	{rdelim}
	button.on('click', run);
	// Check right away: the author sees the result before Finish Submission.
	run();
{rdelim})(jQuery);
</script>
