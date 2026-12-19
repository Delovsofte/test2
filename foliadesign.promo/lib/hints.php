<?php

namespace Foliadesign\Promo;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Bitrix\Sale;

/**
 * Что показать покупателю: подсказки в корзине («добавьте ещё одну штуку — получите…»)
 * и акции, в которых участвует товар.
 */
class Hints
{
	private static array $labels = [];

	/** Акции сайта, которые сейчас действуют для текущего покупателя. */
	public static function active(string $siteId): array
	{
		global $USER;
		$groups = is_object($USER) ? array_map('intval', $USER->GetUserGroupArray()) : [2];
		$now = time();
		$coupons = null;
		$out = [];
		foreach (Store::all($siteId) as $promo)
		{
			$cfg = $promo['CONFIG'];
			if (!$promo['ACTIVE'] || !array_intersect($cfg['groups_users'], $groups)
				|| ($cfg['date_from'] !== '' && (new DateTime($cfg['date_from']))->getTimestamp() > $now)
				|| ($cfg['date_to'] !== '' && (new DateTime($cfg['date_to']))->getTimestamp() < $now))
			{
				continue;
			}
			if ($cfg['coupon'] !== '')
			{
				$coupons ??= self::enteredCoupons();
				if (!in_array(mb_strtolower($cfg['coupon']), $coupons, true)) { continue; }
			}
			$out[] = $promo;
		}
		usort($out, static fn($x, $y) => $y['CONFIG']['priority'] <=> $x['CONFIG']['priority'] ?: $x['ID'] <=> $y['ID']);
		return $out;
	}

	private static function enteredCoupons(): array
	{
		try
		{
			$list = Loader::includeModule('sale') ? Sale\DiscountCouponsManager::get(true, [], true, true) : [];
			return is_array($list) ? array_map('mb_strtolower', array_column($list, 'COUPON')) : [];
		}
		catch (\Throwable $e) { return []; }
	}

	/** Группа товаров словами и ссылка на раздел, если группа — один раздел: ['text' => 'из раздела «Брюки»', 'url' => '/catalog/pants/']. */
	public static function label(array $g): array
	{
		$key = md5(serialize($g));
		if (isset(self::$labels[$key]))
		{
			return self::$labels[$key];
		}
		$text = 'из товаров акции'; $url = '';
		if (!empty($g['all']))
		{
			$text = 'любых товаров';
		}
		elseif (!empty($g['sections']) && Loader::includeModule('iblock'))
		{
			$names = [];
			$res = \CIBlockSection::GetList(['LEFT_MARGIN' => 'ASC'], ['ID' => $g['sections'], 'CHECK_PERMISSIONS' => 'N'], false, ['ID', 'NAME', 'SECTION_PAGE_URL']);
			while ($s = $res->GetNext())
			{
				$names[] = '«' . $s['~NAME'] . '»';
				$url = count($g['sections']) === 1 && empty($g['products']) && ($g['prop'] ?? '') === '' ? (string)$s['SECTION_PAGE_URL'] : '';
			}
			if ($names)
			{
				$text = (count($names) === 1 ? 'из раздела ' : 'из разделов ') . implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? ' и других' : '');
			}
		}
		elseif (($g['prop'] ?? '') !== '')
		{
			$text = 'из товаров «' . implode('», «', array_slice($g['prop_values'], 0, 3)) . '»';
		}
		return self::$labels[$key] = ['text' => $text, 'url' => $url];
	}

	public static function describe(array $cfg): string
	{
		// покупателю не важно, какие именно штуки получают скидку — это видно в корзине
		return preg_replace('~ \(самые (дешёвые|дорогие)\)$~u', '', Store::describe($cfg, ['a' => self::label($cfg['groups']['a'])['text'], 'b' => self::label($cfg['groups']['b'])['text']]));
	}

	/** Строки текущей корзины покупателя в виде, понятном расчёту. */
	public static function basketRows(string $siteId): array
	{
		if (!Loader::includeModule('sale'))
		{
			return [];
		}
		$rows = [];
		foreach (Sale\Basket::loadItemsForFUser(Sale\Fuser::getId(true), $siteId) as $item)
		{
			if ($item->isDelay() || !$item->canBuy()) { continue; }
			$rows[$item->getBasketCode()] = ['MODULE' => $item->getField('MODULE'), 'PRODUCT_ID' => (int)$item->getProductId(), 'QUANTITY' => (float)$item->getQuantity(),
				'PRICE' => (float)$item->getBasePrice(), 'CURRENCY' => (string)$item->getCurrency(), 'CUSTOM_PRICE' => $item->isCustomPrice() ? 'Y' : 'N', 'CAN_BUY' => 'Y', 'DISCOUNT_PRICE' => 0];
		}
		return $rows;
	}

	/** Подсказки для корзины: [['title' => название акции, 'text' => что сделать, 'url' => куда пойти за товаром]]. */
	public static function forBasket(string $siteId, ?array $rows = null): array
	{
		$rows ??= self::basketRows($siteId);
		$out = [];
		if (!$rows)
		{
			return $out;
		}
		foreach (self::active($siteId) as $promo)
		{
			$cfg = $promo['CONFIG'];
			$engineCfg = Store::engineConfig(['skip_discounted' => false] + $cfg);
			$units = Engine::units($rows, $engineCfg);
			$hint = self::hint($units, $cfg);
			if ($hint && Margin::enabled())
			{
				$hint = self::checkMargin($rows, $units, $engineCfg, $cfg, $hint);
			}
			if ($hint)
			{
				unset($hint['need']);
				$out[] = ['title' => $promo['NAME']] + $hint;
			}
		}
		return array_slice($out, 0, max(1, (int)Option::get('foliadesign.promo', 'hints_max', '3')));
	}

	/**
	 * Защита маржи: подсказка обещает то, что даст корзина. Недостающие штуки добавляются в расчёт копиями самого
	 * дешёвого подходящего товара из корзины, и скидка считается с защитой и без неё. Защита съела всю прибавку
	 * скидки — подсказки нет; урезала часть — подсказка без «бесплатно» и процентов. Если подходящего товара
	 * в корзине нет (нужен товар другой группы), подсказка остаётся как есть: какой товар добавят, неизвестно.
	 */
	private static function checkMargin(array $rows, array $units, array $engineCfg, array $cfg, array $hint): ?array
	{
		if (empty($hint['need']))
		{
			return $hint;
		}
		$sim = $rows;
		$n = 0;
		foreach ($hint['need'] as $key => $qty)
		{
			$best = null;
			foreach ($units as $u)
			{
				if (!empty($u['g'][$key]) && ($best === null || $u['price'] < $best['price'])) { $best = $u; }
			}
			if ($best === null)
			{
				return $hint;
			}
			$row = $rows[$best['code']];
			$qtyRow = (float)$row['QUANTITY'];
			// Штука дробной строки (вес, метры) — вся строка; иначе — одна штука товара
			$row['QUANTITY'] = abs($qtyRow - round($qtyRow)) < 1e-6 ? 1 : $qtyRow;
			for ($i = 0; $i < $qty; $i++) { $sim['fd_sim_' . $n++] = $row; }
		}
		$sum = static fn(array $r, bool $margin) => array_sum(Engine::discounts($r, $engineCfg, $margin));
		$promised = $sum($sim, false) - $sum($rows, false);
		$real = $sum($sim, true) - $sum($rows, true);
		if ($real < 0.01)
		{
			return null;
		}
		return $real + 0.01 < $promised ? self::hint($units, $cfg, true) : $hint;
	}

	/**
	 * Чего не хватает до следующего срабатывания акции; null — подсказывать нечего.
	 * 'need' — сколько штук какой группы добавить (для проверки защиты маржи, покупателю не показывается).
	 * $soft — скидку урежет защита маржи: без «бесплатно» и процентов.
	 */
	public static function hint(array $units, array $cfg, bool $soft = false): ?array
	{
		$a = self::label($cfg['groups']['a']); $b = self::label($cfg['groups']['b']);
		$money = static fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ' '), '0'), ',') . ' ₽';
		$pct = static fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ',') . '%';
		$gift = $soft ? 'со скидкой' : ($cfg['price'] !== null ? 'за ' . $money($cfg['price']) : ($cfg['percent'] >= 100 ? 'бесплатно' : 'со скидкой ' . $pct($cfg['percent'])));
		$limit = $cfg['max_times'] > 0 ? $cfg['max_times'] : PHP_INT_MAX;
		$ca = 0; $cb = 0; $sumB = 0.0;
		switch ($cfg['type'])
		{
			case 'nm':
			case 'tiers':
			case 'fixed':
				foreach ($units as $u) { if (!empty($u['g']['a'])) { $ca++; } }
				break;
			case 'set': // штука, подходящая обеим группам, идёт в первую
				foreach ($units as $u) { if (!empty($u['g']['a'])) { $ca++; } elseif (!empty($u['g']['b'])) { $cb++; } }
				break;
			case 'bxgy': // штука, подходящая обеим группам, считается купленной
				foreach ($units as $u) { if (!empty($u['g']['b'])) { $cb++; $sumB += $u['price']; } elseif (!empty($u['g']['a'])) { $ca++; } }
				break;
		}
		switch ($cfg['type'])
		{
			case 'nm':
				$k = $cfg['n'] + $cfg['m'];
				if ($ca === 0 || $ca % $k === 0 || intdiv($ca, $k) >= $limit) { return null; }
				return ['text' => 'Добавьте ещё ' . ($k - $ca % $k) . ' шт. ' . $a['text'] . ' — ' . $cfg['m'] . ' шт. ' . $gift, 'url' => $a['url'], 'need' => ['a' => $k - $ca % $k]];

			case 'set':
				$pa = $cfg['parts']['a']; $pb = $cfg['parts']['b'];
				$times = min(intdiv($ca, $pa), intdiv($cb, $pb));
				$ra = $ca - $times * $pa; $rb = $cb - $times * $pb;
				if (($ra === 0 && $rb === 0) || $times >= $limit) { return null; }
				$reward = $soft ? 'скидка на комплект' : ($cfg['price'] !== null ? 'комплект за ' . $money($cfg['price']) : 'скидка ' . $pct($cfg['percent']) . ' на комплект');
				$needA = max(0, $pa - $ra); $needB = max(0, $pb - $rb);
				$parts = [];
				if ($needA > 0) { $parts[] = $needA . ' шт. ' . $a['text']; }
				if ($needB > 0) { $parts[] = $needB . ' шт. ' . $b['text']; }
				return ['text' => 'Добавьте ' . implode(' и ', $parts) . ' — ' . $reward, 'url' => $needB > 0 ? $b['url'] : $a['url'], 'need' => array_filter(['a' => $needA, 'b' => $needB])];

			case 'bxgy':
				if ($ca === 0 && $cb === 0) { return null; }
				$n = $cfg['n']; $m = $cfg['m'];
				$sets = min($limit, intdiv($cb, $n));
				if ($sets >= 1 && $sumB + 0.005 < $cfg['min_sum'])
				{
					return ['text' => 'Добавьте товаров ' . $b['text'] . ' ещё на ' . $money($cfg['min_sum'] - $sumB) . ' — ' . $m . ' шт. ' . $a['text'] . ' ' . $gift, 'url' => $b['url']];
				}
				if ($sets * $m > $ca)
				{
					return ['text' => 'Вам положено ' . ($sets * $m - $ca) . ' шт. ' . $a['text'] . ' ' . $gift . ' — добавьте в корзину', 'url' => $a['url'], 'need' => ['a' => $sets * $m - $ca]];
				}
				if ($sets >= $limit || ($cb > 0 && $cb % $n === 0)) { return null; }
				return ['text' => 'Добавьте ещё ' . ($n - $cb % $n) . ' шт. ' . $b['text'] . ' — ' . $m . ' шт. ' . $a['text'] . ' ' . $gift, 'url' => $b['url'], 'need' => ['b' => $n - $cb % $n]];

			case 'tiers':
				if ($ca === 0) { return null; }
				foreach ($cfg['tiers'] as $tier)
				{
					if ($tier['qty'] > $ca)
					{
						return ['text' => 'Добавьте ещё ' . ($tier['qty'] - $ca) . ' шт. ' . $a['text'] . ' — скидка ' . ($soft ? 'на все' : $pct($tier['percent']) . ' на все'), 'url' => $a['url'], 'need' => ['a' => $tier['qty'] - $ca]];
					}
				}
				return null;

			case 'fixed':
				$n = $cfg['n'];
				if ($ca === 0 || $ca % $n === 0 || intdiv($ca, $n) >= $limit) { return null; }
				return ['text' => 'Добавьте ещё ' . ($n - $ca % $n) . ' шт. ' . $a['text'] . ' — ' . $n . ' шт. ' . ($soft ? 'со скидкой' : 'за ' . $money($cfg['price'])), 'url' => $a['url'], 'need' => ['a' => $n - $ca % $n]];
		}
		return null;
	}

	/** Короткая метка акции для списка товаров: «2+1», «Комплект −45%», «Подарок», «От 2 шт. −5%», «3 за 3 000 ₽». */
	public static function shortLabel(array $cfg): string
	{
		$money = static fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ' '), '0'), ',') . ' ₽';
		$pct = static fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ',') . '%';
		switch ($cfg['type'])
		{
			case 'nm':
				return $cfg['price'] === null && $cfg['percent'] >= 100 ? $cfg['n'] . '+' . $cfg['m']
					: ($cfg['n'] + $cfg['m']) . '-я ' . ($cfg['price'] !== null ? 'за ' . $money($cfg['price']) : '−' . $pct($cfg['percent']));
			case 'set':
				return 'Комплект ' . ($cfg['price'] !== null ? 'за ' . $money($cfg['price']) : '−' . $pct($cfg['percent']));
			case 'bxgy':
				return $cfg['price'] === null && $cfg['percent'] >= 100 ? 'Подарок' : 'Скидка за покупку';
			case 'tiers':
				$t = $cfg['tiers'][0] ?? null;
				return $t ? 'От ' . $t['qty'] . ' шт. −' . $pct($t['percent']) : 'Скидка';
			case 'fixed':
				return $cfg['n'] . ' за ' . $money($cfg['price']);
		}
		return 'Акция';
	}

	/** Метки для товаров списка: [ID => ['label' => «2+1», 'title' => условия]]; одна метка на товар — по приоритету акций. */
	public static function forList(string $siteId, array $ids): array
	{
		$out = [];
		$active = self::active($siteId);
		if (!$active)
		{
			return $out;
		}
		foreach (array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 100) as $id)
		{
			$row = ['MODULE' => 'catalog', 'PRODUCT_ID' => $id, 'CATALOG' => []];
			foreach ($active as $promo)
			{
				$cfg = $promo['CONFIG'];
				if (Groups::has($row, $cfg['groups']['a']) || (in_array($cfg['type'], ['set', 'bxgy'], true) && Groups::has($row, $cfg['groups']['b'])))
				{
					$out[$id] = ['label' => self::shortLabel($cfg), 'title' => $promo['NAME'] . ': ' . self::describe($cfg)];
					break;
				}
			}
		}
		return $out;
	}

	/** Акции, в которых участвует товар: [['title' => название, 'text' => условия, 'until' => 'до 31.12.2026']]. */
	public static function forProduct(string $siteId, int $productId): array
	{
		$out = [];
		$row = ['MODULE' => 'catalog', 'PRODUCT_ID' => $productId, 'CATALOG' => []];
		foreach (self::active($siteId) as $promo)
		{
			$cfg = $promo['CONFIG'];
			$twoGroups = in_array($cfg['type'], ['set', 'bxgy'], true);
			if (Groups::has($row, $cfg['groups']['a']) || ($twoGroups && Groups::has($row, $cfg['groups']['b'])))
			{
				$out[] = ['title' => $promo['NAME'], 'text' => self::describe($cfg),
					'until' => $cfg['date_to'] !== '' ? 'до ' . (new DateTime($cfg['date_to']))->format('d.m.Y') : ''];
			}
		}
		return $out;
	}
}
