<?php

namespace Foliadesign\Promo;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;

/**
 * Отчёт по акциям: в скольких заказах сработала, сколько скидки дала, средний чек с акцией и без неё.
 * Данные — из записей ядра о применённых правилах корзины; отменённые заказы не считаются.
 */
class Report
{
	/**
	 * @return array{period: array, all: array{orders:int, sum:float, avg:float}, promos: array<int, array{orders:int, discount:float, sum:float, avg:float}>}
	 */
	public static function build(string $siteId, int $days = 30): array
	{
		$days = max(1, min(366, $days));
		$out = ['period' => ['days' => $days], 'all' => ['orders' => 0, 'sum' => 0.0, 'avg' => 0.0], 'promos' => []];
		if (!Loader::includeModule('sale'))
		{
			return $out;
		}
		$c = Application::getConnection();
		$h = $c->getSqlHelper();
		$from = $h->convertToDbDateTime(DateTime::createFromTimestamp(time() - $days * 86400));
		$site = $h->forSql($siteId);
		$all = $c->query("SELECT COUNT(*) N, COALESCE(SUM(PRICE - PRICE_DELIVERY), 0) S FROM b_sale_order WHERE LID = '$site' AND CANCELED = 'N' AND DATE_INSERT >= $from")->fetch();
		$out['all'] = ['orders' => (int)$all['N'], 'sum' => (float)$all['S'], 'avg' => $all['N'] > 0 ? round($all['S'] / $all['N'], 2) : 0.0];

		$byDiscount = [];
		foreach (Store::all($siteId) as $promo)
		{
			if ($promo['DISCOUNT_ID'] > 0) { $byDiscount[$promo['DISCOUNT_ID']] = $promo['ID']; }
			$out['promos'][$promo['ID']] = ['orders' => 0, 'discount' => 0.0, 'sum' => 0.0, 'avg' => 0.0];
		}
		if (!$byDiscount)
		{
			return $out;
		}
		// Строка правила — одна позиция заказа; скидка на единицу лежит в описании правила
		$res = $c->query('SELECT od.DISCOUNT_ID, r.ORDER_ID, o.PRICE - o.PRICE_DELIVERY ORDER_SUM, b.QUANTITY, d.DESCR
			FROM b_sale_order_rules r
			INNER JOIN b_sale_order_discount od ON od.ID = r.ORDER_DISCOUNT_ID
			INNER JOIN b_sale_order o ON o.ID = r.ORDER_ID
			LEFT JOIN b_sale_basket b ON b.ID = r.ENTITY_ID AND r.ENTITY_TYPE = 1
			LEFT JOIN b_sale_order_rules_descr d ON d.RULE_ID = r.ID
			WHERE r.APPLY = \'Y\' AND od.DISCOUNT_ID IN (' . implode(',', array_map('intval', array_keys($byDiscount))) . ")
				AND o.LID = '$site' AND o.CANCELED = 'N' AND o.DATE_INSERT >= $from");
		$orders = [];
		while ($row = $res->fetch())
		{
			$id = $byDiscount[(int)$row['DISCOUNT_ID']];
			$descr = is_string($row['DESCR']) ? @unserialize($row['DESCR'], ['allowed_classes' => false]) : $row['DESCR'];
			foreach (is_array($descr) ? $descr : [] as $d)
			{
				$out['promos'][$id]['discount'] += (float)($d['RESULT_VALUE'] ?? 0) * (float)($row['QUANTITY'] ?? 1);
			}
			$orders[$id][(int)$row['ORDER_ID']] = (float)$row['ORDER_SUM'];
		}
		foreach ($orders as $id => $list)
		{
			$out['promos'][$id]['orders'] = count($list);
			$out['promos'][$id]['sum'] = round(array_sum($list), 2);
			$out['promos'][$id]['avg'] = round(array_sum($list) / count($list), 2);
			$out['promos'][$id]['discount'] = round($out['promos'][$id]['discount'], 2);
		}
		return $out;
	}

	/**
	 * Статистика за период [$from; $to] (даты Y-m-d): заказы с акциями и без, скидки, средний чек и число штук,
	 * разбивка по акциям, по дням (неделям, месяцам) и по товарам.
	 */
	public static function stats(string $siteId, string $from, string $to): array
	{
		$out = ['orders' => ['all' => 0, 'promo' => 0], 'sum' => ['all' => 0.0, 'promo' => 0.0, 'other' => 0.0], 'units' => ['promo' => 0.0, 'other' => 0.0],
			'discount' => 0.0, 'promos' => [], 'buckets' => [], 'step' => 'day', 'products' => [], 'customers' => ['promo' => 0, 'repeat' => 0]];
		if (!Loader::includeModule('sale'))
		{
			return $out;
		}
		$c = Application::getConnection();
		$h = $c->getSqlHelper();
		$site = $h->forSql($siteId);
		$range = "o.DATE_INSERT >= '" . $h->forSql($from) . " 00:00:00' AND o.DATE_INSERT <= '" . $h->forSql($to) . " 23:59:59'";
		$days = max(1, (int)round((strtotime($to) - strtotime($from)) / 86400) + 1);
		$out['step'] = $days <= 62 ? 'day' : ($days <= 400 ? 'week' : 'month');
		$bucket = ['day' => "DATE(o.DATE_INSERT)", 'week' => "DATE(DATE_SUB(o.DATE_INSERT, INTERVAL WEEKDAY(o.DATE_INSERT) DAY))", 'month' => "DATE_FORMAT(o.DATE_INSERT, '%Y-%m-01')"][$out['step']];

		$promos = Store::all($siteId);
		$byDiscount = [];
		foreach ($promos as $promo)
		{
			if ($promo['DISCOUNT_ID'] > 0) { $byDiscount[$promo['DISCOUNT_ID']] = $promo['ID']; }
			$out['promos'][$promo['ID']] = ['name' => $promo['NAME'], 'active' => $promo['ACTIVE'], 'type' => $promo['CONFIG']['type'],
				'orders' => 0, 'discount' => 0.0, 'sum' => 0.0, 'units' => 0.0, 'avg' => 0.0, 'avg_units' => 0.0, 'share' => 0.0];
		}
		$ids = implode(',', array_map('intval', array_keys($byDiscount))) ?: '0';
		$hasPromo = "EXISTS (SELECT 1 FROM b_sale_order_rules r INNER JOIN b_sale_order_discount od ON od.ID = r.ORDER_DISCOUNT_ID
			WHERE r.ORDER_ID = o.ID AND r.APPLY = 'Y' AND od.DISCOUNT_ID IN ($ids))";
		$units = "(SELECT COALESCE(SUM(b.QUANTITY), 0) FROM b_sale_basket b WHERE b.ORDER_ID = o.ID AND b.SET_PARENT_ID IS NULL)";

		// Заказы периода: с акцией и без, по корзинам дня (недели, месяца)
		$res = $c->query("SELECT $bucket B, $hasPromo P, COUNT(*) N, SUM(o.PRICE - o.PRICE_DELIVERY) S, SUM($units) U
			FROM b_sale_order o WHERE o.LID = '$site' AND o.CANCELED = 'N' AND $range GROUP BY B, P");
		while ($r = $res->fetch())
		{
			$key = $r['B'] instanceof \Bitrix\Main\Type\Date ? $r['B']->format('Y-m-d') : substr((string)$r['B'], 0, 10);
			$p = (int)$r['P'] === 1;
			$out['buckets'][$key] ??= ['promo' => 0, 'other' => 0, 'discount' => 0.0];
			$out['buckets'][$key][$p ? 'promo' : 'other'] += (int)$r['N'];
			$out['orders']['all'] += (int)$r['N'];
			$out['sum']['all'] += (float)$r['S'];
			$out['sum'][$p ? 'promo' : 'other'] += (float)$r['S'];
			$out['units'][$p ? 'promo' : 'other'] += (float)$r['U'];
			if ($p) { $out['orders']['promo'] += (int)$r['N']; }
		}
		// Пустые дни тоже показываются — иначе на графике не видно провалов
		$step = ['day' => '+1 day', 'week' => '+1 week', 'month' => '+1 month'][$out['step']];
		$t = strtotime($from);
		if ($out['step'] === 'week') { $t = strtotime('monday this week', $t); }
		if ($out['step'] === 'month') { $t = strtotime(date('Y-m-01', $t)); }
		for ($n = 0; $t <= strtotime($to) && $n < 500; $t = strtotime($step, $t), $n++)
		{
			$out['buckets'][date('Y-m-d', $t)] ??= ['promo' => 0, 'other' => 0, 'discount' => 0.0];
		}
		ksort($out['buckets']);

		if (!$byDiscount)
		{
			return $out;
		}
		// Строки заказов, получившие скидку акции; скидка на единицу лежит в описании правила
		$res = $c->query("SELECT od.DISCOUNT_ID, r.ORDER_ID, $bucket B, b.ID BASKET_ID, b.PRODUCT_ID, b.NAME, b.QUANTITY, d.DESCR, o.PRICE - o.PRICE_DELIVERY ORDER_SUM, $units ORDER_UNITS, o.USER_ID
			FROM b_sale_order_rules r
			INNER JOIN b_sale_order_discount od ON od.ID = r.ORDER_DISCOUNT_ID
			INNER JOIN b_sale_order o ON o.ID = r.ORDER_ID
			LEFT JOIN b_sale_basket b ON b.ID = r.ENTITY_ID AND r.ENTITY_TYPE = 1
			LEFT JOIN b_sale_order_rules_descr d ON d.RULE_ID = r.ID
			WHERE r.APPLY = 'Y' AND od.DISCOUNT_ID IN ($ids) AND o.LID = '$site' AND o.CANCELED = 'N' AND $range");
		$orders = []; $users = [];
		while ($r = $res->fetch())
		{
			$id = $byDiscount[(int)$r['DISCOUNT_ID']];
			$descr = is_string($r['DESCR']) ? @unserialize($r['DESCR'], ['allowed_classes' => false]) : $r['DESCR'];
			$amount = 0.0;
			foreach (is_array($descr) ? $descr : [] as $d) { $amount += (float)($d['RESULT_VALUE'] ?? 0) * (float)($r['QUANTITY'] ?? 1); }
			$key = $r['B'] instanceof \Bitrix\Main\Type\Date ? $r['B']->format('Y-m-d') : substr((string)$r['B'], 0, 10);
			$out['promos'][$id]['discount'] += $amount;
			$out['discount'] += $amount;
			if (isset($out['buckets'][$key])) { $out['buckets'][$key]['discount'] += $amount; }
			$orders[$id][(int)$r['ORDER_ID']] = [(float)$r['ORDER_SUM'], (float)$r['ORDER_UNITS']];
			$users[(int)$r['USER_ID']] = true;
			if ((int)$r['PRODUCT_ID'] > 0 && $amount > 0)
			{
				$pid = (int)$r['PRODUCT_ID'];
				$out['products'][$pid] ??= ['name' => (string)$r['NAME'], 'rows' => [], 'discount' => 0.0, 'orders' => []];
				// строка корзины считается один раз, даже если на неё сработали две акции
				$out['products'][$pid]['rows'][(int)$r['BASKET_ID']] = (float)$r['QUANTITY'];
				$out['products'][$pid]['discount'] += $amount;
				$out['products'][$pid]['orders'][(int)$r['ORDER_ID']] = true;
			}
		}
		foreach ($orders as $id => $list)
		{
			$sum = array_sum(array_column($list, 0));
			$out['promos'][$id]['orders'] = count($list);
			$out['promos'][$id]['sum'] = round($sum, 2);
			$out['promos'][$id]['avg'] = round($sum / count($list), 2);
			$out['promos'][$id]['avg_units'] = round(array_sum(array_column($list, 1)) / count($list), 1);
			$out['promos'][$id]['discount'] = round($out['promos'][$id]['discount'], 2);
			// какую часть выручки с этих заказов магазин отдал скидкой
			$out['promos'][$id]['share'] = $sum + $out['promos'][$id]['discount'] > 0 ? round($out['promos'][$id]['discount'] * 100 / ($sum + $out['promos'][$id]['discount']), 1) : 0.0;
		}
		uasort($out['products'], static fn($x, $y) => $y['discount'] <=> $x['discount']);
		$out['products'] = array_slice(array_map(static fn($p) => ['name' => $p['name'], 'units' => array_sum($p['rows']), 'discount' => round($p['discount'], 2), 'orders' => count($p['orders'])], $out['products'], ), 0, 10, true);
		uasort($out['promos'], static fn($x, $y) => $y['orders'] <=> $x['orders'] ?: $y['discount'] <=> $x['discount']);
		$out['discount'] = round($out['discount'], 2);

		// Покупатели акций: сколько из них уже покупали в магазине до периода
		unset($users[0]);
		$out['customers']['promo'] = count($users);
		if ($users)
		{
			$before = $c->query("SELECT COUNT(DISTINCT USER_ID) N FROM b_sale_order WHERE LID = '$site' AND CANCELED = 'N' AND DATE_INSERT < '" . $h->forSql($from) . " 00:00:00'
				AND USER_ID IN (" . implode(',', array_keys($users)) . ')')->fetch();
			$out['customers']['repeat'] = (int)$before['N'];
		}
		return $out;
	}

	/** Отчёт в CSV для Excel (точка с запятой, UTF-8 с меткой). */
	public static function csv(string $siteId, int $days): string
	{
		$report = self::build($siteId, $days);
		$f = fopen('php://temp', 'w+');
		fwrite($f, "\xEF\xBB\xBF");
		fputcsv($f, ['Акция', 'Состояние', 'Заказов', 'Сумма скидок', 'Сумма заказов', 'Средний чек с акцией', 'Средний чек по магазину'], ';');
		// значение, начинающееся с = + - @, Excel принял бы за формулу
		$cell = static fn(string $v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
		foreach (Store::all($siteId) as $promo)
		{
			$r = $report['promos'][$promo['ID']];
			fputcsv($f, [$cell($promo['NAME']), $promo['ACTIVE'] ? 'включена' : 'выключена', $r['orders'], number_format($r['discount'], 2, ',', ''),
				number_format($r['sum'], 2, ',', ''), number_format($r['avg'], 2, ',', ''), number_format($report['all']['avg'], 2, ',', '')], ';');
		}
		rewind($f);
		return (string)stream_get_contents($f);
	}

	/** Другие включённые акции сайта, которые могут претендовать на те же товары, что и акция $id. */
	public static function overlaps(int $id): array
	{
		$promo = Store::get($id);
		if (!$promo)
		{
			return [];
		}
		$sets = static function (array $cfg): array {
			$groups = [$cfg['groups']['a']];
			if (in_array($cfg['type'], ['set', 'bxgy'], true)) { $groups[] = $cfg['groups']['b']; }
			return $groups;
		};
		$cross = static function (array $x, array $y): bool {
			if (Groups::isEmpty($x) || Groups::isEmpty($y)) { return false; }
			// «Все товары» пересекается с любой группой; значения свойства сравнить с разделами нельзя — считаем возможным пересечением
			return !empty($x['all']) || !empty($y['all']) || array_intersect($x['sections'], $y['sections']) || array_intersect($x['products'], $y['products'])
				|| ($x['prop'] !== '' && $y['prop'] !== '' && $x['prop'] === $y['prop'] && array_intersect($x['prop_values'], $y['prop_values']))
				|| ($x['prop'] !== '' && $y['prop'] === '') || ($y['prop'] !== '' && $x['prop'] === '');
		};
		$out = [];
		foreach (Store::all($promo['SITE_ID']) as $other)
		{
			if ($other['ID'] === $id || !$other['ACTIVE']) { continue; }
			foreach ($sets($promo['CONFIG']) as $x)
			{
				foreach ($sets($other['CONFIG']) as $y)
				{
					if ($cross($x, $y)) { $out[$other['ID']] = $other; continue 3; }
				}
			}
		}
		return array_values($out);
	}
}
