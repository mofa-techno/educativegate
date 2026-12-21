{**
 * templates/workflowTab.tpl
 *
 * "EducativeGate Report" tab on the submission workflow page, laid out like OJS 3.3
 * grids (pkp_controllers_grid) with pkpBadge status labels.
 *}
{assign var="egBadges" value=['pass'=>'pkpBadge pkpBadge--isSuccess','revise'=>'pkpBadge educativegate-badge--revise','manual'=>'pkpBadge educativegate-badge--revise','fail'=>'pkpBadge pkpBadge--isWarnable','info'=>'pkpBadge','skipped'=>'pkpBadge','ignored'=>'pkpBadge']}
{if $educativeGateReport}
	{assign var="egOverall" value=$educativeGateReport.status}
	{capture assign="egTabLabel"}EducativeGate · {translate key="plugins.generic.educativeGate.status.`$egOverall`"}{/capture}
{else}
	{capture assign="egTabLabel"}EducativeGate{/capture}
{/if}
<tab id="educativegate" label="{$egTabLabel|escape}">
	<div class="educativegateReport" v-pre>
		<div class="pkp_controllers_grid educativegate-grid">
			<div class="header">
				<h4>{translate key="plugins.generic.educativeGate.report.title"}{if $educativeGateVersion}<span class="educativegate-version">v{$educativeGateVersion|escape}</span>{/if}</h4>
				<ul class="actions">
					{if $educativeGateCanRun}
					<li>
						<form method="post" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="recheck" submissionId=$educativeGateSubmissionId}">
							{csrf}
							<button type="submit" class="pkp_button">{translate key="plugins.generic.educativeGate.action.recheck"}</button>
						</form>
					</li>
					{/if}
					{if $educativeGateReport && $educativeGateReport.status != 'pass'}
						{if $educativeGateReport.status == 'revise'}
							{capture assign="egConfirm"}{translate key="plugins.generic.educativeGate.action.sendEmail.confirm"}{/capture}
							<li>
								<form method="post" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="sendEmail" submissionId=$educativeGateSubmissionId}" onsubmit="return confirm('{$egConfirm|escape:"javascript"|escape}');">
									{csrf}
									<button type="submit" class="pkp_button">{translate key="plugins.generic.educativeGate.action.sendEmail"}</button>
								</form>
							</li>
						{/if}
						<li>
							<form method="post" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignore" submissionId=$educativeGateSubmissionId}">
								{csrf}
								<button type="submit" class="pkp_button">{translate key="plugins.generic.educativeGate.action.ignore"}</button>
							</form>
						</li>
					{/if}
				</ul>
			</div>

			<div class="educativegate-body">
				<p class="educativegate-muted">{translate key="plugins.generic.educativeGate.report.recommendationOnly"}</p>
				{if $educativeGateNewFiles}<div class="educativegate-newfiles"><strong>{translate key="plugins.generic.educativeGate.newFiles.title"}</strong><ul>{foreach from=$educativeGateNewFiles item=nf}<li>{$nf.name|escape} · {translate key="plugins.generic.educativeGate.newFiles.where.`$nf.where`"} · {$nf.date|escape}</li>{/foreach}</ul><span>{translate key="plugins.generic.educativeGate.newFiles.hint"}</span></div>{/if}
				{if !$educativeGateEditorAssigned}
					<p class="educativegate-note">{translate key="plugins.generic.educativeGate.stage.assignFirst"}</p>
				{elseif !$educativeGateCanRun}
					<p class="educativegate-note">{translate key="plugins.generic.educativeGate.stage.notYourSubmission"}</p>
				{/if}
				{if !$educativeGateReport}
					<p>{translate key="plugins.generic.educativeGate.report.none"}</p>
				{else}
					<div class="educativegate-result educativegate-tone-border--{$egOverall|escape}">
						<span class="{$egBadges[$egOverall]}">{translate key="plugins.generic.educativeGate.status.`$egOverall`"}</span>
						{translate key="plugins.generic.educativeGate.report.checkedAt" date=$educativeGateReport.date_created|escape}
						· {translate key="plugins.generic.educativeGate.trigger.`$educativeGateReport.trigger_name`"}
						{if $educativeGateReport.details.file} · {translate key="plugins.generic.educativeGate.report.file"}: {$educativeGateReport.details.file|escape}{/if}
						{if $educativeGateReport.editor_action}
							· <em>{translate key="plugins.generic.educativeGate.editorAction.`$educativeGateReport.editor_action`"}</em>
						{/if}
					</div>
				{/if}
				{if $educativeGateSelfChecks}
					<p class="educativegate-muted educativegate-selfinfo">{translate key="plugins.generic.educativeGate.self.editorInfo" count=$educativeGateSelfChecks.count date=$educativeGateSelfChecks.date|escape} <span class="{$educativeGateSelfChecks.badge}">{$educativeGateSelfChecks.statusLabel|escape}</span></p>
				{/if}
			</div>

			{if $educativeGateComparison}
				<div class="educativegate-body educativegate-compare">
					<h5 class="educativegate-compare__title">{translate key="plugins.generic.educativeGate.compare.title"}</h5>
					<p>{$educativeGateComparison.summary|escape}{if $educativeGateComparison.previousFile && $educativeGateReport.details.file && $educativeGateComparison.previousFile != $educativeGateReport.details.file} {translate key="plugins.generic.educativeGate.compare.files" before=$educativeGateComparison.previousFile|escape after=$educativeGateReport.details.file|escape}{/if}</p>
				</div>
				{if $educativeGateComparison.rows}
					<table class="educativegate-compare__table">
						<thead>
							<tr>
								<th scope="col">{translate key="plugins.generic.educativeGate.report.check"}</th>
								<th scope="col">{translate key="plugins.generic.educativeGate.compare.before"}</th>
								<th scope="col">{translate key="plugins.generic.educativeGate.compare.after"}</th>
								<th scope="col">{translate key="plugins.generic.educativeGate.compare.change"}</th>
							</tr>
						</thead>
						<tbody>
							{foreach from=$educativeGateComparison.rows item=r}
								<tr class="gridRow">
									<td class="educativegate-col-name">{$r.name|escape}</td>
									<td>{if $r.beforeBadge}<span class="{$r.beforeBadge}">{$r.beforeLabel|escape}</span>{else}—{/if}</td>
									<td><span class="{$r.afterBadge}">{$r.afterLabel|escape}</span></td>
									<td class="educativegate-change educativegate-change--{$r.change|escape}{if $r.open} is-open{/if}">{$r.changeLabel|escape}</td>
								</tr>
							{/foreach}
						</tbody>
					</table>
				{/if}
			{/if}

			{if $educativeGateReport}
				{if $educativeGateComparison}
					<div class="educativegate-body educativegate-compare"><h5 class="educativegate-compare__title">{translate key="plugins.generic.educativeGate.report.details"}</h5></div>
				{/if}
				<table>
					<thead>
						<tr>
							<th scope="col">{translate key="plugins.generic.educativeGate.report.check"}</th>
							<th scope="col">{translate key="plugins.generic.educativeGate.report.status"}</th>
							<th scope="col">{translate key="plugins.generic.educativeGate.report.result"}</th>
						</tr>
					</thead>
					<tbody>
					{foreach from=$educativeGateChecks item=c}
						<tr class="gridRow">
							<td class="educativegate-col-name">
								{$c.name|escape}
								{if !$c.core}<span class="educativegate-muted educativegate-small">{if $c.affectsDecision}{translate key="plugins.generic.educativeGate.report.optionalAffects"}{else}{translate key="plugins.generic.educativeGate.report.optionalInfo"}{/if}</span>{/if}
							</td>
							<td class="educativegate-col-status">
								<span class="{$egBadges[$c.status]|default:'pkpBadge'}">{$c.statusLabel|escape}</span>
								{if $c.ignorable && $educativeGateCanRun}<form method="post" class="educativegate-ignore" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignoreCheck" submissionId=$educativeGateSubmissionId}" onsubmit="return confirm(this.getAttribute('data-confirm'));" data-confirm="{translate|escape key="plugins.generic.educativeGate.action.ignoreCheck.confirm"}">{csrf}<input type="hidden" name="check" value="{$c.key|escape}"><button type="submit" class="pkp_button educativegate-ignore__button">{translate key="plugins.generic.educativeGate.action.ignoreCheck"}</button></form>{/if}
							</td>
							<td>
								{$c.summary|escape}
								{if $c.ignoredNote}<div class="educativegate-muted educativegate-ignored-note">{$c.ignoredNote|escape}{if $educativeGateCanRun} <form method="post" class="educativegate-ignore" action="{url router=$smarty.const.ROUTE_PAGE page="educativegate" op="ignoreCheck" submissionId=$educativeGateSubmissionId}">{csrf}<input type="hidden" name="check" value="{$c.key|escape}"><input type="hidden" name="undo" value="1"><button type="submit" class="pkp_button educativegate-ignore__button">{translate key="plugins.generic.educativeGate.action.unignoreCheck"}</button></form>{/if}</div>{/if}
								{if $c.issues}
									<ul>{foreach from=$c.issues item=issue}<li>{$issue|escape}</li>{/foreach}</ul>
								{/if}

								{if $c.key == 'language'}
									{if $c.details.indonesianAbstract}
										<p class="educativegate-tone--revise">{translate key="plugins.generic.educativeGate.report.indonesianAbstract" paragraph=$c.details.indonesianAbstract.paragraph}<br><q>{$c.details.indonesianAbstract.excerpt|escape|truncate:200}</q></p>
									{/if}
									{if !$c.details.bodyChecked}<p class="educativegate-muted">{translate key="plugins.generic.educativeGate.report.metadataOnly"}</p>{/if}
									{if $c.details.nonEnglishSamples}
										<details><summary>{translate key="plugins.generic.educativeGate.report.nonEnglish" count=$c.details.nonEnglishSamples|@count}</summary>
											<ul>{foreach from=$c.details.nonEnglishSamples item=s}<li><span class="educativegate-muted">[{translate key="plugins.generic.educativeGate.part.`$s.part`"}]</span> {$s.text|escape}</li>{/foreach}</ul>
										</details>
									{/if}
								{elseif $c.key == 'authors'}
									<table class="educativegate-subtable">
										{foreach from=$c.details.authors item=a}
											<tr>
												<td>{$a.name|escape}</td>
												<td>{$a.countryName|escape|default:"—"}</td>
												<td>{$a.affiliation|escape}{if $a.emailDomain}<br><span class="educativegate-muted">@{$a.emailDomain|escape}</span>{/if}{if $a.orcid}<br><span class="educativegate-muted">ORCID {$a.orcid|escape}{if !$a.orcidValid} ✗{/if}</span>{/if}</td>
												<td>
													{foreach from=$a.flags item=f}<span class="educativegate-tone--fail">⚠ {translate key="plugins.generic.educativeGate.flag.`$f`"}</span><br>{/foreach}
													{foreach from=$a.evidence item=e}<span class="educativegate-tone--pass">✓ {translate key="plugins.generic.educativeGate.evidence.`$e`"}</span><br>{/foreach}
												</td>
											</tr>
										{/foreach}
									</table>
									{if $c.details.allEmailsHome}<p class="educativegate-tone--fail">⚠ {translate key="plugins.generic.educativeGate.flag.allEmailsHome"}</p>{/if}
									{if $c.details.fileAuthors}
										<p class="educativegate-muted">{translate key="plugins.generic.educativeGate.report.fileAuthors"}</p>
										<table class="educativegate-subtable">
											{foreach from=$c.details.fileAuthors item=a}
												<tr>
													<td>{$a.name|escape|default:"—"}</td>
													<td>{$a.countryName|escape|default:"—"}</td>
													<td>{$a.affiliation|escape}</td>
													<td>{if $a.foreign && !$a.inMetadata}<span class="educativegate-tone--fail">⚠ {translate key="plugins.generic.educativeGate.report.notInMetadata"}</span>{/if}</td>
												</tr>
											{/foreach}
										</table>
									{/if}
								{elseif $c.key == 'references'}
									<ul>
										{if $c.details.byManager}{foreach from=$c.details.byManager key=mgr item=n}<li>{translate key="plugins.generic.educativeGate.manager.`$mgr`"}: {$n}</li>{/foreach}{/if}
										{if isset($c.details.manualCitations)}<li>{translate key="plugins.generic.educativeGate.report.manualCitations" count=$c.details.manualCitations}</li>{/if}
										{if $c.details.notAcceptedFields}<li>{translate key="plugins.generic.educativeGate.report.notAccepted" count=$c.details.notAcceptedFields}</li>{/if}
										<li>{translate key="plugins.generic.educativeGate.report.referenceCount" count=$c.details.referenceCount}{if isset($c.details.recentPercent)} · {translate key="plugins.generic.educativeGate.report.recent" percent=$c.details.recentPercent}{/if}</li>
									</ul>
									{if $c.details.manualSamples}
										<details><summary>{translate key="plugins.generic.educativeGate.report.manualSamples"}</summary>
											<ul>{foreach from=$c.details.manualSamples item=s}<li>{$s|escape}</li>{/foreach}</ul>
										</details>
									{/if}
								{elseif $c.key == 'duplicate' && $c.details.submissions}
									<ul>{foreach from=$c.details.submissions item=s}<li>#{$s.id} {$s.title|escape}</li>{/foreach}</ul>
								{/if}
							</td>
						</tr>
					{/foreach}
					</tbody>
				</table>
			{/if}

			{if $educativeGateHistory|@count > 1}
				<div class="footer">
					<details>
						<summary>{translate key="plugins.generic.educativeGate.report.history"}</summary>
						<ul class="educativegate-history">
							{foreach from=$educativeGateHistory item=h}
								<li><span class="{$egBadges[$h.status]|default:'pkpBadge'}">{translate key="plugins.generic.educativeGate.status.`$h.status`"}</span> {$h.date_created|escape} ({translate key="plugins.generic.educativeGate.trigger.`$h.trigger_name`"}){if $h.editor_action} · {translate key="plugins.generic.educativeGate.editorAction.`$h.editor_action`"}{/if}</li>
							{/foreach}
						</ul>
					</details>
				</div>
			{/if}
		</div>
	</div>
</tab>
