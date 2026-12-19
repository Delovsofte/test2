<?
use \Bitrix\Main;
use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\Loader; 
use \Bitrix\Main\Config\Option;
use	\Bitrix\Iblock;
use \Bitrix\Iblock\PropertyTable;

Loc::loadMessages(__FILE__); 

Class CScoderBuymore
{
	const MODULE_ID = 'scoder.buymore';
	const IBLOCK_TYPE_ID = 'scoder_buymore';
	// не актуальная функция - оставлена для совместимости с версией 1.0
	public static function __check_conditions($fuser, $profile_id = 0)
	{
		$btrue = false;
		if (intval(CSaleBasket::GetBasketUserID())===$fuser)
			$btrue = true;
		
		foreach (GetModuleEvents(CScoderBuymoreEvents::MODULE_ID, "OnBeforeCheckConditions", true) as $arEvent)
		{
			$bEventRes = ExecuteModuleEventEx($arEvent, array(&$btrue, $fuser, $profile_id));
			if($bEventRes===false)
			{
				break;
			}	
		}
		return $btrue;
			
	}
	public static function __get_filters($arParams = array())
	{
		//if (!is_object($USER)) $USER = new CUser;
		
		$arIblocks = $boolSKU = $bCatalog = $bWorkflow =false;
		
		
		if (Loader::includeModule("catalog"))
			$bCatalog = true;
		if (Loader::includeModule("workflow"))
			$bWorkflow = true;
		
		$boolCatalogSet = true;
		$productTypeList = array();
		$boolCatalogRead = true;
		$boolCatalogPrice = true;
		
		$arIBTYPE = CIBlockType::GetByIDLang($arParams["IBLOCK_TYPE"], LANGUAGE_ID);			//возвращает языковые настройки типа информационных блоков 
		
		//собираем разделы
		$sectionItems = array();
		$sectionQueryObject = CIBlockSection::GetTreeList(Array("IBLOCK_ID"=>$arParams["IBLOCK_ID"]), array("ID", "NAME", "DEPTH_LEVEL"));
		while($arSection = $sectionQueryObject->Fetch())
			$sectionItems[$arSection["ID"]] = str_repeat(" . ", $arSection["DEPTH_LEVEL"]).$arSection["NAME"];
		
		if ($bCatalog)
		{
			//$boolCatalogSet = CBXFeatures::IsFeatureEnabled('CatCompleteSet');
			//$boolCatalogRead = $USER->CanDoOperation('catalog_read');
			//$boolCatalogPrice = $USER->CanDoOperation('catalog_price');
			
			$arCatalog = CCatalogSKU::GetInfoByIBlock($arParams["IBLOCK_ID"]);
			if (empty($arCatalog))
			{
				$bCatalog = false;
			}
			else
			{
				if (CCatalogSKU::TYPE_PRODUCT == $arCatalog['CATALOG_TYPE'] || CCatalogSKU::TYPE_FULL == $arCatalog['CATALOG_TYPE'])
				{
					if (CIBlockRights::UserHasRightTo($arCatalog['IBLOCK_ID'], $arCatalog['IBLOCK_ID'], "iblock_admin_display"))
					{
						$boolSKU = true;
					}
				}
				if (!$boolCatalogRead && !$boolCatalogPrice)
					$bCatalog = false;
				
				$productTypeList = CCatalogAdminTools::getIblockProductTypeList($arParams["IBLOCK_ID"], true);
			}
		}
		
		$filterFields = array(
			array(
				"id" => "NAME",
				"name" => GetMessage("IBLOCK_FIELD_NAME"),
				"filterable" => "?",
				"quickSearch" => "?",
				"default" => true
			),
			array(
				"id" => "ID",
				"name" => rtrim(GetMessage("IBLOCK_FILTER_FROMTO_ID"), ":"),
				"type" => "number",
				"filterable" => ""
			)
		);
		if ($arIBTYPE["SECTIONS"] == "Y")
		{
			$filterFields[] = array(
				"id" => "SECTION_ID",
				"name" => GetMessage("IBLOCK_FIELD_SECTION_ID"),
				"type" => "list",
				"items" => $sectionItems,
				"filterable" => ""
			);
			$filterFields[] = array(
				"id" => "INCLUDE_SUBSECTIONS",
				"name" => GetMessage("IBLOCK_INCLUDING_SUBSECTIONS"),
				"type" => "checkbox",
				"filterable" => "",
				"default" => true
			);
		}
		$filterFields[] = array(
			"id" => "DATE_MODIFY_FROM",
			"name" => GetMessage("IBLOCK_FIELD_TIMESTAMP_X"),
			"type" => "date",
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "MODIFIED_USER_ID",
			"name" => GetMessage("IBLOCK_FIELD_MODIFIED_BY"),
			"type" => "custom_entity",
			"selector" => array("type" => "user"),
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "DATE_CREATE",
			"name" => GetMessage("IBLOCK_EL_ADMIN_DCREATE"),
			"type" => "date",
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "CREATED_USER_ID",
			"name" => rtrim(GetMessage("IBLOCK_EL_ADMIN_WCREATE"), ":"),
			"type" => "custom_entity",
			"selector" => array("type" => "user"),
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "DATE_ACTIVE_FROM",
			"name" => GetMessage("IBEL_A_ACTFROM"),
			"type" => "date",
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "DATE_ACTIVE_TO",
			"name" => GetMessage("IBEL_A_ACTTO"),
			"type" => "date",
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "ACTIVE",
			"name" => GetMessage("IBLOCK_FIELD_ACTIVE"),
			"type" => "list",
			"items" => array(
				"Y" => GetMessage("IBLOCK_YES"),
				"N" => GetMessage("IBLOCK_NO")
			),
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "SEARCHABLE_CONTENT",
			"name" => rtrim(GetMessage("IBLOCK_EL_ADMIN_DESC"), ":"),
			"filterable" => "?"
		);
		if ($bWorkFlow)
		{
			$workflowStatus = array();
			$rs = CWorkflowStatus::GetDropDownList("Y");
			while ($arRs = $rs->GetNext())
				$workflowStatus[$arRs["REFERENCE_ID"]] = $arRs["REFERENCE"];
			
			$filterFields[] = array(
				"id" => "WF_STATUS",
				"name" => GetMessage("IBLIST_A_STATUS"),
				"type" => "list",
				"items" => $workflowStatus,
				"filterable" => ""
			);
		}
		$filterFields[] = array(
			"id" => "CODE",
			"name" => GetMessage("IBEL_A_CODE"),
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "EXTERNAL_ID",
			"name" => GetMessage("IBEL_A_EXTERNAL_ID"),
			"filterable" => ""
		);
		$filterFields[] = array(
			"id" => "TAGS",
			"name" => GetMessage("IBEL_A_TAGS"),
			"filterable" => "?"
		);

		if ($bCatalog)
		{			
			$filterFields[] = array(
				"id" => "CATALOG_TYPE",
				"name" => GetMessage("IBEL_CATALOG_TYPE"),
				"type" => "list",
				"items" => $productTypeList,
				"params" => array("multiple" => "Y"),
				"filterable" => ""
			);
			if ($boolCatalogSet)
			{
				$filterFields[] = array(
					"id" => "CATALOG_BUNDLE",
					"name" => GetMessage("IBEL_CATALOG_BUNDLE"),
					"type" => "list",
					"items" => array(
						"Y" => GetMessage("IBLOCK_YES"),
						"N" => GetMessage("IBLOCK_NO")
					),
					"filterable" => ""
				);
			}
			$filterFields[] = array(
				"id" => "CATALOG_AVAILABLE",
				"name" => GetMessage("IBEL_CATALOG_AVAILABLE"),
				"type" => "list",
				"items" => array(
					"Y" => GetMessage("IBLOCK_YES"),
					"N" => GetMessage("IBLOCK_NO")
				),
				"filterable" => ""
			);
		}
		$sTableID = $arParams["TABLE_ID"];
		$propertyManager = new Iblock\Helpers\Filter\PropertyManager($arParams["IBLOCK_ID"]);
		$filterFields = array_merge($filterFields, $propertyManager->getFilterFields());
		if ($sTableID != "")
			$propertyManager->renderCustomFields($sTableID);
		
		if ($boolSKU)
		{
			$propertySKUManager = new Iblock\Helpers\Filter\PropertyManager($arCatalog["IBLOCK_ID"]);
			$propertySKUFilterFields = $propertySKUManager->getFilterFields();
			$filterFields = array_merge($filterFields, $propertySKUFilterFields);
			if ($sTableID != "")
				$propertySKUManager->renderCustomFields($sTableID);
		}
		
		return $filterFields;
	}
	//вспомогательная функция, подготавливает фильтр
	public static function CreateFilter(array $filterFields, array &$arFilter , array $filterData = array())
	{
		$filterable = array();
		$quickSearchKey = "";
		foreach ($filterFields as $filterField)
		{
			if (isset($filterField["quickSearch"]))
			{
				$quickSearchKey = $filterField["quickSearch"].$filterField["id"];
			}
			$filterable[$filterField["id"]] = $filterField["filterable"];
		}

		foreach ($filterData as $fieldId => $fieldValue)
		{
			if ((is_array($fieldValue) && empty($fieldValue)) || (is_string($fieldValue) && strlen($fieldValue) <= 0))
			{
				continue;
			}

			if (substr($fieldId, -5) == "_from")
			{
				$realFieldId = substr($fieldId, 0, strlen($fieldId)-5);
				if (!array_key_exists($realFieldId, $filterable))
				{
					continue;
				}
				if (substr($realFieldId, -2) == "_1")
				{
					$arFilter[$realFieldId] = $fieldValue;
				}
				else
				{
					if (!empty($filterData[$realFieldId."_numsel"]) && $filterData[$realFieldId."_numsel"] == "more")
						$filterPrefix = ">";
					else
						$filterPrefix = ">=";
					$arFilter[$filterPrefix.$realFieldId] = trim($fieldValue);
				}
			}
			elseif (substr($fieldId, -3) == "_to")
			{
				$realFieldId = substr($fieldId, 0, strlen($fieldId)-3);
				if (!array_key_exists($realFieldId, $filterable))
				{
					continue;
				}
				if (substr($realFieldId, -2) == "_1")
				{
					$realFieldId = substr($realFieldId, 0, strlen($realFieldId)-2);
					$arFilter[$realFieldId."_2"] = $fieldValue;
				}
				else
				{
					if (!empty($filterData[$realFieldId."_numsel"]) && $filterData[$realFieldId."_numsel"] == "less")
						$filterPrefix = "<";
					else
						$filterPrefix = "<=";
					$arFilter[$filterPrefix.$realFieldId] = trim($fieldValue);
				}
			}
			else
			{
				if (array_key_exists($fieldId, $filterable))
				{
					$filterPrefix = $filterable[$fieldId];
					$arFilter[$filterPrefix.$fieldId] = $fieldValue;
				}
				if ($fieldId == "FIND" && trim($fieldValue) && $quickSearchKey)
				{
					$arFilter[$quickSearchKey] = $fieldValue;
				}
			}
		}
	}
	public static function getListProperty($iblockId = 0): array
	{
		if ($listProperty === null && $iblockId >0)
		{
			$listProperty = [];
			$iterator = PropertyTable::getList([
				'select' => ['*'],
				'filter' => [
					'=IBLOCK_ID' => $iblockId,
					'=ACTIVE' => 'Y',
					'=FILTRABLE' => 'Y',
				],
				'order' => [
					'SORT' => 'ASC',
					'NAME' => 'ASC',
				],
			]);
			while ($property = $iterator->fetch())
			{
				$property['FIELD_ID'] = 'PROPERTY_'.$property['ID'];
				$property['USER_TYPE_SETTINGS'] = $property['USER_TYPE_SETTINGS_LIST'];
				unset($property['USER_TYPE_SETTINGS_LIST']);
				$property['PROPERTY_USER_TYPE'] = (!empty($property['USER_TYPE']) ?
					\CIBlockProperty::GetUserType($property['USER_TYPE']) : []);
				$listProperty[$property['FIELD_ID']] = $property;
			}
			unset($property, $iterator);
		}

		return $listProperty;
	}
	public static function PropertyManagerCreateFilter(array $basefilterFields, array $params, array &$filter)
	{
		if (empty($filter))
		{
			return;
		}

		$listProperty = self::getListProperty($params["IBLOCK_ID"]);
		if (empty($listProperty))
		{
			return;
		}
		$filterId = $params["TABLE_ID"];
		
		$filterFields = [];
		foreach($basefilterFields as $row)
		{
			$filterFields[$row['id']] = $row;
		}
		foreach (array_keys($filter) as $index)
		{
			$indexData = \CIBlock::MkOperationFilter($index);
			$propertyId = $indexData['FIELD'];

			if (!isset($listProperty[$propertyId]))
			{
				continue;
			}

			if (isset($filterFields[$propertyId]['customFilter']))
			{
				$row = $filterFields[$propertyId];
				$filtered = false;
				call_user_func_array(
					$row['customFilter'],
					[
						$row['property'],
						[
							"VALUE" => $row["id"],
							"FILTER_ID" => $filterId,
						],
						&$filter,
						&$filtered,
					]
				);
				if (isset($filter[$row['id']]) && is_string($filter[$row['id']])) 
				{
					$decoded = Bitrix\Main\Web\Json::decode($filter[$row['id']], true);
					if (json_last_error() === JSON_ERROR_NONE) 
					{
						if (array_keys($decoded) !== range(0, count($decoded) - 1)) 
						{
							// ассоциативный массив
							$filter[$row['id']] = array_keys($decoded);
						} 
						else 
						{
							// обычный массив значений
							$filter[$row['id']] = $decoded;
						}
					}
				}
				unset($filtered);
				unset($row);
			}
			elseif (isset($listProperty[$propertyId]['PROPERTY_USER_TYPE']['AddFilterFields']))
			{
				$filtered = false;
				$row = $listProperty[$propertyId];
				call_user_func_array(
					$row['PROPERTY_USER_TYPE']['AddFilterFields'],
					[
						$row,
						[
							'VALUE' => $row['FIELD_ID'],
							'FILTER_ID' => $filterId,
						],
						&$filter,
						&$filtered,
					]
				);
				unset($filtered);
				unset($row);
			}
			else
			{
				switch ($listProperty[$propertyId]['PROPERTY_TYPE'])
				{
					case PropertyTable::TYPE_STRING:
					case PropertyTable::TYPE_NUMBER:
						$value = (string)$filter[$index];
						if ($value === '')
						{
							unset($filter[$index]);
						}
						unset($value);
						break;
					case PropertyTable::TYPE_LIST:
					case PropertyTable::TYPE_ELEMENT:
					case PropertyTable::TYPE_SECTION:
						if (is_array($filter[$index]))
						{
							$newValues = [];
							foreach ($filter[$index] as $value)
							{
								$newValues[] = ($value === 'NOT_REF' ? false : $value);
							}
							unset($filter[$index]);
							if (!empty($newValues))
							{
								$filter['=' . $propertyId] = $newValues;
							}
							unset($newValues);
						}
						else
						{
							$value = $filter[$index];
							unset($filter[$index]);
							if ($value === 'NOT_REF')
							{
								$value = false;
							}
							$filter['='.$propertyId] = $value;
							unset($value);
						}
						break;
				}
			}
		}
		unset($filterFields);
		unset($listProperty);
	}
	public static function GetProfileInfo($set_id = 0, $check_active = false)
	{
		$return = false;
		if ($set_id)
		{
			$filter = array(
				'ID' => (int)$set_id,
				'IBLOCK_ID' => (int)Option::get(self::MODULE_ID, 'scoder_buymore_profiles'),
			);
			if ($check_active===true)
			{
				$filter["ACTIVE"] = "Y";
			}
			$rsData = CIBlockElement::GetList(
				array(),
				$filter,
				false,
				false,
				Array("ID","NAME","ACTIVE","ACTIVE_FROM","ACTIVE_TO","IBLOCK_ID","SORT","PROPERTY_*")
			);

			if ($ob  = $rsData->GetNextElement())
			{
				$arElement = $ob->GetFields();  
				$arElement["PROPERTIES"] = $ob->GetProperties();
				if (is_array($arElement["PROPERTIES"]))
				{
					foreach ($arElement["PROPERTIES"] as $property_code => $ar_property)
					{
						$arElement[$property_code] = $arElement["PROPERTIES"][$property_code]["~VALUE"];
						$arElement[$property_code . "_DESCRIPTION"] = $arElement["PROPERTIES"][$property_code]["~DESCRIPTION"];
					}
				}
				
				$return = $arElement;				
			}
		}
		return $return;
	}
	public static function __InstallDB($arParams = array())
	{
		global $DB;
	
		$btrue = false;
		$db_iblock_type = CIBlockType::GetList(array("ID"=>"DESC"),array("ID"=>self::IBLOCK_TYPE_ID));
		if (!$ar_iblock_type = $db_iblock_type->Fetch())
		{
			$arFields = Array(
				'ID'=> self::IBLOCK_TYPE_ID,
				'SECTIONS'=>'Y',
				'IN_RSS'=>'N',
				'SORT'=>5000,
				'LANG'=>Array(
					'ru'=>Array(
						'NAME'=> GetMessage('SCODER_BUYMORE_IBLOCK_TYPE_NAME'),
						'SECTION_NAME'=>GetMessage('SCODER_BUYMORE_SECTION_NAME'),
						'ELEMENT_NAME'=>GetMessage('SCODER_BUYMORE_ELEMENT_NAME')
					),
					'en'=>Array(
						'NAME'=>'Scoder: Buy more - pay less',
						'SECTION_NAME'=>'Sections',
						'ELEMENT_NAME'=>'Products'
					)
				)
			);
			$obBlocktype = new CIBlockType;
			$DB->StartTransaction();
			$res = $obBlocktype->Add($arFields);
			if(!$res)
			{
			   
			}
			else
			{
			   $DB->Commit();
			   $btrue = true;
			}
		}
		else
			$btrue = true;
		
		if ($btrue)
		{
			//создание инфоблока
			if (isset($arParams['objects']) && is_array($arParams['objects']))
			{
				$ar_iblocks = $arParams['objects'];
			}
			else
			{
				$ar_iblocks = array(
					'profiles',			//Настройки
				);
			}
			$sites = array();
			$rsSites = CSite::GetList($by = 'sort', $order = 'asc', Array());
			while ($arRes = $rsSites->GetNext()) {
				$sites[] =  $arRes['ID'];
			}
			$ib = new CIBlock;
			foreach ($ar_iblocks as $code)
			{
				$arFields = Array(
					"ACTIVE" => "Y",
					"NAME" => GetMessage('SCODER_BUYMORE_IBLOCK_' . $code),
					"CODE" => "scoder_buymore_" . $code,
					"LIST_PAGE_URL" => "",
					"SECTION_PAGE_URL" => "",
					"DETAIL_PAGE_URL" => "",
					"IBLOCK_TYPE_ID" => self::IBLOCK_TYPE_ID,
					"SITE_ID" => $sites,
					"SORT" => 500,
					"INDEX_SECTION" => "N",
					"INDEX_ELEMENT" => "N",
					"GROUP_ID" => Array("2"=>"R")
				);
				$res = CIBlock::GetList(
					Array(), 
					Array(
						'TYPE'=>self::IBLOCK_TYPE_ID, 
						"CODE"=> "scoder_buymore_" . $code
					), 
					false
				);
				if ($ar_sub_res = $res->Fetch())
				{
					$ar_res = $ar_sub_res;
				}
				else
				{
					$res = CIBlock::GetList(
						Array(), 
						Array(
							'TYPE'=> ToUpper(self::IBLOCK_TYPE_ID), 
							"CODE"=> "scoder_buymore_" . $code
						), 
						false
					);
					if ($ar_sub_res = $res->Fetch())
					{
						$ar_res = $ar_sub_res;
					}
				}
				if (!empty($ar_res))
				{
					$ID = $ar_res["ID"];
					$res = $ib->Update($ar_res["ID"], $arFields);
				}
				else
				{
					$ID = $ib->Add($arFields);	
				}
				//если инфоблок создан или есть
				if ($ID > 0)
				{
					//создание свойств
					switch ($code) {
						case "profiles":
							Option::set(self::MODULE_ID, "scoder_buymore_profiles",$ID);		//установка опции
							$ar = array(
								"SITE_ID" => array("IS_REQUIRED" => "Y","PROPERTY_TYPE" => "S","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_SITE_ID'),'SORT' => 100),
								"PRICE_SORT" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_PRICE_SORT'),'SORT' => 200),
								"CONDITIONS_VALUE" => array("IS_REQUIRED" => "Y","PROPERTY_TYPE" => "N","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_CONDITIONS_VALUE'),'SORT' => 300),
								"TYPE" => array("IS_REQUIRED" => "Y","PROPERTY_TYPE" => "S","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_TYPE'),'SORT' => 400),
								"CONDITIONS_QUANTITY" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_CONDITIONS_QUANTITY'),'SORT' => 500),
								"MAX_COUNT" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_MAX_COUNT'),'SORT' => 600),
								"MIN_COUNT" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_MIN_COUNT'),'SORT' => 650),
								"SET_PRICE" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_SET_PRICE'),'SORT' => 670),
								"CONSIDER_QUANTITY" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_CONSIDER_QUANTITY'),'SORT' => 700),
								"CHECK_COUPON" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_CHECK_COUPON'),'SORT' => 800),
								"ONLY_COUPONS" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_ONLY_COUPONS'),'SORT' => 900),
								"PRIORITY" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "N","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_PRIORITY'),'SORT' => 1000),
								"SORT_2" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "N","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_SORT_2'),'SORT' => 1100),
								"LAST_LEVEL_DISCOUNT" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_LAST_LEVEL_DISCOUNT'),'SORT' => 1200),
								"LAST_DISCOUNT" => array("IS_REQUIRED" => "Y","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_LAST_DISCOUNT'),'SORT' => 1300),
								"USER_GROUPS" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "N","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_USER_GROUPS'),'SORT' => 1400),
								"IBLOCKS" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "N","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_IBLOCKS'),'SORT' => 1500),
								"PRICE_TYPES" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "N","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_PRICE_TYPES'),'SORT' => 1550),
								"PRODUCTS" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "E","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_PRODUCTS'),'SORT' => 1600),
								"PRODUCTS_UNSET" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "E","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_PRODUCTS_UNSET'),'SORT' => 1700),
								"IS_FILTER" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_IS_FILTER'),'SORT' => 1900),
								"IS_FILTER_PARENT" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_IS_FILTER_PARENT'),'SORT' => 2000),
								"FILTERS" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","MULTIPLE" => "Y","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_FILTERS'),'SORT' => 2100),
								"CONDITIONS" => array("IS_REQUIRED" => "N","PROPERTY_TYPE" => "S","NAME"=>GetMessage('SCODER_BUYMORE_PROPERTY_CONDITIONS'),'SORT' => 2300),
							);
							break;
						
					}
					if (is_array($ar))
					{
						$iblockproperty = new CIBlockProperty;
						foreach ($ar as $prop_code => $arItem)
						{
							$arFields = Array(
								"NAME" => $arItem["NAME"],
								"PROPERTY_TYPE" => $arItem["PROPERTY_TYPE"],
								"IS_REQUIRED" => $arItem["IS_REQUIRED"],
								"ACTIVE" => "Y",
								"SORT" => "500",
								"CODE" => $prop_code,
								"IBLOCK_ID" => $ID,
							);
							if (isset($arItem['DEFAULT_VALUE']))
								$arFields['DEFAULT_VALUE'] = $arItem['DEFAULT_VALUE'];
							if (isset($arItem['SORT']))
								$arFields['SORT'] = $arItem['SORT'];
							if (isset($arItem['MULTIPLE']))
								$arFields['MULTIPLE'] = $arItem['MULTIPLE'];
							$properties = CIBlockProperty::GetList(Array("sort"=>"asc", "name"=>"asc"), Array("CODE"=>$prop_code, "IBLOCK_ID"=>$ID));
							if ($prop_fields = $properties->GetNext())
							{
								$PropertyID = $prop_fields["ID"];
								$result = $iblockproperty->Update($prop_fields["ID"],$arFields);
							}
							else
							{
								if ($PropertyID = $iblockproperty->Add($arFields));
								{
									
								}
							}
						}
					}
				}
				unset($ID);
			}
		}
		
		return true;
	}
}
?>