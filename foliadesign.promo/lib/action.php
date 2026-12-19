<?php

namespace Foliadesign\Promo;

/**
 * Действие правила корзины «Акция». В правило компилируется вызов Engine::apply() с настройками акции,
 * поэтому приоритеты, купоны, период и группы покупателей работают как у любого правила корзины.
 */
class Action extends \CGlobalCondCtrl
{
	public static function GetControlID()
	{
		return 'FoliadesignPromo';
	}

	public static function IsGroup($strControlID = false)
	{
		return 'Y';
	}

	public static function onBuild()
	{
		return new \Bitrix\Main\EventResult(
			\Bitrix\Main\EventResult::SUCCESS,
			static::GetControlDescr() + ['GROUP' => 'Y', 'EXECUTE_MODULE' => 'sale'],
			'sale'
		);
	}

	/** Описание для стандартного редактора правил корзины: акция видна одной строкой, правится в разделе модуля. */
	public static function GetControlShow($arParams)
	{
		return [
			'controlId' => static::GetControlID(),
			'group' => true,
			'label' => 'Акция модуля «Акции 2+1 и комплекты»',
			'defaultText' => '',
			'showIn' => [\CSaleActionCtrlGroup::GetControlID()],
			'control' => ['Акция модуля «Акции 2+1 и комплекты». Условия меняются в разделе Маркетинг → Акции 2+1 и комплекты.'],
		];
	}

	public static function GetConditionShow($arParams)
	{
		return ['id' => $arParams['COND_NUM'], 'controlId' => static::GetControlID(), 'values' => []];
	}

	/**
	 * Стандартный редактор при сохранении правила присылает только идентификатор действия.
	 * Настройки акции берутся из таблицы модуля по ID правила, иначе они потерялись бы.
	 */
	public static function Parse($arOneCondition)
	{
		$discountId = (int)(\Bitrix\Main\Context::getCurrent()->getRequest()->get('ID') ?? 0);
		$cfg = $discountId > 0 ? Store::engineConfigByDiscount($discountId) : null;
		return $cfg ? ['cfg' => $cfg, 'All' => 'AND', 'True' => 'True'] : false;
	}

	public static function Generate($arOneCondition, $arParams, $arControl, $arSubs = false)
	{
		if (empty($arOneCondition['cfg']) || !is_array($arOneCondition['cfg']))
		{
			return '';
		}
		// Проверка модуля — чтобы правило молча не срабатывало, если модуль удалён. После пробного периода
		// модуль не подключается, но запущенные акции считаются до даты окончания (lib/trial.php).
		return "((\\Bitrix\\Main\\Loader::includeModule('foliadesign.promo') || (class_exists('\\\\Foliadesign\\\\Promo\\\\Trial') && \\Foliadesign\\Promo\\Trial::expired()))"
			. " ? \\Foliadesign\\Promo\\Engine::apply({$arParams['ORDER']}, " . var_export($arOneCondition['cfg'], true) . ') : null)';
	}
}
