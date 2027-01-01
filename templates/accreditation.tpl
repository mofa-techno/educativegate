{**
 * templates/accreditation.tpl
 *
 * Accreditation recap: number of provinces and countries of the journal's
 * authors, editors and reviewers, and the institutions whose province still
 * has to be confirmed.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<h1 class="app__pageHeading">{translate key="plugins.generic.educativeGate.accreditation.title"}</h1>

	<div class="app__contentPanel" v-pre>
		<p class="educativegate-accr__intro">{translate key="plugins.generic.educativeGate.accreditation.intro"} <a href="{url page="educativegate" op="index"}">{translate key="plugins.generic.educativeGate.accreditation.back"}</a></p>
		{if $egSaved !== ''}<p class="educativegate-note">{translate key="plugins.generic.educativeGate.accreditation.saved" count=$egSaved}</p>{/if}

		<form class="educativegate-filters" method="get" action="{url page="educativegate" op="accreditation"}">
			<label>{translate key="plugins.generic.educativeGate.accreditation.from"} <input type="date" name="from" value="{$egFilters.from|escape}"></label>
			<label>{translate key="plugins.generic.educativeGate.accreditation.to"} <input type="date" name="to" value="{$egFilters.to|escape}"></label>
			<label>{translate key="plugins.generic.educativeGate.accreditation.reviewers"}
				<select name="reviewers">
					<option value="active">{translate key="plugins.generic.educativeGate.accreditation.reviewers.active"}</option>
					<option value="all"{if $egFilters.reviewers == 'all'} selected{/if}>{translate key="plugins.generic.educativeGate.accreditation.reviewers.all"}</option>
				</select>
			</label>
			<fieldset class="educativegate-accr__roles">
				<legend>{translate key="plugins.generic.educativeGate.accreditation.editorRoles"}</legend>
				<input type="hidden" name="roles[]" value="0">
				{foreach from=$egRoles key=id item=name}
					<label><input type="checkbox" name="roles[]" value="{$id|escape}"{if in_array($id, $egFilters.roles)} checked{/if}> {$name|escape}</label>
				{/foreach}
			</fieldset>
			<button type="submit" class="pkp_button">{translate key="plugins.generic.educativeGate.dashboard.filter.apply"}</button>
			<a class="pkp_button" href="{$egExportUrl|escape}">{translate key="plugins.generic.educativeGate.dashboard.export"}</a>
		</form>

		<div class="educativegate-totals educativegate-accr__cards">
			{foreach from=$egSummary.groups key=group item=g}
				<div class="pkp_controllers_grid educativegate-accr__card">
					<h2>{translate key="plugins.generic.educativeGate.accreditation.group.`$group`"}</h2>
					<p><span class="educativegate-total__number">{$g.provinces}</span> {translate key="plugins.generic.educativeGate.accreditation.provinces"}</p>
					<p><span class="educativegate-total__number">{$g.countries}</span> {translate key="plugins.generic.educativeGate.accreditation.countries"}</p>
					<p class="educativegate-accr__people">{translate key="plugins.generic.educativeGate.accreditation.people" count=$g.people}{if $group == 'authors'} · {translate key="plugins.generic.educativeGate.accreditation.articles" count=$egArticles}{/if}</p>
					{if $g.open}<p class="educativegate-tone--revise">{translate key="plugins.generic.educativeGate.accreditation.open" count=$g.open}</p>{/if}
				</div>
			{/foreach}
		</div>

		{foreach from=$egLists key=list item=institutions}
			{if $institutions || $list == 'pending'}
			<form method="post" action="{url page="educativegate" op="saveProvinces"}">
				{csrf}
				<input type="hidden" name="from" value="{$egFilters.from|escape}"><input type="hidden" name="to" value="{$egFilters.to|escape}"><input type="hidden" name="reviewers" value="{$egFilters.reviewers|escape}">
				{foreach from=$egFilters.roles item=id}<input type="hidden" name="roles[]" value="{$id|escape}">{/foreach}
				<div class="pkp_controllers_grid educativegate-grid">
					<div class="header">
						<h4>{translate key="plugins.generic.educativeGate.accreditation.`$list`"} ({$egCounts[$list]})</h4>
						{if $institutions}<ul class="actions"><li><button type="submit" class="pkp_button{if $list == 'pending'} pkp_button_primary{/if}">{translate key="plugins.generic.educativeGate.accreditation.save.`$list`"}</button></li></ul>{/if}
					</div>
					<div class="educativegate-body"><p class="educativegate-muted">{if $institutions}{translate key="plugins.generic.educativeGate.accreditation.`$list`.hint"}{else}{translate key="plugins.generic.educativeGate.accreditation.pending.none"}{/if}{if $egCounts[$list] > count($institutions)} {translate key="plugins.generic.educativeGate.accreditation.more" count=$egLimit}{/if}</p></div>
					{if $institutions}
					<div class="educativegate-scroll"><table class="educativegate-accr__table">
						<thead><tr>
							<th scope="col">{translate key="plugins.generic.educativeGate.accreditation.institution"}</th>
							<th scope="col">{translate key="plugins.generic.educativeGate.accreditation.who"}</th>
							<th scope="col">{translate key="plugins.generic.educativeGate.accreditation.province"}</th>
						</tr></thead>
						<tbody>
							{foreach from=$institutions item=i}
								{if $i.choice}{assign var="value" value=$i.choice}{else}{assign var="value" value=$i.suggestion}{/if}
								<tr class="gridRow">
									<td>{if $i.label}{$i.label|escape}{else}<em>{translate key="plugins.generic.educativeGate.accreditation.noAffiliation"}</em>{/if}</td>
									<td>{', '|implode:$i.names|escape}{if $i.count > count($i.names)} +{$i.count-count($i.names)}{/if}<div class="educativegate-muted">{foreach from=$i.groups key=group item=x name=groups}{if !$smarty.foreach.groups.first}, {/if}{translate key="plugins.generic.educativeGate.accreditation.group.`$group`"}{/foreach}</div></td>
									<td>
										<select name="p[{$i.key|escape}]" aria-label="{translate key="plugins.generic.educativeGate.accreditation.province"}">
											<option value=""></option>
											{foreach from=$egProvinces item=name}<option value="{$name|escape}"{if $value == $name} selected{/if}>{$name|escape}</option>{/foreach}
											<option value="-abroad-"{if $value == '-abroad-'} selected{/if}>{translate key="plugins.generic.educativeGate.accreditation.abroad"}</option>
											<option value="-skip-"{if $value == '-skip-'} selected{/if}>{translate key="plugins.generic.educativeGate.accreditation.skip"}</option>
										</select>
										{if $i.suggestion}<span class="pkpBadge educativegate-badge--revise">{translate key="plugins.generic.educativeGate.accreditation.suggestion"}</span>{/if}
									</td>
								</tr>
							{/foreach}
						</tbody>
					</table></div>
					{/if}
				</div>
			</form>
			{/if}
		{/foreach}

		<div class="educativegate-columns">
			{foreach from=$egTables key=what item=rows}
				<div class="pkp_controllers_grid educativegate-grid">
					<div class="header"><h4>{translate key="plugins.generic.educativeGate.accreditation.table.`$what`"}</h4></div>
					{if $rows}
					<table>
						<thead><tr>
							<th scope="col">{translate key="plugins.generic.educativeGate.accreditation.`$what`.one"}</th>
							{foreach from=$egSummary.groups key=group item=g}<th scope="col" class="educativegate-num">{translate key="plugins.generic.educativeGate.accreditation.group.`$group`"}</th>{/foreach}
						</tr></thead>
						<tbody>
							{foreach from=$rows key=name item=counts}
								<tr class="gridRow"><td>{$name|escape}</td>{foreach from=$egSummary.groups key=group item=g}<td class="educativegate-num">{$counts[$group]|default:0}</td>{/foreach}</tr>
							{/foreach}
						</tbody>
					</table>
					{else}<div class="educativegate-body"><p>—</p></div>{/if}
				</div>
			{/foreach}
		</div>
	</div>
{/block}
