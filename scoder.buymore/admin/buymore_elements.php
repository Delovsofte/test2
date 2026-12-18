<?php
/** @global CUser $USER */
/** @global CMain $APPLICATION */
/** @global CDatabase $DB */

require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_before.php");
require_once dirname(__DIR__) . '/prolog.php';

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc; 
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;

Loc::loadMessages(__FILE__); 
global $APPLICATION, $DB;

$module_id = SCODER_BUYMORE_MODULE_ID;
if (!Loader::includeModule($module_id) || !Loader::includeModule("iblock")) {
	return;
}

// Получим права доступа текущего пользователя на модуль
$saleModulePermissions = $APPLICATION->GetGroupRight($module_id);
$readOnly = ($saleModulePermissions < 'W');

// Если нет прав - отправим к форме авторизации с сообщением об ошибке
if ($saleModulePermissions < "R") {
	$APPLICATION->AuthForm(Loc::getMessage("ACCESS_DENIED"));
}

$sTableID = "scoder_buymore_collections"; 

// Инициализация современной сортировки грида D7/UI
global $by, $order;
if (empty($by)) $by = "ID";
if (empty($order)) $order = "DESC";

$oSort = new CAdminUiSorting($sTableID, $by, $order); 
$lAdmin = new CAdminUiList($sTableID, $oSort); 

// --- ГРУППОВЫЕ ДЕЙСТВИЯ (ОБЕЗОПАСЕНО С УЧЕТОМ UI-ГРИДА) ---
if (($arID = $lAdmin->GroupAction()) && !$readOnly && is_array($arID))
{
	if (check_bitrix_sessid())
	{
		$request = Context::getCurrent()->getRequest();

		if ($request->get("grid_action") === "grid_action")
		{
			$APPLICATION->RestartBuffer();
		}

		$action = $lAdmin->GetAction();
		if (!$action)
		{
			$action = !empty($request->get('action_button')) 
				? $request->get('action_button') 
				: $request->get('action');
		}
		
		$arID = array_filter(array_map('intval', $arID));
		$setIblockId = (int)Option::get($module_id, "scoder_buymore_profiles");
		
		if (!empty($arID))
		{
			switch ($action)
			{			
				case 'delete':
					foreach ($arID as $eventID)
					{
						if ($eventID <= 0) continue;
						if ((int)CIBlockElement::GetIBlockByID($eventID) === $setIblockId
							&& CIBlockRights::UserHasRightTo($setIblockId, $eventID, 'element_delete')
						)
						{
							$DB->StartTransaction();
							if (!CIBlockElement::Delete($eventID))
							{
								$lAdmin->AddGroupError(Loc::getMessage("SCODER_BUYMORE_DELETE_ERROR")." ID: ".$eventID, $eventID);
								$DB->Rollback();
							}
							else
							{
								$DB->Commit();
								
								$db_res = CSaleDiscount::GetList(
									["ID" => "DESC"],
									[
										  'XML_ID' => 'scoder_buymore__profile__' . $eventID,
									],
									false,
									false,
									["ID", "LID"]
								);
								while ($discount = $db_res->Fetch())
									CSaleDiscount::Delete($discount["ID"]);
							}
						}
					}
					break;

				case 'activate':
				case 'deactivate':
					$el = new CIBlockElement;
					$activeFields = ($action === 'activate') ? array("ACTIVE" => "Y") : array("ACTIVE" => "N");
					foreach ($arID as $eventID)
					{
						if ($eventID <= 0) continue;
						if ((int)CIBlockElement::GetIBlockByID($eventID) === $setIblockId
							&& CIBlockRights::UserHasRightTo($setIblockId, $eventID, 'element_edit')
						)
						{
							if ($el->Update($eventID, $activeFields))
							{
								$db_res = CSaleDiscount::GetList(
									["ID" => "DESC"],
									[
										  'XML_ID' => 'scoder_buymore__profile__' . $eventID,
									],
									false,
									false,
									["ID", "LID"]
								);
								while ($discount = $db_res->Fetch())
									CSaleDiscount::Update($discount["ID"], $activeFields);
							}
							else
							{
								$lAdmin->AddGroupError(Loc::getMessage("SCODER_BUYMORE_UPDATE_ERROR")." ID: ".$eventID.": ".$el->LAST_ERROR, $eventID);
							}
						}
					}
					break;
			}
		}
	}
	else
	{
		$lAdmin->AddGroupError(Loc::getMessage("SCODER_BUYMORE_SESSID_ERROR"));
	}
}

// Описываем поля для современного UI-фильтра
$filterFields = array(
	"ID" => "find_id", 
	"NAME" => "find_name", 
	"ACTIVE" => "find_active",
	"DATE_ACTIVE_FROM" => "find_active_from",
	"DATE_ACTIVE_TO" => "find_active_to"
);
$lAdmin->InitFilter($filterFields);

$filterFieldsList = array(
	array("id" => "ID", "name" => "ID", "type" => "number", "filterable" => "=", "default" => true),
	array("id" => "NAME", "name" => Loc::getMessage("SCODER_BUYMORE_NAME"), "filterable" => "%", "quickSearch" => "%", "default" => true),
	array(
		"id" => "ACTIVE", 
		"name" => Loc::getMessage("SCODER_BUYMORE_ACTIVE"), 
		"type" => "list", 
		"items" => array("Y" => Loc::getMessage("SCODER_BUYMORE_ACTIVE_TEXT_Y"), "N" => Loc::getMessage("SCODER_BUYMORE_ACTIVE_TEXT_N")), 
		"filterable" => "=", 
		"default" => true
	),
	array("id" => "DATE_ACTIVE_FROM", "name" => "Дата начала активности", "type" => "date", "default" => true),
	array("id" => "DATE_ACTIVE_TO", "name" => "Дата завершения активности", "type" => "date", "default" => true),
);

$arFilter = array(
	"IBLOCK_ID" => (int)Option::get($module_id, "scoder_buymore_profiles"),
);

$lAdmin->AddFilter($filterFieldsList, $arFilter);

// Получаем свойства инфоблока коллекций
$arProperties = array();
$properties = CIBlockProperty::GetList(Array("sort"=>"asc", "name"=>"asc"), Array("IBLOCK_ID"=>$arFilter["IBLOCK_ID"]));
while ($prop_fields = $properties->GetNext())
{
	$arProperties[] = $prop_fields;
}

$ar_types = array(
	"asc" => Loc::getMessage('SCODER_BUYMORE_SORT_PRICE_ASC'),
	"desc" => Loc::getMessage('SCODER_BUYMORE_SORT_PRICE_DESC'),
	"max" => Loc::getMessage('SCODER_BUYMORE_SORT_MAX'),
	"min" => Loc::getMessage('SCODER_BUYMORE_SORT_MIN'),
	"id_asc" => Loc::getMessage('SCODER_BUYMORE_SORT_ID_ASC'),	
	"id_desc" => Loc::getMessage('SCODER_BUYMORE_SORT_ID_DESC'),
);
// Формируем список выводимых полей
$arSelectFields = $lAdmin->GetVisibleHeaderColumns();
$arSelectFields = array_values($arSelectFields);

if (!in_array('ID', $arSelectFields)) $arSelectFields[] = 'ID';
if (!in_array('IBLOCK_ID', $arSelectFields)) $arSelectFields[] = 'IBLOCK_ID';
if (!in_array('NAME', $arSelectFields)) $arSelectFields[] = 'NAME';
if (!in_array('ACTIVE', $arSelectFields)) $arSelectFields[] = 'ACTIVE';
if (!in_array('SORT', $arSelectFields)) $arSelectFields[] = 'SORT';
if (!in_array('TIMESTAMP_X', $arSelectFields)) $arSelectFields[] = 'TIMESTAMP_X';

$rsData = CIBlockElement::GetList(
	array($by => $order),
	$arFilter,
	false,
	false,
	$arSelectFields
);

$rsData = new CAdminUiResult($rsData, $sTableID);
$rsData->NavStart();

// Передаем параметры навигации в UI-лист
$lAdmin->SetNavigationParams($rsData, array("BASE_LINK" => Context::getCurrent()->getRequest()->getRequestedPage()));

$arAdminListHeaders = array(
	array("id" => "ID", "content" => "ID", "sort" => "ID", "align" => "right", "default" => true),
	array("id" => "NAME", "content" => Loc::getMessage("SCODER_BUYMORE_NAME"), "sort" => "NAME", "align" => "left", "default" => true),	
	array("id" => "ACTIVE", "content" => Loc::getMessage("SCODER_BUYMORE_ACTIVE"), "sort" => "ACTIVE", "align" => "left", "default" => true),
	array("id" => "SORT", "content" => Loc::getMessage("SCODER_BUYMORE_SORT"), "sort" => "SORT", "align" => "left", "default" => true),
	array("id" => "TIMESTAMP_X", "content" => "TIMESTAMP_X", "sort" => "TIMESTAMP_X", "align" => "left", "default" => true),
);

if (is_array($arProperties))
{
	$arUnset = array("CONDITIONS_VALUE","CONSIDER_QUANTITY","CHECK_COUPON","ONLY_COUPONS","USER_GROUPS","IBLOCKS","PRODUCTS","PRODUCTS_UNSET","PAYSYSTEMS","IS_FILTER","IS_FILTER_PARENT","FILTERS","TYPE","CONDITIONS_QUANTITY","MAX_COUNT","MIN_COUNT","SET_PRICE","PRICE_TYPES","CONDITIONS");
		
	foreach ($arProperties as $arProperty)
	{
		if (!in_array($arProperty['CODE'], $arUnset)) {
			$arAdminListHeaders[] = array(
				"id"    => "PROPERTY_" . $arProperty["CODE"],
				"content"  => $arProperty["NAME"],
				"sort"    => "PROPERTY_" . $arProperty["CODE"],
				"align"    => "left",
				"default"  => true,
			);
		}
	}
}

$lAdmin->AddHeaders($arAdminListHeaders);

while($arRes = $rsData->Fetch()):
	$arRes["ID"] = (int) $arRes["ID"];
	$sites = [];
	$rs_prop = CIBlockElement::GetProperty($arRes["IBLOCK_ID"], $arRes["ID"]);
	while ($ar = $rs_prop->GetNext())
	{
		switch ($ar["CODE"]) {
			case "PRICE_SORT":
				$arRes["PROPERTY_".$ar["CODE"]] = isset($ar_types[$ar["VALUE"]])
					? $ar_types[$ar["VALUE"]]
					: htmlspecialcharsbx($ar["VALUE"]);
				break;
			case "LAST_LEVEL_DISCOUNT":
			case "LAST_DISCOUNT":
				$arRes["PROPERTY_" . $ar["CODE"]] = Loc::getMessage("SCODER_BUYMORE_ACTIVE_TEXT_" . $ar["VALUE"]);
				break;
			case "SITE_ID":
				$sites[] = htmlspecialcharsbx($ar["VALUE"]);
			default:
				$arRes["PROPERTY_".$ar["CODE"]] = htmlspecialcharsbx($ar["VALUE"]);
		}
	}
	$arRes["PROPERTY_SITE_ID"] = implode(" / ",$sites);
	
	$row =& $lAdmin->AddRow($arRes['ID'], $arRes);
	
	// Генерируем URL редактирования элемента текущей строки
	$urlEdit = 'scoder_buymore_element_edit.php?ID='.$arRes['ID'].'&lang='.LANGUAGE_ID.GetFilterParams('filter_');
	
	// Делаем ID и НАЗВАНИЕ кликабельными ссылками
	$row->AddViewField("ID", '<a href="'.htmlspecialcharsbx($urlEdit).'">'.$arRes["ID"].'</a>');
	$row->AddViewField("NAME", '<a href="'.htmlspecialcharsbx($urlEdit).'">'.htmlspecialcharsbx($arRes["NAME"]).'</a>');
	
	$row->AddViewField("ACTIVE", Loc::getMessage("SCODER_BUYMORE_ACTIVE_TEXT_".$arRes["ACTIVE"]));
	if (isset($arRes["PROPERTY_ACTIVE_AGENT"])) {
		$row->AddViewField("PROPERTY_ACTIVE_AGENT", Loc::getMessage("SCODER_BUYMORE_ACTIVE_TEXT_".($arRes["PROPERTY_ACTIVE_AGENT"] == "Y" ? "Y" : "N")));
	}
	
	$actions = array();
	$actions[] = array(
		'ICON' => 'edit',
		'TEXT' => Loc::getMessage('SCODER_BUYMORE_CONTEXT_EDIT'),
		'ACTION' => $lAdmin->ActionRedirect($urlEdit),
		'DEFAULT' => true
	);
	$actions[] = array('SEPARATOR' => true);
	$actions[] = array(
		'ICON' => 'delete',
		'TEXT' => Loc::getMessage('SCODER_BUYMORE_CONTEXT_DELETE'),
		'ACTION' => "if (confirm('".Loc::getMessage('SCODER_BUYMORE_DELETE_CONFIRM')."')) ".$lAdmin->ActionDoGroup($arRes['ID'], 'delete')
	);
	$row->AddActions($actions);
	
endwhile;

// Групповые операции на нижней панели грида
if (!$readOnly)
{
	$lAdmin->AddGroupActionTable(array(
		"delete" => true,
		"activate" => Loc::getMessage("MAIN_ADMIN_LIST_ACTIVATE"),
		"deactivate" => Loc::getMessage("MAIN_ADMIN_LIST_DEACTIVATE"),
	));
}

$aContext = array(
	array(
		'ICON' => 'btn_new',
		'TEXT' => Loc::getMessage('SCODER_BUYMORE_ADD'),
		'TITLE' => Loc::getMessage('SCODER_BUYMORE_ADD_TITLE'),
		'LINK' => 'scoder_buymore_element_edit.php?ID=0&lang='.LANGUAGE_ID.GetFilterParams('filter_')
	)
);
$lAdmin->AddAdminContextMenu($aContext);

$lAdmin->CheckListMode();

require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");

// Установим заголовок страницы
$APPLICATION->SetTitle(Loc::getMessage("SCODER_BUYMORE_PAGE_TITLE"));

// Отрисовка фильтра и таблицы
$lAdmin->DisplayFilter($filterFieldsList);
$lAdmin->DisplayList();

require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");
