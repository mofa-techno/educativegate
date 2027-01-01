{**
 * templates/settingsForm.tpl
 *
 * EducativeGate plugin settings (Website Settings → Plugins → EducativeGate → Settings).
 *}
<script>
	$(function() {ldelim}
		$('#educativeGateSettingsForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<form class="pkp_form" id="educativeGateSettingsForm" method="post" action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
	{csrf}
	{include file="controllers/notification/inPlaceNotification.tpl" notificationId="educativeGateSettingsFormNotification"}

	<p>{translate key="plugins.generic.educativeGate.settings.description"}</p>

	{fbvFormArea id="educativeGateLanguage" title="plugins.generic.educativeGate.checkName.language"}
		{fbvFormSection description="plugins.generic.educativeGate.settings.langThreshold.description"}
			{fbvElement type="text" id="langPassThreshold" value=$langPassThreshold label="plugins.generic.educativeGate.settings.passThreshold" size=$fbvStyles.size.SMALL inline=true}
			{fbvElement type="text" id="langReviseThreshold" value=$langReviseThreshold label="plugins.generic.educativeGate.settings.reviseThreshold" size=$fbvStyles.size.SMALL inline=true}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="educativeGateAuthors" title="plugins.generic.educativeGate.checkName.authors"}
		{fbvFormSection}
			{fbvElement type="select" id="homeCountry" from=$countries selected=$homeCountry translate=false label="plugins.generic.educativeGate.settings.homeCountry" size=$fbvStyles.size.MEDIUM inline=true}
			{fbvElement type="text" id="minForeignAuthors" value=$minForeignAuthors label="plugins.generic.educativeGate.settings.minForeignAuthors" size=$fbvStyles.size.SMALL inline=true}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="checkEmailDomain" value="1" checked=$checkEmailDomain label="plugins.generic.educativeGate.settings.checkEmailDomain"}
		{/fbvFormSection}
		{fbvFormSection}
			{fbvElement type="select" id="orcidRequired" from=$orcidOptions selected=$orcidRequired translate=false label="plugins.generic.educativeGate.settings.orcidRequired" size=$fbvStyles.size.MEDIUM}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="checkProvince" value="1" checked=$checkProvince label="plugins.generic.educativeGate.settings.checkProvince"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="educativeGateReferences" title="plugins.generic.educativeGate.checkName.references"}
		{fbvFormSection}
			{fbvElement type="text" id="refPassThreshold" value=$refPassThreshold label="plugins.generic.educativeGate.settings.refPassThreshold" size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection list=true title="plugins.generic.educativeGate.settings.acceptedManagers"}
			{fbvElement type="checkbox" id="acceptMendeley" value="1" checked=$acceptMendeley label="plugins.generic.educativeGate.manager.mendeley"}
			{fbvElement type="checkbox" id="acceptZotero" value="1" checked=$acceptZotero label="plugins.generic.educativeGate.manager.zotero"}
			{fbvElement type="checkbox" id="acceptEndnote" value="1" checked=$acceptEndnote label="plugins.generic.educativeGate.manager.endnote"}
			{fbvElement type="checkbox" id="acceptWord" value="1" checked=$acceptWord label="plugins.generic.educativeGate.manager.word"}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="requireDocx" value="1" checked=$requireDocx label="plugins.generic.educativeGate.settings.requireDocx"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="educativeGateGuidelines" title="plugins.generic.educativeGate.settings.guidelines"}
		<p>{translate key="plugins.generic.educativeGate.settings.guidelines.description"}</p>
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="guidelineAffectsLabel" value="1" checked=$guidelineAffectsLabel label="plugins.generic.educativeGate.settings.guidelineAffectsLabel"}
			{fbvElement type="checkbox" id="checkAuthorFormat" value="1" checked=$checkAuthorFormat label="plugins.generic.educativeGate.checkName.authorFormat"}
			{fbvElement type="checkbox" id="checkAuthorMatch" value="1" checked=$checkAuthorMatch label="plugins.generic.educativeGate.checkName.authorMatch"}
			{fbvElement type="checkbox" id="checkDeclarations" value="1" checked=$checkDeclarations label="plugins.generic.educativeGate.checkName.declarations"}
			{fbvElement type="checkbox" id="checkTitle" value="1" checked=$checkTitle label="plugins.generic.educativeGate.checkName.titleLength"}
			{fbvElement type="checkbox" id="checkKeywords" value="1" checked=$checkKeywords label="plugins.generic.educativeGate.checkName.keywords"}
			{fbvElement type="checkbox" id="checkReferenceList" value="1" checked=$checkReferenceList label="plugins.generic.educativeGate.checkName.referenceList"}
			{fbvElement type="checkbox" id="checkCitationMatch" value="1" checked=$checkCitationMatch label="plugins.generic.educativeGate.checkName.citationMatch"}
			{fbvElement type="checkbox" id="checkReferenceRecency" value="1" checked=$checkReferenceRecency label="plugins.generic.educativeGate.checkName.referenceRecency"}
			{fbvElement type="checkbox" id="checkDoiVerify" value="1" checked=$checkDoiVerify label="plugins.generic.educativeGate.settings.checkDoiVerify"}
		{/fbvFormSection}
		{fbvFormSection}
			{fbvElement type="text" id="titleMaxWords" value=$titleMaxWords label="plugins.generic.educativeGate.settings.titleMaxWords" size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.educativeGate.settings.keywordsCount"}
			{fbvElement type="text" id="keywordsMin" value=$keywordsMin label="plugins.generic.educativeGate.settings.minCount" size=$fbvStyles.size.SMALL inline=true}
			{fbvElement type="text" id="keywordsMax" value=$keywordsMax label="plugins.generic.educativeGate.settings.maxCount" size=$fbvStyles.size.SMALL inline=true}
		{/fbvFormSection}
		{fbvFormSection}
			{fbvElement type="text" id="refMinCount" value=$refMinCount label="plugins.generic.educativeGate.settings.refMinCount" size=$fbvStyles.size.SMALL}
			{fbvElement type="text" id="refRecentYears" value=$refRecentYears label="plugins.generic.educativeGate.settings.refRecentYears" size=$fbvStyles.size.SMALL}
			{fbvElement type="text" id="refRecentPercent" value=$refRecentPercent label="plugins.generic.educativeGate.settings.refRecentPercent" size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="checkContent" value="1" checked=$checkContent label="plugins.generic.educativeGate.checkName.content"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="educativeGateOptional" title="plugins.generic.educativeGate.settings.optional"}
		<p>{translate key="plugins.generic.educativeGate.settings.optional.description"}</p>
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="checkTemplate" value="1" checked=$checkTemplate label="plugins.generic.educativeGate.checkName.template"}
			{fbvElement type="checkbox" id="checkWordCount" value="1" checked=$checkWordCount label="plugins.generic.educativeGate.checkName.wordCount"}
		{/fbvFormSection}
		{fbvFormSection}
			{fbvElement type="text" id="wordCountMin" value=$wordCountMin label="plugins.generic.educativeGate.settings.min" size=$fbvStyles.size.SMALL inline=true}
			{fbvElement type="text" id="wordCountMax" value=$wordCountMax label="plugins.generic.educativeGate.settings.max" size=$fbvStyles.size.SMALL inline=true}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="checkAbstractLength" value="1" checked=$checkAbstractLength label="plugins.generic.educativeGate.checkName.abstractLength"}
		{/fbvFormSection}
		{fbvFormSection}
			{fbvElement type="text" id="abstractMin" value=$abstractMin label="plugins.generic.educativeGate.settings.min" size=$fbvStyles.size.SMALL inline=true}
			{fbvElement type="text" id="abstractMax" value=$abstractMax label="plugins.generic.educativeGate.settings.max" size=$fbvStyles.size.SMALL inline=true}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="checkScope" value="1" checked=$checkScope label="plugins.generic.educativeGate.checkName.scope"}
		{/fbvFormSection}
		{fbvFormSection}
			{fbvElement type="textarea" id="scopeTerms" value=$scopeTerms label="plugins.generic.educativeGate.settings.scopeTerms" rich=false height=$fbvStyles.height.SHORT}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="checkAnonymity" value="1" checked=$checkAnonymity label="plugins.generic.educativeGate.settings.checkAnonymity"}
			{fbvElement type="checkbox" id="anonymityIgnoreAuthorBlock" value="1" checked=$anonymityIgnoreAuthorBlock label="plugins.generic.educativeGate.settings.anonymityIgnoreAuthorBlock"}
			{fbvElement type="checkbox" id="checkDuplicate" value="1" checked=$checkDuplicate label="plugins.generic.educativeGate.checkName.duplicate"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="educativeGateWorkflow" title="plugins.generic.educativeGate.settings.workflow"}
		<p>{translate key="plugins.generic.educativeGate.settings.decisionMode"}</p>
		{fbvFormSection}
			{fbvElement type="text" id="revisionDays" value=$revisionDays label="plugins.generic.educativeGate.settings.revisionDays" size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="declineWithEducativeGate" value="1" checked=$declineWithEducativeGate label="plugins.generic.educativeGate.settings.declineWithEducativeGate"}
			{fbvElement type="checkbox" id="addToChecklist" value="1" checked=false label="plugins.generic.educativeGate.settings.addToChecklist"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="educativeGateEmails" title="plugins.generic.educativeGate.settings.emails"}
		<p>{translate key="plugins.generic.educativeGate.settings.emails.description"}</p>
		{fbvFormSection}
			{fbvElement type="select" id="messageLanguage" from=$messageLanguageOptions selected=$messageLanguage translate=false label="plugins.generic.educativeGate.settings.messageLanguage" size=$fbvStyles.size.LARGE}
		{/fbvFormSection}
		<p class="description">{translate key="plugins.generic.educativeGate.settings.emails.default"}</p>
		{fbvFormSection title="plugins.generic.educativeGate.status.revise"}
			{fbvElement type="text" id="emailReviseSubject" value=$emailReviseSubject label="plugins.generic.educativeGate.settings.emailSubject"}
			{fbvElement type="textarea" id="emailReviseBody" value=$emailReviseBody label="plugins.generic.educativeGate.settings.emailBody" rich=false}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.educativeGate.status.fail"}
			{fbvElement type="text" id="emailFailSubject" value=$emailFailSubject label="plugins.generic.educativeGate.settings.emailSubject"}
			{fbvElement type="textarea" id="emailFailBody" value=$emailFailBody label="plugins.generic.educativeGate.settings.emailBody" rich=false}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons}
</form>
