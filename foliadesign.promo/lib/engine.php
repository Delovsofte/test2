<?php

namespace Foliadesign\Promo;

use Bitrix\Sale\Discount\Actions;

/**
 * Расчёт акции по корзине. Вызывается из скомпилированного правила корзины (см. Action::Generate).
 *
 * Корзина раскладывается на «штуки» — единицы счёта: одна штука товара или одна строка корзины
 * (настройка count). Для каждой штуки известно, в какие группы товаров акции она входит.
 * Вид акции решает, какие штуки получают скидку и какую; скидки складываются по строкам корзины
 * и передаются ядру как скидка в валюте на единицу товара.
 */
class Engine
{
	public const TYPES = ['nm', 'set', 'bxgy', 'tiers', 'fixed'];

	public static function apply(array &$order, array $cfg): void
	{
		if (empty($order['BASKET_ITEMS']) || !is_array($order['BASKET_ITEMS']))
		{
			return;
		}
		$discounts = self::discounts($order['BASKET_ITEMS'], $cfg);
		$floors = $discounts ? Margin::floors(array_intersect_key($order['BASKET_ITEMS'], $discounts)) : [];
		foreach ($discounts as $code => $amount)
		{
			$row = $order['BASKET_ITEMS'][$code];
			$qty = (float)$row['QUANTITY'];
			$price = (float)$row['PRICE'];
			$perUnit = $qty > 0 ? min($amount / $qty, $price) : 0;
			if ($perUnit < 0.005)
			{
				continue;
			}
			// Цена штуки после скидки — в целых копейках: касса требует цену с двумя знаками и сумму, равную
			// цене × количество с точностью до копейки. Доля копейки округляется в пользу покупателя.
			$final = floor(round(($price - $perUnit) * 100, 6)) / 100;
			// Защита маржи: округление в пользу покупателя не опускает цену ниже минимальной
			if (isset($floors[$code]) && $final < $floors[$code])
			{
				$final = min($price, $floors[$code]);
			}
			$perUnit = $price - max(0.0, $final);
			if ($perUnit < 0.005)
			{
				continue;
			}
			// Фильтр ядра видит только строку, поэтому нужная строка помечается на время вызова
			$order['BASKET_ITEMS'][$code]['FD_PROMO_ROW'] = (string)$code;
			Actions::applyToBasket($order, ['VALUE' => -$perUnit, 'UNIT' => Actions::VALUE_TYPE_FIX, 'LIMIT_VALUE' => 0],
				static fn($r) => ($r['FD_PROMO_ROW'] ?? null) === (string)$code);
			unset($order['BASKET_ITEMS'][$code]['FD_PROMO_ROW']);
		}
	}

	/**
	 * Сумма скидки по строкам корзины: [код строки => рубли на всю строку].
	 * $margin = false — без защиты маржи (подсказкам нужно сравнить, сколько обещает акция и сколько даст).
	 */
	public static function discounts(array $rows, array $cfg, bool $margin = true): array
	{
		$units = self::units($rows, $cfg);
		$given = self::plan($units, $cfg);
		if (!$given)
		{
			return [];
		}
		$given = self::zeroPolicy($units, $given, (string)($cfg['zero'] ?? 'zero'));
		$out = [];
		foreach ($given as $i => $amount)
		{
			if ($amount > 0)
			{
				$out[$units[$i]['code']] = ($out[$units[$i]['code']] ?? 0) + $amount;
			}
		}
		// Защита маржи (если включена в настройках): скидка не опускает цену ниже минимальной
		return $out && $margin ? Margin::cap($rows, $out) : $out;
	}

	/**
	 * Штуки корзины, которые входят хотя бы в одну группу акции:
	 * [['code' => код строки, 'price' => цена штуки, 'g' => ['a' => bool, 'b' => bool]]].
	 */
	public static function units(array $rows, array $cfg): array
	{
		$byRows = ($cfg['count'] ?? 'units') === 'rows';
		$groups = array_filter((array)($cfg['groups'] ?? []), 'is_array');
		$units = [];
		foreach ($rows as $code => $row)
		{
			$price = (float)($row['PRICE'] ?? 0);
			$qty = (float)($row['QUANTITY'] ?? 0);
			if ($price <= 0 || $qty <= 0 || ($row['CUSTOM_PRICE'] ?? 'N') === 'Y' || ($row['CAN_BUY'] ?? 'Y') === 'N'
				|| !empty($row['SET_PARENT_ID']) || (int)($row['TYPE'] ?? 0) === \CSaleBasket::TYPE_SET)
			{
				continue;
			}
			if (!empty($cfg['skip_discounted']) && (float)($row['DISCOUNT_PRICE'] ?? 0) > 0.005)
			{
				continue;
			}
			$in = [];
			foreach ($groups as $key => $group)
			{
				$in[$key] = Groups::has($row, $group);
			}
			if (!in_array(true, $in, true))
			{
				continue;
			}
			// Дробное количество (вес, метры) на штуки не делится — такая строка считается одной штукой
			$whole = !$byRows && abs($qty - round($qty)) < 1e-6;
			for ($i = 0, $n = $whole ? (int)round($qty) : 1; $i < $n; $i++)
			{
				$units[] = ['code' => $code, 'price' => $whole ? $price : $price * $qty, 'g' => $in];
			}
		}
		return $units;
	}

	/** Скидки по штукам: [номер штуки => рубли]. */
	public static function plan(array $units, array $cfg): array
	{
		$limit = (int)($cfg['max_times'] ?? 0) > 0 ? (int)$cfg['max_times'] : PHP_INT_MAX;
		$cheapFirst = ($cfg['pick'] ?? 'cheap') !== 'expensive';
		// Номера штук группы, отсортированные по цене; $taken — уже занятые другой группой
		$of = static function (string $key, bool $asc, array $taken = []) use ($units): array {
			$ids = [];
			foreach ($units as $i => $u)
			{
				if (!empty($u['g'][$key]) && !isset($taken[$i]))
				{
					$ids[] = $i;
				}
			}
			usort($ids, static fn($x, $y) => ($asc ? 1 : -1) * ($units[$x]['price'] <=> $units[$y]['price']) ?: $x <=> $y);
			return $ids;
		};
		// Скидка на штуку: процент от цены или цена «за столько-то»
		$reward = static function (int $i) use ($units, $cfg): float {
			$price = $units[$i]['price'];
			return isset($cfg['price']) && $cfg['price'] !== '' && $cfg['price'] !== null
				? max(0.0, $price - (float)$cfg['price'])
				: $price * min(100.0, max(0.0, (float)($cfg['percent'] ?? 100))) / 100;
		};
		// Набор штук за общую цену: скидка делится пропорционально ценам
		$forTotal = static function (array $ids, float $total) use ($units): array {
			$sum = 0.0;
			foreach ($ids as $i) { $sum += $units[$i]['price']; }
			$out = [];
			if ($sum > $total && $sum > 0)
			{
				foreach ($ids as $i) { $out[$i] = $units[$i]['price'] * ($sum - $total) / $sum; }
			}
			return $out;
		};
		$out = [];
		switch ($cfg['type'] ?? '')
		{
			case 'nm': // из каждых N+M штук группы M штук — со скидкой
				$n = max(1, (int)($cfg['n'] ?? 0)); $m = max(1, (int)($cfg['m'] ?? 0));
				$ids = $of('a', $cheapFirst);
				$times = min($limit, intdiv(count($ids), $n + $m));
				foreach (array_slice($ids, 0, $times * $m) as $i) { $out[$i] = $reward($i); }
				break;

			case 'set': // набор: по столько-то штук из каждой группы
				$parts = []; $taken = []; $times = $limit;
				foreach ((array)($cfg['parts'] ?? []) as $key => $qty)
				{
					$qty = max(1, (int)$qty);
					$ids = $of((string)$key, false, $taken);
					foreach ($ids as $i) { $taken[$i] = true; }
					$parts[] = [$ids, $qty];
					$times = min($times, intdiv(count($ids), $qty));
				}
				if (count($parts) < 2 || $times < 1)
				{
					break;
				}
				for ($t = 0; $t < $times; $t++)
				{
					$set = [];
					foreach ($parts as [$ids, $qty]) { array_push($set, ...array_slice($ids, $t * $qty, $qty)); }
					if (isset($cfg['price']) && $cfg['price'] !== '' && $cfg['price'] !== null)
					{
						$out += $forTotal($set, (float)$cfg['price']);
					}
					else
					{
						foreach ($set as $i) { $out[$i] = $reward($i); }
					}
				}
				break;

			case 'bxgy': // за каждые N штук из группы B — M штук из группы A со скидкой
				$n = max(1, (int)($cfg['n'] ?? 0)); $m = max(1, (int)($cfg['m'] ?? 0));
				$buy = $of('b', false);
				$get = $of('a', $cheapFirst, array_fill_keys($buy, true));
				$sum = 0.0;
				foreach ($buy as $i) { $sum += $units[$i]['price']; }
				if ($sum + 0.005 < (float)($cfg['min_sum'] ?? 0))
				{
					break;
				}
				$times = min($limit, intdiv(count($buy), $n));
				foreach (array_slice($get, 0, $times * $m) as $i) { $out[$i] = $reward($i); }
				break;

			case 'tiers': // скидка растёт с количеством штук группы
				$ids = $of('a', true);
				$percent = 0.0;
				foreach ((array)($cfg['tiers'] ?? []) as $tier)
				{
					if (count($ids) >= (int)($tier['qty'] ?? 0) && (int)($tier['qty'] ?? 0) > 0)
					{
						$percent = max($percent, min(100.0, (float)($tier['percent'] ?? 0)));
					}
				}
				foreach ($ids as $i) { $out[$i] = $units[$i]['price'] * $percent / 100; }
				break;

			case 'fixed': // каждые N штук группы — за общую цену
				$n = max(1, (int)($cfg['n'] ?? 0));
				$ids = $of('a', false);
				$times = min($limit, intdiv(count($ids), $n));
				for ($t = 0; $t < $times; $t++) { $out += $forTotal(array_slice($ids, $t * $n, $n), (float)($cfg['price'] ?? 0)); }
				break;
		}
		return array_filter($out, static fn($v) => $v > 0.005);
	}

	/**
	 * Строка с нулевой ценой неудобна для кассы и обмена: 'one' оставляет штуке 1 ₽,
	 * 'spread' делит всю скидку акции по всем её штукам пропорционально цене.
	 */
	private static function zeroPolicy(array $units, array $given, string $policy): array
	{
		if ($policy === 'one')
		{
			foreach ($given as $i => $amount)
			{
				if ($units[$i]['price'] > 1 && $amount > $units[$i]['price'] - 1) { $given[$i] = $units[$i]['price'] - 1; }
			}
		}
		elseif ($policy === 'spread')
		{
			$total = array_sum($given);
			$sum = array_sum(array_column($units, 'price'));
			if ($sum > 0)
			{
				$given = [];
				foreach ($units as $i => $u) { $given[$i] = $u['price'] * min(1.0, $total / $sum); }
			}
		}
		return $given;
	}
}
