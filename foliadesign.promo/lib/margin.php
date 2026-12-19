<?php

namespace Foliadesign\Promo;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;

/**
 * Защита маржи (включается в настройках модуля). Скидка акции не опускает цену товара ниже минимальной:
 * закупочная цена + наценка в процентах и (или) цена выбранного типа (например, «МРЦ»). Цена строки
 * к моменту расчёта акции уже учитывает скидки, применённые раньше (скидки каталога, правила корзины
 * с меньшим приоритетом), поэтому акция берёт только то, что осталось до минимума.
 *
 * Настройки читаются при каждом расчёте, а не компилируются в правило: включение и смена наценки
 * действуют сразу на все акции без пересохранения.
 */
class Margin
{
	private const MODULE = 'foliadesign.promo';

	/** @var array<int, array{p: ?float, pc: string, t: ?float, tc: string}> данные товаров за запрос */
	private static array $cache = [];
	/** @var array<int, float> товары, скидку на которые ограничила защита: ID товара => минимальная цена */
	private static array $hits = [];

	public static function enabled(): bool
	{
		return Option::get(self::MODULE, 'margin', 'N') === 'Y';
	}

	/** Настройки: наценка %, тип цены-минимума (0 — нет), что делать без закупочной цены. */
	public static function settings(): array
	{
		return [
			'percent' => max(0.0, min(1000.0, (float)Option::get(self::MODULE, 'margin_percent', '0'))),
			'price_type' => max(0, (int)Option::get(self::MODULE, 'margin_price_type', '0')),
			'missing' => Option::get(self::MODULE, 'margin_missing', 'allow') === 'block' ? 'block' : 'allow',
		];
	}

	/**
	 * Минимальная цена единицы товара по строкам корзины в валюте строки: [код строки => цена].
	 * Строки без ограничения в ответ не попадают. Пустой ответ, если защита выключена.
	 */
	public static function floors(array $rows): array
	{
		if (!self::enabled() || !$rows || !Loader::includeModule('catalog'))
		{
			return [];
		}
		$set = self::settings();
		self::load(array_map(static fn($r) => (int)($r['PRODUCT_ID'] ?? 0), $rows), $set['price_type']);
		$out = [];
		foreach ($rows as $code => $row)
		{
			$id = (int)($row['PRODUCT_ID'] ?? 0);
			$currency = (string)($row['CURRENCY'] ?? '');
			$data = self::$cache[$id] ?? null;
			if ($id <= 0 || $data === null)
			{
				continue;
			}
			$floor = null;
			if ($data['p'] !== null && $data['p'] > 0)
			{
				$floor = self::convert($data['p'], $data['pc'], $currency) * (1 + $set['percent'] / 100);
			}
			elseif ($set['missing'] === 'block')
			{
				// Закупочная цена не заполнена — акция на товар не действует
				$floor = (float)($row['PRICE'] ?? 0);
			}
			if ($data['t'] !== null && $data['t'] > 0)
			{
				$floor = max($floor ?? 0.0, self::convert($data['t'], $data['tc'], $currency));
			}
			if ($floor !== null && $floor > 0)
			{
				// В целых копейках вверх: минимум не нарушается и после округления цены
				$out[$code] = ceil(round($floor * 100, 6)) / 100;
			}
		}
		return $out;
	}

	/** Ограничивает скидки акции по строкам: [код строки => рубли на строку]. */
	public static function cap(array $rows, array $discounts): array
	{
		$floors = self::floors(array_intersect_key($rows, $discounts));
		foreach ($floors as $code => $floor)
		{
			$price = (float)($rows[$code]['PRICE'] ?? 0);
			$qty = (float)($rows[$code]['QUANTITY'] ?? 0);
			$max = max(0.0, ($price - $floor) * $qty);
			if ($discounts[$code] > $max + 0.005)
			{
				$discounts[$code] = $max;
				self::$hits[(int)($rows[$code]['PRODUCT_ID'] ?? 0)] = $floor;
			}
		}
		return array_filter($discounts, static fn($v) => $v > 0.005);
	}

	/** Товары, скидку на которые ограничила защита в этом запросе (для пробной корзины). */
	public static function hits(): array
	{
		return self::$hits;
	}

	public static function resetHits(): void
	{
		self::$hits = [];
	}

	/** Типы цен каталога для настройки: [ID => название]. */
	public static function priceTypes(): array
	{
		if (!Loader::includeModule('catalog'))
		{
			return [];
		}
		$out = [];
		$res = \Bitrix\Catalog\GroupTable::getList(['select' => ['ID', 'NAME', 'LANG_NAME' => 'CURRENT_LANG.NAME'], 'order' => ['SORT' => 'ASC', 'ID' => 'ASC']]);
		while ($r = $res->fetch())
		{
			$out[(int)$r['ID']] = (string)($r['LANG_NAME'] ?: $r['NAME']);
		}
		return $out;
	}

	private static function load(array $ids, int $priceType): void
	{
		$ids = array_values(array_diff(array_unique(array_filter($ids)), array_keys(self::$cache)));
		if (!$ids)
		{
			return;
		}
		foreach ($ids as $id)
		{
			self::$cache[$id] = ['p' => null, 'pc' => '', 't' => null, 'tc' => ''];
		}
		$res = \Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'PURCHASING_PRICE', 'PURCHASING_CURRENCY'], 'filter' => ['@ID' => $ids]]);
		while ($r = $res->fetch())
		{
			if ($r['PURCHASING_PRICE'] !== null && $r['PURCHASING_PRICE'] !== '')
			{
				self::$cache[(int)$r['ID']]['p'] = (float)$r['PURCHASING_PRICE'];
				self::$cache[(int)$r['ID']]['pc'] = (string)$r['PURCHASING_CURRENCY'];
			}
		}
		if ($priceType > 0)
		{
			$res = \Bitrix\Catalog\PriceTable::getList(['select' => ['PRODUCT_ID', 'PRICE', 'CURRENCY'],
				'filter' => ['@PRODUCT_ID' => $ids, '=CATALOG_GROUP_ID' => $priceType]]);
			while ($r = $res->fetch())
			{
				// Если у типа цены несколько диапазонов количества — минимум по самой низкой цене
				$id = (int)$r['PRODUCT_ID'];
				if (self::$cache[$id]['t'] === null || (float)$r['PRICE'] < self::$cache[$id]['t'])
				{
					self::$cache[$id]['t'] = (float)$r['PRICE'];
					self::$cache[$id]['tc'] = (string)$r['CURRENCY'];
				}
			}
		}
	}

	private static function convert(float $value, string $from, string $to): float
	{
		if ($from === '' || $to === '' || $from === $to || !Loader::includeModule('currency'))
		{
			return $value;
		}
		return (float)\CCurrencyRates::ConvertCurrency($value, $from, $to);
	}
}
