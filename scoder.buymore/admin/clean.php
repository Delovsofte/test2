<?php
# не актуально - оставлен для очистки правил версии 1.0
@set_time_limit(0);
require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_before.php");
use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

require_once dirname(__DIR__) . '/prolog.php';
$module_id = SCODER_BUYMORE_MODULE_ID;

$moduleAccessLevel = $APPLICATION->GetGroupRight($module_id);

if ($moduleAccessLevel < "W")
	$APPLICATION->AuthForm(Loc::getMessage("ACCESS_DENIED"));
?>

<?
$request = Application::getInstance()->getContext()->getRequest();
$last_id = (int) $request->get('last_id');

if(check_bitrix_sessid()
	&& $last_id >= 0)
{
	if (!Loader::includeModule($module_id))
		return;
	
	$limit = (int) Option::get(CScoderBuymoreEvents::MODULE_ID, "STEP_COUNT");
	
	if ($limit == 0)
		$limit = 500;
	
	require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_js.php");

	$ar_filter = array(
	   ">ID" => $last_id,
	);
	$db_res = CSaleDiscount::GetList(
		array("ID" => "ASC"),
		$ar_filter,
		false,
		false,
		array("ID","XML_ID")
	);
	$obDelete = new CSaleDiscount();
	
	while ($ar_res = $db_res->Fetch())
	{
		$last_id = intval($ar_res["ID"]);
		if (strpos($ar_res['XML_ID'],"scoder_buymore_") === 0
			&& strpos($ar_res['XML_ID'],"scoder_buymore__profile__") !== 0
		)
		{
			$obDelete->Delete($ar_res["ID"]);
		}
	}
	$db_res = new CSaleDiscount;
	$ar_filter = array(
		"<=ID" => $last_id,
	);
	
	$rsLeftBorder = $db_res->GetList(array("ID" => "ASC"), $ar_filter);
	$leftBorderCnt = $rsLeftBorder->SelectedRowsCount();
	
	$rsAll = $db_res->GetList(array("ID" => "ASC"), array());
	$allCnt = $rsAll->SelectedRowsCount();
	
	if($leftBorderCnt < $allCnt)
	{
		CAdminMessage::ShowMessage(array(
			"MESSAGE" => Loc::getMessage('SCODER_ITEMS_REINDEX'),
			"TYPE" => "PROGRESS",
			"PROGRESS_VALUE" => $leftBorderCnt,
			"PROGRESS_TOTAL" => $allCnt,
			"HTML" => true,
			"DETAILS" => Loc::getMessage('SCODER_MOD',array("#COUNT#"=>$allCnt-$leftBorderCnt)). "<br><br>#PROGRESS_BAR#",
		));?>
		<script>setTimeout("StartBuymoreReindex('<?echo CUtil::JSEscape($last_id)?>')", 100);</script>
		<?
	}
	else
	{
		Option::delete($module_id, array("name" => "OLD_CLIENT"));
		Option::delete($module_id, array("name" => "ACTIVE_OLD_VERSION"));
		
		CAdminMessage::ShowMessage(array(
			"MESSAGE" => Loc::getMessage('SCODER_SUCCESS_ITEMS_REINDEX'),
			"TYPE" => "OK",
			"HTML" => true,
			"DETAILS" => Loc::getMessage('SCODER_ALL_SUCCESS_ITEMS_REINDEX'),
		));?>
		<script>setTimeout("Stop()", 100);</script>
		<?
	}
	
	require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin_js.php");

}
?>