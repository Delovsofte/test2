<?
use Bitrix\Main\Loader; 
use Bitrix\Main\Config\Option;

IncludeModuleLangFile(__FILE__);

$module_rights = $APPLICATION->GetGroupRight("scoder.buymore");

if($module_rights > "D")
{
	$arItems = Array(
		Array(
			"text" => GetMessage("SCODER_BUYMORE_MENU_ITEMS"),
			"url" => "scoder_buymore_elements.php?lang=" . LANG,
			"title" => GetMessage("SCODER_BUYMORE_MENU_ITEMS_TITLE"),
			"more_url" => array("scoder_buymore_element_edit.php"),
		),
		
	);

	$aMenu = array(
		"parent_menu" => "global_menu_marketing",
		"section" => "scoder.buymore",
		"sort" => 20,
		"text" => GetMessage("SCODER_BUYMORE_MENU_SECT"),
		"title" => GetMessage("SCODER_BUYMORE_MENU_SECT_TITLE"),
		"icon" => "scoder_buymore_menu_icon",
		"page_icon" => "scoder_buymore_page_icon",
		"items_id" => "menu_scoder_buymore",
		"items" => $module_rights >= 'R' ? $arItems : Array(),
	);
	return $aMenu;
}
return false;
?>