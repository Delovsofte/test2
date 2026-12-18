<?
/** @global CMain $APPLICATION */
use Bitrix\Main,
	Bitrix\Main\Loader,
	Bitrix\Main\Localization\Loc,
	Bitrix\Main\Config\Option,
	Bitrix\Iblock\PropertyTable;
	
use \Bitrix\Iblock;
use \Bitrix\Iblock\Component\ElementList;
use \Bitrix\Main\Web\Json;
use Bitrix\Main\UI\Filter\Actions;

require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_before.php');
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/iblock/admin_tools.php");
require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/scoder.buymore/include.php"); 


$saleModulePermissions = $APPLICATION->GetGroupRight('scoder.buymore');
$readOnly = ($saleModulePermissions < 'W');
if ($saleModulePermissions < 'R')
	$APPLICATION->AuthForm(GetMessage("ACCESS_DENIED"));

if (!Loader::includeModule('scoder.buymore'))
	return false;	
if (!Loader::includeModule("fileman"))
    return false;	

Loc::loadMessages(__FILE__);
$set_iblock_id = (int) Option::get("scoder.buymore", "scoder_buymore_profiles");

$ar_types = array(
	"asc" => Loc::getMessage('SCODER_BUYMORE_SORT_PRICE_ASC'),
	"desc" => Loc::getMessage('SCODER_BUYMORE_SORT_PRICE_DESC'),
	"id_asc" => Loc::getMessage('SCODER_BUYMORE_SORT_ID_ASC'),	
	"id_desc" => Loc::getMessage('SCODER_BUYMORE_SORT_ID_DESC'),
	"name_asc" => Loc::getMessage('SCODER_BUYMORE_SORT_NAME_ASC'),	
	"name_desc" => Loc::getMessage('SCODER_BUYMORE_SORT_NAME_DESC'),
	"max" => Loc::getMessage('SCODER_BUYMORE_SORT_MAX'),
	"min" => Loc::getMessage('SCODER_BUYMORE_SORT_MIN'),
);

$siteList = $arUserGroups = array();
$siteDef = "";
$rsSites = CSite::GetList($by = 'sort', $order = 'asc', Array());
while ($arRes = $rsSites->GetNext()) {
    $siteList[htmlspecialcharsbx($arRes['ID'])] =  htmlspecialcharsbx($arRes['NAME'] . " [".$arRes['ID']."]");
	if ($arRes["DEF"] == "Y")
		$siteDef = $arRes["ID"];
}
$siteCount =  count($siteList);

$groupIterator = Main\GroupTable::getList(array(
	'select' => array('ID', 'NAME'),
	'order' => array('C_SORT' => 'ASC', 'ID' => 'ASC')
));
while ($group = $groupIterator->fetch())
{
	$arUserGroups[] = $group;
}
$rs = CCatalog::GetList(array('SORT'=>'ASC','NAME' => 'asc'),array(),false,false,array('ID','IBLOCK_ID',"NAME"));
while ($arRes = $rs->GetNext())
{
	$arRes["NAME"] = htmlspecialcharsbx($arRes["NAME"]);
	$arIblocks[(int) $arRes['IBLOCK_ID']] = $arRes;
	$arIblocksInfo[(int) $arRes['IBLOCK_ID']] = $arRes["NAME"];
}

$dbPriceType = CCatalogGroup::GetList(
	array("ID" => "ASC"),
	array()
);
while ($arPriceType = $dbPriceType->Fetch())
{
	$arPriceType["NAME"] = htmlspecialcharsbx($arPriceType["NAME"]);
	$arPriceType["ID"] = (int) $arPriceType["ID"];
	if ($arPriceType["NAME_LANG"] != "")
		$arPriceType["NAME"] = htmlspecialcharsbx($arPriceType["NAME"] . " [" . $arPriceType["NAME_LANG"] . "]");
	
    $arTypes[] = $arPriceType;
}

$request = Main\Context::getCurrent()->getRequest();
$itemID = (int)$request->get('ID');
$tabList = array(
	array(
		'ICON' => 'scoder.buymore',
		'DIV' => 'baseEdit01',
		'TAB' => Loc::getMessage('SCODER_BUYMORE_EDIT_TAB_NAME_COMMON'),
		'TITLE' => (Loc::getMessage('SCODER_BUYMORE_EDIT_TAB_TITLE_COMMON')
		)
	)
);

$itemFormID = 'scoder_buymore_control_'.$itemID;
$control = new CAdminForm($itemFormID, $tabList);
$control->SetShowSettings(false);

unset($tabList);
$itemFormID .= '_form';


$errors = $prop = array();
$fields = array(
	"IBLOCK_ID" => $set_iblock_id,
);
$copy = false;		// todo на перспективу

if ($itemID < 0)
	$itemID = 0;

if ($itemID > 0)
	$copy = ($request->get('action') == 'copy');

if (
	check_bitrix_sessid()
	&& !$readOnly
	&& $request->isPost()
	&& (string)$request->getPost('Update') == 'Y'
	&& CIBlock::GetPermission($set_iblock_id) >= 'W'
)
{
	$rawData = $request->getPostList();
	
	if (!empty($rawData[$prefix.'ACTIVE']))
		$fields['ACTIVE'] = $rawData[$prefix.'ACTIVE'];
	
	$fields["ACTIVE_FROM"] = (isset($rawData[$prefix.'ACTIVE_FROM']) && $rawData[$prefix.'ACTIVE_FROM'] != "" ? \Bitrix\Main\Type\DateTime::createFromUserTime($rawData[$prefix.'ACTIVE_FROM']) : '');
	$fields["ACTIVE_TO"] = 	(isset($rawData[$prefix.'ACTIVE_TO']) && $rawData[$prefix.'ACTIVE_TO'] != "" ? \Bitrix\Main\Type\DateTime::createFromUserTime($rawData[$prefix.'ACTIVE_TO']) : '');
	
	if (isset($rawData[$prefix.'NAME']))
		$fields['NAME'] = $rawData[$prefix.'NAME'];
	if (isset($rawData[$prefix.'SORT']))
		$fields['SORT'] = $rawData[$prefix.'SORT'];
	
	$conditions = $types = $quantities = $maxs = $mins = $set_prices = array();

	// Принудительно проверяем, что массив пришел и он не пустой
	if (isset($rawData[$prefix.'CONDITIONS_VALUE']) && is_array($rawData[$prefix.'CONDITIONS_VALUE']))
	{
		foreach ($rawData[$prefix.'CONDITIONS_VALUE'] as $k => $val)
		{
			// Жесткая проверка: строка считается заполненной, если ее длина > 0.
			// Число 0 или строка "0" имеют длину 1, поэтому они ГАРАНТИРОВАННО пройдут проверку!
			if (strlen(trim($val)) > 0)
			{
				// Принудительно сохраняем как число/строку, не давая PHP сбросить 0
				$conditions[] = $val;			
				
				$types[] = $rawData[$prefix.'TYPE'][$k];
				
				// QUANTITY: проверяем на честную пустоту
				if (strlen(trim($rawData[$prefix.'CONDITIONS_QUANTITY'][$k])) == 0 || $rawData[$prefix.'CONDITIONS_QUANTITY'][$k] == "N")
					$quantities[] = "N";
				else
					$quantities[] = (int) $rawData[$prefix.'CONDITIONS_QUANTITY'][$k];
				
				// MAX_COUNT
				if (strlen(trim($rawData[$prefix.'MAX_COUNT'][$k])) == 0 || $rawData[$prefix.'MAX_COUNT'][$k] == "N")
					$maxs[] = "N";
				else
					$maxs[] = $rawData[$prefix.'MAX_COUNT'][$k];
				
				// MIN_COUNT
				if (strlen(trim($rawData[$prefix.'MIN_COUNT'][$k])) == 0 || $rawData[$prefix.'MIN_COUNT'][$k] == "N")
					$mins[] = "N";
				else
					$mins[] = $rawData[$prefix.'MIN_COUNT'][$k];
				
				if ($rawData[$prefix.'SET_PRICE'][$k] != "Y")
					$set_prices[] = 'N';
				else
					$set_prices[] = 'Y';
			}		
		}
	}

	if (is_object($adminSidePanelHelper))
	{
		$adminSidePanelHelper->decodeUriComponent();
	}

	$CONDITIONS = null;
	$obCond3 = new CSaleCondTree();
	
	$boolCond = $obCond3->Init(BT_COND_MODE_PARSE, BT_COND_BUILD_SALE, array('INIT_CONTROLS' => array(
		'SITE_ID' => $siteDef,
		'CURRENCY' => CSaleLang::GetLangCurrency($siteDef),
	)));
	
	if (!$boolCond)
	{
		if ($ex = $APPLICATION->GetException())
			$errors[] = $ex->GetString();
	}
	else
	{
		// 1. Парсим дерево условий на сервере из стандартного массива $_POST['rule']
		$CONDITIONS = $obCond3->Parse();
		
		if (empty($CONDITIONS))
		{
			if ($ex = $APPLICATION->GetException())
				$errors[] = $ex->GetString();
			$boolCondParseError = true;
		}
		else
		{
			// 2. Быстрый обход дерева условий на наличие классов, исполняющих PHP
			$hasPhpCondition = false;
			$stack = [$CONDITIONS];
			
			while (!empty($stack))
			{
				$node = array_pop($stack);
				if (isset($node['CLASS_ID']) && $node['CLASS_ID'] === 'CondSaleCmnAdvPHPExp')
				{
					$hasPhpCondition = true;
					break;
				}
				if (!empty($node['CHILDREN']) && is_array($node['CHILDREN']))
				{
					foreach ($node['CHILDREN'] as $child) 
					{
						$stack[] = $child;
					}
				}
			}
			// 3. Если обнаружено PHP-выражение — строго валидируем права текущего пользователя
			if ($hasPhpCondition)
			{
				$canExecutePhp = false;
				if (is_object($USER))
				{
					// Право имеют супер-администраторы сайта и группы с разрешением на изменение PHP-кода
					$canExecutePhp = $USER->IsAdmin() 
						|| (method_exists($USER, 'CanDoOperation') && $USER->CanDoOperation('edit_php'));
				}

				// Если у пользователя нет прав на сам модуль ИЛИ нет системного права на PHP в Битриксе
				if ($saleModulePermissions < 'W' || !$canExecutePhp)
				{
					$errors[] = Loc::getMessage('SCODER_BUYMORE_ERR_PHP_CONDITIONS_DENIED');
					$CONDITIONS = null; // Сбрасываем условия во избежание инъекции кода
					$boolCondParseError = true;
				}
			}
			// 4. Если проверка успешно пройдена — сериализуем для записи в базу данных
			if ($CONDITIONS !== null)
			{
				$CONDITIONS = serialize($CONDITIONS);
			}
		}
	}

	$prop = array(
		"SITE_ID" => $rawData[$prefix.'SITE_ID'],
		"PRICE_SORT" => $rawData[$prefix.'PRICE_SORT'],
		"CONDITIONS_VALUE" => $conditions,
		"TYPE" => $types,
		"CONDITIONS_QUANTITY" => $quantities,
		"MAX_COUNT" => $maxs,
		"MIN_COUNT" => $mins,
		"SET_PRICE" => $set_prices,
		"CONSIDER_QUANTITY" => $rawData[$prefix.'CONSIDER_QUANTITY'],
		"CHECK_COUPON" => $rawData[$prefix.'CHECK_COUPON'],
		"ONLY_COUPONS" => $rawData[$prefix.'ONLY_COUPONS'],
		"PRIORITY" => (int) $rawData[$prefix.'PRIORITY'],
		"SORT_2" => (int) $rawData[$prefix.'SORT_2'],
		"LAST_LEVEL_DISCOUNT" => $rawData[$prefix.'LAST_LEVEL_DISCOUNT'],
		"LAST_DISCOUNT" => $rawData[$prefix.'LAST_DISCOUNT'],
		"USER_GROUPS" => $rawData[$prefix.'USER_GROUPS'],
		"IBLOCKS" => $rawData[$prefix.'IBLOCKS'],
		"PRICE_TYPES" => $rawData[$prefix.'PRICE_TYPES'],
		"PRODUCTS" => $rawData[$prefix.'PRODUCTS'],
		"PRODUCTS_UNSET" => $rawData[$prefix.'PRODUCTS_UNSET'],
		"IS_FILTER" => $rawData[$prefix.'IS_FILTER'],
		"IS_FILTER_PARENT" => $rawData[$prefix.'IS_FILTER_PARENT'],
		"CONDITIONS" => $CONDITIONS,
	);

	$el = new CIBlockElement;

	if ($itemID > 0)
	{
		if ((int) CIBlockElement::GetIBlockByID($itemID) !== $set_iblock_id)
			$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
		if (!CIBlockRights::UserHasRightTo($set_iblock_id, $itemID, 'element_edit'))
			$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
		
		$result = $el->Update($itemID, $fields);
	}
	else
	{
		if (!CIBlockRights::UserHasRightTo($set_iblock_id, $set_iblock_id, 'element_add')
			&& CIBlock::GetPermission($set_iblock_id) < 'W')
			$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
		
		$itemID = $el->Add($fields);
	}
	
	if ($itemID>0)
	{
		CIBlockElement::SetPropertyValuesEx($itemID, $fields["IBLOCK_ID"], array("SET_PRICE" => false));		//хак: сначала сбрасываем множ. свойство, т.к. Битрикс почему то сохраняет не крректно
		CIBlockElement::SetPropertyValuesEx($itemID, $fields["IBLOCK_ID"], $prop);
		
		$fields["ID"] = $itemID;
		$fields["PROPERTY_VALUES"] = $prop;
		CScoderBuymoreEvents::reindex($itemID, $fields);
	}
	unset($result);
	unset($rawData);

	if (empty($errors))
	{
		if ((string)$request->getPost('apply') != '')
			LocalRedirect('scoder_buymore_element_edit.php?lang='.LANGUAGE_ID.'&ID='.$itemID.'&'.$control->ActiveTabParam().GetFilterParams('filter_', false));
		else
			LocalRedirect('scoder_buymore_elements.php?lang='.LANGUAGE_ID.GetFilterParams('filter_', false));
		
	}
}

$APPLICATION->SetTitle(
	$itemID == 0
	? (Loc::getMessage('SCODER_BUYMORE_EDIT_TITLE_ADD')
	)
	: (
		!$copy
		? Loc::getMessage('SCODER_BUYMORE_EDIT_TITLE_UPDATE', array('#ID#' => $itemID))
		: Loc::getMessage('SCODER_BUYMORE_EDIT_TITLE_COPY', array('#ID#' => $itemID))
	)
);

require($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_after.php');

$contextMenuItems = array(
	array(
		'ICON' => 'btn_list',
		'TEXT' => Loc::getMessage('SCODER_BASET_CONTEXT_EVENT_LIST'),
		'LINK' => 'scoder_buymore_elements.php?lang='.LANGUAGE_ID.GetFilterParams('filter_')
	)
);


$contextMenu = new CAdminContextMenu($contextMenuItems);
$contextMenu->Show();
unset($contextMenu, $contextMenuItems);

if (!empty($errors))
{
	$errorMessage = new CAdminMessage(
		array(
			'DETAILS' => implode('<br>', $errors),
			'TYPE' => 'ERROR',
			'MESSAGE' => Loc::getMessage('SCODER_BUYMORE_ERR_SAVE'),
			'HTML' => true
		)
	);
	echo $errorMessage->Show();
	unset($errorMessage);
}

$selectFields = array();
$ar_set = array();
if ($itemID>0)
{
	$ar_set = CScoderBuymore::GetProfileInfo($itemID);
}

if (!empty($errors))
{
	$ar_set = array_merge($ar_set, $fields);
	$ar_set = array_merge($ar_set, $prop);
}

CJSCore::Init(array("jquery3","ui.hint"));
$control->BeginPrologContent();

$control->EndPrologContent();
$control->BeginEpilogContent();
echo GetFilterHiddens("filter_");?>
<input type="hidden" name="Update" value="Y">
<input type="hidden" name="lang" value="<? echo LANGUAGE_ID; ?>">
<input type="hidden" name="ID" value="<? echo $itemID; ?>">
<?
if ($copy)
{
	?><input type="hidden" name="action" value="copy"><?
}

echo bitrix_sessid_post();
$control->EndEpilogContent();
$control->Begin(array(
	'FORM_ACTION' => 'scoder_buymore_element_edit.php?lang='.LANGUAGE_ID
));
$control->BeginNextFormTab();

	if ($itemID > 0 && !$copy)
		$control->AddViewField($prefix.'ID', Loc::getMessage('SCODER_BUYMORE_FIELD_ID'), $itemID, false);
	$control->AddCheckBoxField($prefix.'ACTIVE', Loc::getMessage('SCODER_BUYMORE_FIELD_ACTIVE'), false, array('Y', 'N'), $ar_set['ACTIVE'] == 'Y');
	$control->BeginCustomField("PERIOD", GetMessage('SCODER_BUYMORE_FIELD_DISCOUNTS_PERIOD'),false);
	?><tr id="tr_PERIOD">
		<td width="40%"><? echo $control->GetCustomLabelHTML(); ?></td>
		<td width="60%"><?
			$periodValue = '';
			if ('' != $ar_set['ACTIVE_FROM'] || '' != $ar_set['ACTIVE_TO'])
				$periodValue = CAdminCalendar::PERIOD_INTERVAL;

			echo CAdminCalendar::CalendarPeriodCustom(
				'ACTIVE_FROM',
				'ACTIVE_TO',
				$ar_set['ACTIVE_FROM'],
				$ar_set['ACTIVE_TO'],
				true,
				19,
				true,
				array(
					CAdminCalendar::PERIOD_EMPTY => GetMessage('SCODER_BUYMORE_EMPTY'),
					CAdminCalendar::PERIOD_INTERVAL => GetMessage('SCODER_BUYMORE_INTERVAL')
				),
				$periodValue
			);
		?></td>
	</tr><?
	$control->EndCustomField("PERIOD",
		'<input type="hidden" name="ACTIVE_FROM" value="'.htmlspecialcharsbx($ar_set['ACTIVE_FROM']).'">'.
		'<input type="hidden" name="ACTIVE_TO" value="'.htmlspecialcharsbx($ar_set['ACTIVE_FROM']).'">'
	);
		
	$control->AddEditField($prefix."NAME", Loc::getMessage("SCODER_BUYMORE_FIELD_NAME"), true, array("size"=>50, "maxlength"=>100), htmlspecialcharsbx($ar_set['NAME']));
	$control->AddEditField($prefix."SORT", Loc::getMessage("SCODER_BUYMORE_FIELD_SORT"), false, array("size"=>50, "maxlength"=>100), (int)$ar_set['SORT']);
	$control->BeginCustomField('SITE_ID', Loc::getMessage('SCODER_BUYMORE_SITE_ID'), true);
	?>
	<tr id="tr_SITE_ID" >
		<td width="40%"><? echo $control->GetCustomLabelHTML(); ?></td>
		<td width="60%">
			<select name="SITE_ID[]" size="5" multiple >
				<?foreach ($siteList as $siteId => $siteName):?>
					<option value="<?=$siteId;?>" <?if (is_array($ar_set["SITE_ID"]) && in_array($siteId,$ar_set["SITE_ID"])) echo "selected";?>><?=$siteName;?></option>
				<?endforeach?>
			</select>
		</td>
	</tr>
	<tr class="heading">
		<td colspan="2"><?=Loc::getMessage('SCODER_BUYMORE_CONDITIONS')?> </td>
	</tr>
	<?
	$control->EndCustomField('SITE_ID');
	
	$control->AddDropDownField(
		'PRICE_SORT',
		Loc::getMessage('SCODER_BUYMORE_SORT_PRICE'),
		true,
		$ar_types,
		$ar_set['PRICE_SORT']
	);

	$control->BeginCustomField('CONDITIONS_VALUE', Loc::getMessage('SCODER_BUYMORE_CONDITIONS'), true);

	$arConditions = array();
	if (is_array($ar_set["CONDITIONS_VALUE"]))
	{
		foreach ($ar_set["CONDITIONS_VALUE"] as $k => $val)
		{
			// Исходная логика совместимости: N и <= 0 превращаются в пустоту
			$quantity = (intval($ar_set["CONDITIONS_QUANTITY"][$k]) > 0 && $ar_set["CONDITIONS_QUANTITY"][$k] != "N") ? (float)$ar_set["CONDITIONS_QUANTITY"][$k] : '';
			$maxCount = (intval($ar_set["MAX_COUNT"][$k]) > 0 && $ar_set["MAX_COUNT"][$k] != "N") ? (float)$ar_set["MAX_COUNT"][$k] : '';
			$minCount = (intval($ar_set["MIN_COUNT"][$k]) > 0 && $ar_set["MIN_COUNT"][$k] != "N") ? (float)$ar_set["MIN_COUNT"][$k] : '';

			$arConditions[$k] = [
				'VALUE'     => (float)$val,
				'TYPE'      => isset($ar_set["TYPE"][$k]) ? $ar_set["TYPE"][$k] : 'P',
				'SET_PRICE' => isset($ar_set["SET_PRICE"][$k]) ? $ar_set["SET_PRICE"][$k] : 'N',
				'QUANTITY'  => $quantity,
				'MAX_COUNT' => $maxCount,
				'MIN_COUNT' => $minCount,
			];
		}
	}
	?>
	<style>
		.sc-table-container { max-width: 100%; overflow-x: auto; }
		.sc-full-width-table { width: 100%; }
		.sc-cell-center { text-align: center; }
		.sc-drag-icon { cursor: move; text-align: center; color: #999; font-size: 16px; user-select: none; }
		.sc-row-num { text-align: center; color: #666; font-weight: bold; }
		.sc-table-input, .sc-table-select { width: 100%; height: 26px; box-sizing: border-box; }
		.sc-table-input { padding: 0 5px; text-align: right; }
		.sc-table-select { padding: 0 3px; }
		.sc-btn-delete { padding: 0 6px; height: 24px; line-height: 22px; color: #b80000; font-weight: bold; cursor: pointer; }
		.sc-note-block { margin-top: 15px; }
	</style>

	<tr>
		<td colspan="2" class="adm-detail-content-cell-r sc-table-container">
			<div class="adm-list-table-wrap">
				<table id="scoder-buymore-table" class="adm-list-table sc-full-width-table">
					<thead>
						<tr class="adm-list-table-header">
							<td class="adm-list-table-cell" width="30"></td>
							<td class="adm-list-table-cell" width="40" style="text-align: center;"><div class="adm-list-table-text">№</div></td>
							<td class="adm-list-table-cell" width="120" style="text-align: center;"><div class="adm-list-table-text"><?=Loc::getMessage('SCODER_BUYMORE_VALUE')?></div></td>
							<td class="adm-list-table-cell" width="100" style="text-align: center;"><div class="adm-list-table-text"><?=Loc::getMessage('SCODER_BUYMORE_TYPE')?></div></td>
							<td class="adm-list-table-cell" width="110" style="text-align: center;"><div class="adm-list-table-text">
								<?=Loc::getMessage('SCODER_BUYMORE_SET_PRICE')?>
								<span class="adm-list-table-hint" onmouseover="BX.hint(this, '<?=CUtil::JSEscape(Loc::getMessage('SCODER_BUYMORE_SET_PRICE_HINT'))?>')"></span>
							</div></td>
							<td class="adm-list-table-cell" style="text-align: center;"><div class="adm-list-table-text"><?=Loc::getMessage('SCODER_BUYMORE_QUANTITY')?></div></td>
							<td class="adm-list-table-cell" style="text-align: center;"><div class="adm-list-table-text"><?=Loc::getMessage('SCODER_BUYMORE_MAX_COUNT')?></div></td>
							<td class="adm-list-table-cell" style="text-align: center;"><div class="adm-list-table-text"><?=Loc::getMessage('SCODER_BUYMORE_MIN_COUNT')?></div></td>
							<td class="adm-list-table-cell" width="60" style="text-align: center;"><div class="adm-list-table-text"><?=Loc::getMessage('SCODER_BUYMORE_DELETE')?></div></td>
						</tr>
					</thead>
					<tbody>
						<? foreach ($arConditions as $index => $row): ?>
							<tr class="adm-list-table-row buymore-row-item" draggable="true">
								<td class="adm-list-table-cell sc-drag-icon">☰</td>
								<td class="adm-list-table-cell sc-row-num"><?=($index + 1)?></td>
								<td class="adm-list-table-cell">
									<input type="number" class="adm-input-text sc-table-input" name="CONDITIONS_VALUE[<?=$index?>]" value="<?=$row['VALUE']?>" step="any">
								</td>
								<td class="adm-list-table-cell">
									<select name="TYPE[<?=$index?>]" class="sc-table-select">
										<option value="P" <?=($row['TYPE'] == 'P' ? 'selected' : '')?>><?=Loc::getMessage('SCODER_BUYMORE_TYPE_P')?></option>
										<option value="F" <?=($row['TYPE'] == 'F' ? 'selected' : '')?>><?=Loc::getMessage('SCODER_BUYMORE_TYPE_F')?></option>
									</select>
								</td>
								<td class="adm-list-table-cell sc-cell-center">
									<input type="hidden" name="SET_PRICE[<?=$index?>]" value="N">
									<input id="bm-set-price-<?=$index?>" type="checkbox" name="SET_PRICE[<?=$index?>]" value="Y" class="adm-designed-checkbox" <?=($row['SET_PRICE'] === 'Y' ? 'checked' : '')?>>
									<label class="adm-designed-checkbox-label" for="bm-set-price-<?=$index?>"></label>
								</td>
								<td class="adm-list-table-cell">
									<input type="number" class="adm-input-text sc-table-input" name="CONDITIONS_QUANTITY[<?=$index?>]" value="<?=$row['QUANTITY']?>" step="any">
								</td>
								<td class="adm-list-table-cell">
									<input type="number" class="adm-input-text sc-table-input" name="MAX_COUNT[<?=$index?>]" value="<?=$row['MAX_COUNT']?>" step="any">
								</td>
								<td class="adm-list-table-cell">
									<input type="number" class="adm-input-text sc-table-input" name="MIN_COUNT[<?=$index?>]" value="<?=$row['MIN_COUNT']?>" step="any">
								</td>
								<td class="adm-list-table-cell sc-cell-center">
									<button type="button" class="adm-btn sc-btn-delete" title="<?=Loc::getMessage('SCODER_BUYMORE_DELETE')?>" onclick="deleteBuyMoreRow(this)">&times;</button>
								</td>
							</tr>
						<? endforeach; ?>
						
						<? if (empty($arConditions)): ?>
							<tr class="adm-list-table-row buymore-row-item" draggable="true">
								<td class="adm-list-table-cell sc-drag-icon">☰</td>
								<td class="adm-list-table-cell sc-row-num">1</td>
								<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="CONDITIONS_VALUE[0]" value="0" step="any"></td>
								<td class="adm-list-table-cell">
									<select name="TYPE[0]" class="sc-table-select">
										<option value="P"><?=Loc::getMessage('SCODER_BUYMORE_TYPE_P')?></option>
										<option value="F"><?=Loc::getMessage('SCODER_BUYMORE_TYPE_F')?></option>
									</select>
								</td>
								<td class="adm-list-table-cell sc-cell-center">
									<input type="hidden" name="SET_PRICE[0]" value="N">
									<input id="bm-set-price-0" type="checkbox" name="SET_PRICE[0]" value="Y" class="adm-designed-checkbox">
									<label class="adm-designed-checkbox-label" for="bm-set-price-0"></label>
								</td>
								<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="CONDITIONS_QUANTITY[0]" value="" step="any"></td>
								<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="MAX_COUNT[0]" value="" step="any"></td>
								<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="MIN_COUNT[0]" value="" step="any"></td>
								<td class="adm-list-table-cell sc-cell-center">
									<button type="button" class="adm-btn sc-btn-delete" title="<?=Loc::getMessage('SCODER_BUYMORE_DELETE')?>" onclick="deleteBuyMoreRow(this)">&times;</button>
								</td>
							</tr>
						<? endif; ?>
					</tbody>
				</table>
			</div>
			
			<div style="padding-top: 10px;">
				<input type="button" value="<?=Loc::getMessage('SCODER_MORE')?>" id="add-buymore-row-btn" class="adm-btn adm-btn-add">
			</div>

			<div class="sc-note-block">
				<?=BeginNote().Loc::getMessage("SCODER_BUYMORE_COND").EndNote()?>
			</div>
		</td>
	</tr>
	<script>
	BX.ready(function(){
		var tableBody = document.querySelector('#scoder-buymore-table tbody');
		var addBtn = document.getElementById('add-buymore-row-btn');
		
		// --- 1. ДОБАВЛЕНИЕ СТРОКИ ---
		if(addBtn && tableBody) {
			addBtn.addEventListener('click', function(e){
				e.preventDefault();
				
				var rows = tableBody.querySelectorAll('.buymore-row-item');
				var maxIndex = -1;
				
				rows.forEach(function(row){
					var input = row.querySelector('input[name^="CONDITIONS_VALUE"]');
					if(input) {
						// Паттерн теперь ищет только чистые цифры без кавычек внутри скобок
						var match = input.name.match(/CONDITIONS_VALUE\[(\d+)\]/);
						if(match) {
							var idx = parseInt(match[1], 10);
							if(idx > maxIndex) maxIndex = idx;
						}
					}
				});
				
				var newKey = maxIndex + 1;
				var newNum = rows.length + 1;
				
				var tr = document.createElement('tr');
				tr.className = 'adm-list-table-row buymore-row-item';
				tr.setAttribute('draggable', 'true');
				
				// ВНИМАНИЕ: Все имена name генерируются СТРОГО без кавычек внутри скобок!
				tr.innerHTML = 
					'<td class="adm-list-table-cell sc-drag-icon">☰</td>' +
					'<td class="adm-list-table-cell sc-row-num">' + newNum + '</td>' +
					'<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="CONDITIONS_VALUE[' + newKey + ']" value="0" step="any"></td>' +
					'<td class="adm-list-table-cell">' +
						'<select name="TYPE[' + newKey + ']" class="sc-table-select">' +
							'<option value="P"><?=CUtil::JSEscape(Loc::getMessage('SCODER_BUYMORE_TYPE_P'))?></option>' +
							'<option value="F"><?=CUtil::JSEscape(Loc::getMessage('SCODER_BUYMORE_TYPE_F'))?></option>' +
						'</select>' +
					'</td>' +
					'<td class="adm-list-table-cell sc-cell-center">' +
						'<input type="hidden" name="SET_PRICE[' + newKey + ']" value="N">' +
						'<input id="bm-set-price-' + newKey + '" type="checkbox" name="SET_PRICE[' + newKey + ']" value="Y" class="adm-designed-checkbox">' +
						'<label class="adm-designed-checkbox-label" for="bm-set-price-' + newKey + '"></label>' +
					'</td>' +
					'<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="CONDITIONS_QUANTITY[' + newKey + ']" value="" step="any"></td>' +
					'<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="MAX_COUNT[' + newKey + ']" value="" step="any"></td>' +
					'<td class="adm-list-table-cell"><input type="number" class="adm-input-text sc-table-input" name="MIN_COUNT[' + newKey + ']" value="" step="any"></td>' +
					'<td class="adm-list-table-cell sc-cell-center">' +
						'<button type="button" class="adm-btn sc-btn-delete" title="<?=CUtil::JSEscape(Loc::getMessage('SCODER_BUYMORE_DELETE'))?>" onclick="deleteBuyMoreRow(this)">&times;</button>' +
					'</td>';
					
				tableBody.appendChild(tr);
			});
		}

		// --- 2. HTML5 DRAG & DROP API ---
		var dragSrcEl = null;

		tableBody.addEventListener('dragstart', function(e) {
			var row = e.target.closest('.buymore-row-item');
			if (!row) return;
			dragSrcEl = row;
			row.style.opacity = '0.5';
			e.dataTransfer.effectAllowed = 'move';
		});

		tableBody.addEventListener('dragover', function(e) {
			e.preventDefault();
			var row = e.target.closest('.buymore-row-item');
			if (!row || row === dragSrcEl) return;
			
			var rect = row.getBoundingClientRect();
			var next = (e.clientY - rect.top) / (rect.bottom - rect.top) > 0.5;
			tableBody.insertBefore(dragSrcEl, next ? row.nextSibling : row);
		});

		tableBody.addEventListener('dragend', function(e) {
			var row = e.target.closest('.buymore-row-item');
			if (row) row.style.opacity = '1';
			dragSrcEl = null;
			recalculateRowNumbers();
		});
		
		function recalculateRowNumbers() {
			var rows = tableBody.querySelectorAll('.buymore-row-item');
			rows.forEach(function(r, index) {
				var numCell = r.querySelector('.sc-row-num');
				if(numCell) numCell.textContent = index + 1;
			});
		}
		
		window.recalculateRowNumbers = recalculateRowNumbers;
	});

	function deleteBuyMoreRow(btn) {
		var row = btn.closest('.buymore-row-item');
		if(row) {
			row.remove();
			if(typeof window.recalculateRowNumbers === 'function') {
				window.recalculateRowNumbers();
			}
		}
	}
	</script>
	<?$control->EndCustomField('CONDITIONS_VALUE');?>
	<?
	$control->BeginCustomField('SECTION_ADDITIONALLY', Loc::getMessage('SCODER_BUYMORE_SECTION_PRIORITY'), true);
	?>
	<tr>
		<td width="40%"><?echo Loc::getMessage('SCODER_BUYMORE_CONSIDER_QUANTITY');?><span data-hint="<?echo Loc::getMessage('SCODER_BUYMORE_CONSIDER_QUANTITY_HINT');?>" data-hint-html data-hint-interactivity></span>
		</td>
		<td width="60%">
			<input type="hidden" name="CONSIDER_QUANTITY" value="N">
			<input type="checkbox" name="CONSIDER_QUANTITY" value="Y" id="designed_checkbox_consider_quantity" class="adm-designed-checkbox" <?if ($ar_set["CONSIDER_QUANTITY"] == "Y") echo "checked";?>/><label for="designed_checkbox_consider_quantity" class="adm-designed-checkbox-label" title=""></label>
		</td>
	</tr>
	<tr>
		<td width="40%"><?echo Loc::getMessage('SCODER_BUYMORE_CHECK_COUPON');?><span data-hint="<?echo Loc::getMessage('SCODER_BUYMORE_CHECK_COUPON_HINT');?>" data-hint-html data-hint-interactivity></span>
		</td>
		<td width="60%">
			<input type="hidden" name="CHECK_COUPON" value="N">
			<input type="checkbox" name="CHECK_COUPON" value="Y" id="designed_checkbox_check_coupon" class="adm-designed-checkbox" <?if ($ar_set["CHECK_COUPON"] == "Y") echo "checked";?>/><label for="designed_checkbox_check_coupon" class="adm-designed-checkbox-label" title=""></label>
		</td>
	</tr>
	<tr>
		<td width="40%"><?echo Loc::getMessage('SCODER_BUYMORE_ONLY_COUPONS');?><span data-hint="<?echo Loc::getMessage('SCODER_BUYMORE_CHECK_COUPON_HINT');?>" data-hint-html data-hint-interactivity></span>
		</td>
		<td width="60%">
			<input type="hidden" name="ONLY_COUPONS" value="N">
			<input type="checkbox" name="ONLY_COUPONS" value="Y" id="designed_checkbox_only_coupon" class="adm-designed-checkbox" <?if ($ar_set["ONLY_COUPONS"] == "Y") echo "checked";?>/><label for="designed_checkbox_only_coupon" class="adm-designed-checkbox-label" title=""></label>
		</td>
	</tr>
	<?
	$control->EndCustomField('SECTION_ADDITIONALLY');
	
	$control->BeginCustomField('SECTION_PRIORITY', Loc::getMessage('SCODER_BUYMORE_SECTION_PRIORITY'), true);
	?>
	<tr class="heading">
		<td colspan="2"><?=Loc::getMessage('SCODER_BUYMORE_SECTION_PRIORITY',array("#LANGUAGE_ID#"=>LANGUAGE_ID))?> </td>
	</tr>
	<?
	$control->EndCustomField('SECTION_PRIORITY');
	
	$control->AddEditField($prefix."PRIORITY", Loc::getMessage("SCODER_BUYMORE_PRIORITY"), false, array("size"=>20, "maxlength"=>30), (int) $ar_set['PRIORITY']);
	$control->AddEditField($prefix."SORT_2", Loc::getMessage("SCODER_BUYMORE_SORT_2"), false, array("size"=>20, "maxlength"=>30), (int) $ar_set['SORT_2']);
	$control->AddCheckBoxField($prefix."LAST_LEVEL_DISCOUNT", Loc::getMessage("SCODER_BUYMORE_LAST_LEVEL_DISCOUNT"), false, array('Y', 'N'), $ar_set['LAST_LEVEL_DISCOUNT'] == 'Y');
	$control->AddCheckBoxField($prefix."LAST_DISCOUNT", Loc::getMessage("SCODER_BUYMORE_LAST_DISCOUNT"), false, array('Y', 'N'), $ar_set['LAST_DISCOUNT'] == 'Y');
	
	$control->BeginCustomField('USER_GROUPS', Loc::getMessage('SCODER_BUYMORE_USER_GROUPS'), true);
	?>
	<tr class="heading">
		<td colspan="2"><?=Loc::getMessage('SCODER_BUYMORE_EDIT_TAB_NAME_GROUPS')?> </td>
	</tr>
	<tr id="tr_USER_GROUPS" >
		<td width="40%"><? echo $control->GetCustomLabelHTML(); ?></td>
		<td width="60%">
			<select name="USER_GROUPS[]" multiple size="8">
				<?
				foreach ($arUserGroups as $group)
				{
					$group['ID'] = (int)$group['ID'];
					$selected = (is_array($ar_set["USER_GROUPS"]) && in_array($group['ID'], $ar_set["USER_GROUPS"]) ? ' selected' : '');
					?>
						<option value="<? echo $group['ID']; ?>"<? echo $selected; ?>>[<? echo $group['ID']; ?>] <? echo htmlspecialcharsEx($group['NAME']); ?></option>
					<?
				}
			?>
			</select>
		</td>
	</tr>
	<?
	$control->EndCustomField('USER_GROUPS');
	
	$control->BeginCustomField('IBLOCKS', Loc::getMessage('SCODER_BUYMORE_IBLOCKS'), true);
	?>
	
	<tr id="tr_IBLOCKS" >
		<td width="40%"><? echo $control->GetCustomLabelHTML(); ?></td>
		<td width="60%">
			<?
			$btrue = false;
			if (!is_array($ar_set["IBLOCKS"]) || count($ar_set["IBLOCKS"])<=0)
				$btrue = true;
			?>
			<?if (is_array($arIblocks)):?>
				<select name="IBLOCKS[]" multiple size="5">
					<?foreach ($arIblocks as $key=> $arItem):?>
						<option value="<?=$arItem["IBLOCK_ID"];?>" <?if ($btrue || (is_array($ar_set["IBLOCKS"]) && in_array($arItem["IBLOCK_ID"],$ar_set["IBLOCKS"]))):?>selected<?endif;?>><?=$arItem["NAME"];?></option>
					<?endforeach?>
				</select>
			<?endif?>
		</td>
	</tr>
	
	<?
	$control->EndCustomField('IBLOCKS');
	
	$control->BeginCustomField('FILTER_ADDITIONALLY', Loc::getMessage('SCODER_BUYMORE_FILTERS'), true);
	?>
	
	<tr id="tr_IBLOCKS" >
		<td width="40%">
			<?=Loc::getMessage('SCODER_BUYMORE_PRICE_TYPES');?><span data-hint="<?echo Loc::getMessage('SCODER_BUYMORE_PRICE_TYPES_HINT');?>" data-hint-html data-hint-interactivity></span>
		</td>
		<td width="60%">
			<?if (is_array($arTypes)):?>
				<select name="PRICE_TYPES[]" multiple size="5">
					<?foreach ($arTypes as $key=> $arItem):?>
						<option value="<?=$arItem["ID"];?>" <?if (is_array($ar_set["PRICE_TYPES"]) && in_array($arItem["ID"],$ar_set["PRICE_TYPES"])):?>selected<?endif;?>><?=$arItem["NAME"];?></option>
					<?endforeach?>
				</select>
			<?endif?>
		</td>
	</tr>
	<tr>
		<td width="40%"><?echo Loc::getMessage('SCODER_BUYMORE_IS_FILTER');?><span data-hint="<?echo Loc::getMessage('SCODER_BUYMORE_IS_FILTER_HINT');?>" data-hint-html data-hint-interactivity></span>
		</td>
		<td width="60%">
			<input type="hidden" name="IS_FILTER" value="N">
			<input type="checkbox" name="IS_FILTER" value="Y" id="designed_checkbox_is_filter" class="adm-designed-checkbox" <?if ($ar_set["IS_FILTER"] == "Y") echo "checked";?>/><label for="designed_checkbox_is_filter" class="adm-designed-checkbox-label" title=""></label>
		</td>
	</tr>
	<tr>
		<td width="40%"><?echo Loc::getMessage('SCODER_BUYMORE_IS_FILTER_PARENT');?><span data-hint="<?echo Loc::getMessage('SCODER_BUYMORE_IS_FILTER_PARENT_HINT');?>" data-hint-html data-hint-interactivity></span>
		</td>
		<td width="60%">
			<input type="hidden" name="IS_FILTER_PARENT" value="N">
			<input type="checkbox" name="IS_FILTER_PARENT" value="Y" id="designed_checkbox_is_filter_parent" class="adm-designed-checkbox" <?if ($ar_set["IS_FILTER_PARENT"] == "Y") echo "checked";?>/><label for="designed_checkbox_is_filter_parent" class="adm-designed-checkbox-label" title=""></label>
		</td>
	</tr>
	<?	
	$control->EndCustomField('FILTER_ADDITIONALLY');
	
	$control->BeginCustomField('IBLOCKS_SETTINGS', Loc::getMessage('SCODER_BUYMORE_IBLOCKS'), true);
	if (is_array($ar_set["IBLOCKS"]) 
		&& $ar_set["IS_FILTER"] =='Y'):
		$res = CIBlock::GetList(
			Array("SORT" => "ASC"), 
			Array(), 
			false
		);
		while($ar_res = $res->Fetch())
		{
			if ($ar_res["ID"] != $set_iblock_id)
			{
				$ar_res["NAME"] = htmlspecialcharsbx($ar_res["NAME"]);
				$ar_iblocks[$ar_res["ID"]] = $ar_res["NAME"];
				$ar_iblocks_info[$ar_res["ID"]] = $ar_res;
			}
		}
		?>
		<?foreach($ar_set["IBLOCKS"] as $key => $iblock_id):?>
			<tr class="adm-detail-required-field">
				<td width="40%"><?=Loc::getMessage('SCODER_BUYMORE_PROPERTY_FILTER')?><?=$ar_iblocks_info[$iblock_id]["NAME"]?>:</td>
				<td valign="top" width="60%">
					<?
					if (is_array($ar_set["FILTERS_DESCRIPTION"]))
					{
						foreach ($ar_set["FILTERS_DESCRIPTION"] as $kk =>  $ib)
						{
							if ($ib == $iblock_id)
							{
								$filter = $ar_set["FILTERS"][$kk];
							}
						}
					}
					$str_id = 'SB_PROFILE_FILTER_' . $iblock_id . "_" . $ar_set["ID"];
					$arParams = array(
						"ID" => $ar_set["ID"],
						"TABLE_ID" => $str_id,
						"IBLOCK_ID" => $iblock_id,
						"IBLOCK_TYPE" => $ar_iblocks_info[$iblock_id]["IBLOCK_TYPE_ID"],
					);
					$filterFields = CScoderBuymore::__get_filters($arParams);
					?>
					<?
					if ($filter != '')
					{
						$ar_filter_value = unserialize($filter, ['allowed_classes' => false]);
						
						if ($ar_filter_value["preset_id"]!='')
							$preset_id = $ar_filter_value['preset_id'];
						elseif ($ar_filter_value["data"]['preset_id']!='')
						{
							$preset_id = $ar_filter_value["data"]['preset_id'];
							$ar_filter_value = $ar_filter_value["data"];
						}
						//переписываем кэш
						if ($preset_id!='')
						{
							$options = new \Bitrix\Main\UI\Filter\Options($str_id, NULL, NULL);
							$options->setFilterSettings($preset_id, $ar_filter_value, true, false);		//переписываем кэш фильтра
							
							$options->save();
						}
					}
					$params = array(
						"FILTER_ID" => $str_id,
						"GRID_ID" => "SCODER_BUYMORE_FILTERS_" . $iblock_id,
						"FILTER" => $filterFields,
						"FILTER_PRESETS" => array(),
						"ENABLE_LABEL" => true,
						"ENABLE_LIVE_SEARCH" => true
					);
				
					?>
					<?$APPLICATION->includeComponent(
						"bitrix:main.ui.filter",
						"",
						$params,
						false,
						array("HIDE_ICONS" => true)
					);?>
				</td>
			</tr>
		<?endforeach;?>
	<?endif?>
	<tr>
		<td width="40%"><? echo Loc::getMessage('SCODER_BUYMORE_PRODUCTS'); ?>
		</td>
		<td width="60%">
			<?_ShowElementPropertyField('PRODUCTS', array("MULTIPLE" => "Y"), $ar_set["PRODUCTS"], true); ?>
		</td>
	</tr>
	<tr>
		<td width="40%"><? echo Loc::getMessage('SCODER_BUYMORE_PRODUCTS_UNSET'); ?>
		</td>
		<td width="60%">
			<?_ShowElementPropertyField('PRODUCTS_UNSET', array("MULTIPLE" => "Y"), $ar_set["PRODUCTS_UNSET"], true); ?>
		</td>
	</tr>
	<?$control->EndCustomField('IBLOCKS_SETTINGS');?>
	<?$control->BeginCustomField('MORE_CONDITIONS', Loc::getMessage('SCODER_BUYMORE_IBLOCKS'), true);?>
	<tr class="heading">
		<td colspan="2"><?=Loc::getMessage('SCODER_BUYMORE_EDIT_TAB_NAME_COND_ADD')?> </td>
	</tr>
	<tr id="tr_CONDITIONS">
		<td valign="top" colspan="2">
			<div id="tree" style="position: relative; z-index: 1;text:left;"></div>
			<?
			if (!is_array($ar_set['CONDITIONS']))
			{
				if (CheckSerializedData($ar_set['CONDITIONS']))
					$ar_set['CONDITIONS'] = unserialize($ar_set['CONDITIONS'], ['allowed_classes' => false]);
				else
					$ar_set['CONDITIONS'] = '';
			}
			$arCondParams = array(
				'FORM_NAME' => $itemFormID,
				'CONT_ID' => 'tree',
				'JS_NAME' => 'JSSaleCond',
				'INIT_CONTROLS' => array(
					'SITE_ID' => $siteDef,
					'CURRENCY' => CSaleLang::GetLangCurrency($siteDef),
				),
			);
			$obCond = new CSaleCondTree();
			$boolCond = $obCond->Init(BT_COND_MODE_DEFAULT, BT_COND_BUILD_SALE, $arCondParams);
			if (!$boolCond)
			{
				if ($ex = $APPLICATION->GetException())
					echo $ex->GetString()."<br>";
			}
			else
			{
				$obCond->Show($ar_set['CONDITIONS']);
			}
			//$strCond = base64_encode(serialize($ar_set['CONDITIONS']));
			?>
		</td>
	</tr>
	<?$control->EndCustomField('MORE_CONDITIONS');?>
	<?
	$control->Buttons(
		array(
			'disabled' => $readOnly,
			'back_url' => "scoder_buymore_elements.php?lang=".LANGUAGE_ID.GetFilterParams('filter_')
		)
	);
	
	$control->Show();
	
?>
<script>
	BX.ready(function(){
		BX.UI.Hint.init(BX('<?=$itemFormID . "_form"?>'));
	});
</script>
<?require($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/epilog_admin.php');