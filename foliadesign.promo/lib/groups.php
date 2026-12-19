<?php

namespace Foliadesign\Promo;

/**
 * Группа товаров акции: разделы (с подразделами), отдельные товары, значения свойства.
 * Условия складываются по «или»; пустая группа — никакие товары. Торговое предложение проверяется
 * и само, и по своему товару.
 */
class Groups
{
	private static array $sections = [];
	private static array $props = [];

	public static function normalize(array $g): array
	{
		$ints = static fn($v) => array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : preg_split('/[^0-9]+/', (string)$v)))));
		$values = $g['prop_values'] ?? [];
		$values = array_values(array_unique(array_filter(array_map('trim', is_array($values) ? $values : explode(',', (string)$values)), 'strlen')));
		return [
			'all' => !empty($g['all']),
			'sections' => $ints($g['sections'] ?? []),
			'products' => $ints($g['products'] ?? []),
			'prop' => preg_match('/^[A-Za-z0-9_]{1,50}$/', (string)($g['prop'] ?? '')) && $values ? (string)$g['prop'] : '',
			'prop_values' => $values,
		];
	}

	public static function isEmpty(array $g): bool
	{
		return empty($g['all']) && empty($g['sections']) && empty($g['products']) && ($g['prop'] ?? '') === '';
	}

	public static function has(array $row, array $g): bool
	{
		if (($row['MODULE'] ?? 'catalog') !== 'catalog')
		{
			return false;
		}
		$id = (int)($row['PRODUCT_ID'] ?? 0);
		$parent = (int)($row['CATALOG']['PARENT_ID'] ?? 0);
		if ($id <= 0)
		{
			return false;
		}
		if (!empty($g['all']))
		{
			return true;
		}
		$main = $parent ?: self::parent($id) ?: $id;
		if (!empty($g['products']) && (in_array($id, $g['products'], true) || in_array($main, $g['products'], true)))
		{
			return true;
		}
		if (!empty($g['sections']) && array_intersect($g['sections'], self::sections($main)))
		{
			return true;
		}
		if (($g['prop'] ?? '') !== '')
		{
			$want = array_map('mb_strtolower', $g['prop_values']);
			foreach (array_unique([$main, $id]) as $el)
			{
				if (array_intersect($want, self::prop($el, $g['prop'])))
				{
					return true;
				}
			}
		}
		return false;
	}

	private static array $parents = [];

	private static function parent(int $id): int
	{
		if (!isset(self::$parents[$id]))
		{
			$info = \Bitrix\Main\Loader::includeModule('catalog') ? \CCatalogSku::GetProductInfo($id) : false;
			self::$parents[$id] = is_array($info) ? (int)$info['ID'] : 0;
		}
		return self::$parents[$id];
	}

	/** Разделы товара вместе с родительскими. */
	private static function sections(int $elementId): array
	{
		if (!isset(self::$sections[$elementId]))
		{
			$ids = [];
			if (\Bitrix\Main\Loader::includeModule('iblock'))
			{
				$res = \CIBlockElement::GetElementGroups($elementId, true, ['ID', 'IBLOCK_ID']);
				while ($s = $res->Fetch())
				{
					$chain = \CIBlockSection::GetNavChain((int)$s['IBLOCK_ID'], (int)$s['ID'], ['ID']);
					while ($c = $chain->Fetch()) { $ids[(int)$c['ID']] = true; }
				}
			}
			self::$sections[$elementId] = array_keys($ids);
		}
		return self::$sections[$elementId];
	}

	/** Значения свойства в нижнем регистре: значение, название варианта списка, XML_ID, название привязанного элемента. */
	private static function prop(int $elementId, string $code): array
	{
		$key = $elementId . ':' . $code;
		if (!isset(self::$props[$key]))
		{
			$out = [];
			if (\Bitrix\Main\Loader::includeModule('iblock') && ($el = \CIBlockElement::GetList([], ['ID' => $elementId], false, false, ['ID', 'IBLOCK_ID'])->Fetch()))
			{
				$res = \CIBlockElement::GetProperty((int)$el['IBLOCK_ID'], $elementId, [], ['CODE' => $code]);
				while ($p = $res->Fetch())
				{
					foreach ([$p['VALUE'] ?? null, $p['VALUE_ENUM'] ?? null, $p['VALUE_XML_ID'] ?? null] as $v)
					{
						if (is_scalar($v) && (string)$v !== '') { $out[] = mb_strtolower((string)$v); }
					}
					if (($p['PROPERTY_TYPE'] ?? '') === 'E' && (int)$p['VALUE'] > 0
						&& ($linked = \CIBlockElement::GetList([], ['ID' => (int)$p['VALUE']], false, false, ['ID', 'NAME'])->Fetch()))
					{
						$out[] = mb_strtolower((string)$linked['NAME']);
					}
				}
			}
			self::$props[$key] = array_values(array_unique($out));
		}
		return self::$props[$key];
	}
}
