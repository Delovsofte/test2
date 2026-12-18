<?
use Bitrix\Main;
use Bitrix\Main\Loader; 
use Bitrix\Main\Config\Option;
use Bitrix\Main\Application;
use Bitrix\Main\Localization\Loc; 

require_once(__DIR__ . '/prolog.php');
$module_id = SCODER_BUYMORE_MODULE_ID;
require_once($_SERVER["DOCUMENT_ROOT"].BX_ROOT."/modules/". $module_id . "/include.php");
require_once $_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/iblock/admin_tools.php";

$moduleAccessLevel = $APPLICATION->GetGroupRight($module_id);
if ($moduleAccessLevel < "R")
	$APPLICATION->AuthForm(Loc::getMessage("ACCESS_DENIED"));

Loc::loadMessages($_SERVER["DOCUMENT_ROOT"].BX_ROOT."/modules/main/options.php"); 
Loc::loadMessages(__FILE__); 

$request = Application::getInstance()->getContext()->getRequest();

if (Loader::includeSharewareModule($module_id) == Loader::MODULE_DEMO_EXPIRED)
{
	print BeginNote();
	print GetMessage("SCODER_BUYMORE_DEMO_MESSAGE_EXPIRED");
	print EndNote();
}
$aTabs = array(
	array("DIV" => "edit1", "TAB" => Loc::getMessage("SCODER_TAB1_TITLE"), "ICON" => "scoder_buymore_settings", "TITLE" => Loc::getMessage("SCODER_TAB1_DESCRIPTION")),
	array("DIV" => "edit3", "TAB" => Loc::getMessage("SCODER_TAB2_PERMISSION_TITLE"), "ICON" => "scoder_buymore_settings", "TITLE" => Loc::getMessage("SCODER_TAB2_PERMISSION_DESCRIPTION")),	
);
$tabControl = new CAdminTabControl("tabControl", $aTabs);

ob_start();
require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/admin/group_rights.php");
$htmlGroupRights = ob_get_contents();
ob_end_clean();

$backUrl = (string)$request->get('back_url_settings');
if($request->isPost()
	&& $moduleAccessLevel == "W" 
		&& strlen($Update.$Apply.$RestoreDefaults)>0 && check_bitrix_sessid()
)
{
	if(strlen($RestoreDefaults)>0)
	{
		$iblock = Option::get($module_id, "scoder_buymore_profiles");
		
		Option::delete($module_id);
		$z = CGroup::GetList($v1="id",$v2="asc", array("ACTIVE" => "Y", "ADMIN" => "N"));
		while($zr = $z->Fetch())
			$APPLICATION->DelGroupRight($module_id, array($zr["ID"]));
		
		Option::set($module_id, "scoder_buymore_profiles",	$iblock);
	}
	else
	{
		Option::set($module_id, "ACTIVE", ($ACTIVE==="Y" ? "Y" : "N"));
	}
	if(strlen($Update)>0 
		&& strlen($backUrl)>0
		&& \CHTTP::isLocalRedirectUrl($backUrl)
	)
		LocalRedirect($backUrl);
	else
		LocalRedirect($APPLICATION->GetCurPage()."?mid=".urlencode($module_id)."&lang=".urlencode(LANGUAGE_ID)."&back_url_settings=".urlencode($backUrl)."&".$tabControl->ActiveTabParam());
}
if(strlen($strWarning)>0)
	CAdminMessage::ShowNote($strWarning);

CJSCore::Init(array("jquery3"));

$aMenu = array(
	array(
		"TEXT"=>GetMessage("SCODER_BUYMORE_PROFILES"),
		"LINK"=>"scoder_buymore_elements.php?lang=".LANGUAGE_ID,
		"TITLE"=>GetMessage("SCODER_BUYMORE_PROFILES_TITLE"),
	),
);
$context = new CAdminContextMenu($aMenu);
$context->Show();
$tabControl->Begin();
?>
<form method="post" action="<?echo $APPLICATION->GetCurPage()?>?mid=<?=urlencode($module_id)?>&amp;lang=<?=LANGUAGE_ID?>" id="<?echo $formID = "scoder_buymore_setting_form;";?>">
<?=bitrix_sessid_post();?>

<?$tabControl->BeginNextTab();?>
	<tr>
		<td width="40%">
			<?=Loc::getMessage('SCODER_BUYMORE_ACTIVE')?>
		</td>
		<td>
			<?$active = Option::get($module_id, "ACTIVE");?>
			<input type="hidden" name="ACTIVE" value="N">
			<input type="checkbox" name="ACTIVE" value="Y" <?if ($active=='' || $active=='Y') echo 'checked'?>/>
		</td>
	</tr>
	<?
	// не актуально - оставлен для очистки правил версии 1.0
	if (Option::get($module_id, "OLD_CLIENT") == "Y"
		|| Option::get($module_id, "ACTIVE_OLD_VERSION") == "Y"
	):?>
	<tr>
		<td width="50%"><?=Loc::getMessage('SCODER_BUYMORE_REINDEX')?></td>
		<td >
			<span class="adm-list-table-top-wrapper" >
				<a href="javascript:Start();" class="adm-btn" title="<?=Loc::getMessage('SCODER_BUYMORE_REINDEX')?>"><?=Loc::getMessage('SCODER_BUYMORE_REINDEX_START')?></a>
			</span>
			<script>
				var stop = false;

				function Start()
				{
					stop = false;
					StartBuymoreReindex(0);
				}

				function Stop()
				{
					stop = true;
				}

				function StartBuymoreReindex(last_id)
				{
					if(stop)
					{
						return;
					}
					
					CHttpRequest.Action = function(result)
					{
						CloseWaitWindow();
						document.getElementById('buymore_reindex_result').innerHTML = result;
					};
					ShowWaitWindow();
					
					var url = '/bitrix/admin/scoder_buymore_reindex.php?lang=<?=LANGUAGE_ID?>&<?=bitrix_sessid_get();?>&last_id='+last_id;
					
					CHttpRequest.Send(url);
				}
			</script>
		</td>
	</tr>
	<tr>	
		<td width="50%"></td>
		<td>
			<div id="buymore_reindex_result">	
				<div class="adm-info-message-wrap adm-info-message-red"></div>
			</div>			
		</td>
	</tr>
	<?endif;?>
<?
$tabControl->BeginNextTab();
echo $htmlGroupRights;
?>
<?$tabControl->Buttons();?>
	<script type="text/javascript">
	function RestoreDefaults()
	{
		if (confirm('<? echo GetMessageJS("MAIN_HINT_RESTORE_DEFAULTS_WARNING"); ?>'))
			window.location = "<?echo $APPLICATION->GetCurPage()?>?RestoreDefaults=Y&lang=<?echo LANGUAGE_ID; ?>&mid=<?echo urlencode($module_id)?>&<?=bitrix_sessid_get()?>";
	}
	</script>
	<input type="submit" <?if ($moduleAccessLevel<"W") echo "disabled" ?> name="Update" class="adm-btn-save" value="<?=Loc::getMessage("MAIN_SAVE")?>" title="<?=Loc::getMessage("MAIN_OPT_SAVE_TITLE")?>">
	<input type="hidden" name="Update" value="Y">
	<?if(strlen($backUrl)>0
		 && \CHTTP::isLocalRedirectUrl($backUrl)
	):?>
		<input type="button" name="Cancel" value="<?=Loc::getMessage("MAIN_OPT_CANCEL")?>" title="<?=Loc::getMessage("MAIN_OPT_CANCEL_TITLE")?>" onclick="window.location='<?=CUtil::JSEscape($backUrl);?>'">
		<input type="hidden" name="back_url_settings" value="<?=htmlspecialcharsbx($backUrl)?>">
	<?endif?>
	<input type="submit" <?if ($moduleAccessLevel<"W") echo "disabled" ?> name="RestoreDefaults" title="<?echo Loc::getMessage("MAIN_HINT_RESTORE_DEFAULTS")?>" OnClick="return confirm('<?echo AddSlashes(Loc::getMessage("MAIN_HINT_RESTORE_DEFAULTS_WARNING"))?>')" value="<?echo Loc::getMessage("MAIN_RESTORE_DEFAULTS")?>">
</form>
<?$tabControl->End();?>