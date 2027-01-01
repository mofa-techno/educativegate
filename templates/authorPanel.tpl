{**
 * templates/authorPanel.tpl
 *
 * Read-only EducativeGate result on the author's dashboard (Submission stage),
 * laid out like an OJS 3.3 grid. Shown only after the editor has e-mailed
 * this result to the author.
 *}
<div class="pkp_controllers_grid educativegate-grid educativegate-author" id="educativegateAuthorPanel">
	<div class="header">
		<h4>{translate key="plugins.generic.educativeGate.author.title"}</h4>
		<span class="educativegate-meta">{translate key="plugins.generic.educativeGate.author.sent" date=$educativeGateAuthorDate|escape}</span>
	</div>
	<div class="educativegate-body">
		<div class="educativegate-result educativegate-tone-border--{$educativeGateAuthorStatus|escape}">
			<span class="{$educativeGateAuthorBadge}">{$educativeGateAuthorStatusLabel|escape}</span>
			{translate key="plugins.generic.educativeGate.author.result.`$educativeGateAuthorStatus`"}
		</div>
	{if $educativeGateAuthorDeadline}<p class="educativegate-stage__deadline{if $educativeGateAuthorDeadline.late} educativegate-tone--fail{/if}">{$educativeGateAuthorDeadline.text|escape}</p>{/if}
	</div>
	<table>
		<thead>
			<tr>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.check"}</th>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.status"}</th>
				<th scope="col">{translate key="plugins.generic.educativeGate.report.result"}</th>
			</tr>
		</thead>
		<tbody>
			{foreach from=$educativeGateAuthorRows item=row}
				<tr class="gridRow">
					<td class="educativegate-col-name">{$row.name|escape}</td>
					<td class="educativegate-col-status"><span class="educativegate-icon educativegate-tone--{$row.status|escape}">{$row.icon}</span><span class="{$row.badge}">{$row.statusLabel|escape}</span></td>
					<td>
						{$row.summary|escape}
						{if $row.advice}<div class="educativegate-advice">{$row.advice|escape}</div>{/if}
					</td>
				</tr>
			{/foreach}
		</tbody>
	</table>
	<div class="footer">
		<p class="educativegate-muted">{translate key="plugins.generic.educativeGate.author.note"}</p>
	</div>
</div>
