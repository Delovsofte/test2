<?php

namespace Foliadesign\Promo;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Bitrix\Sale\Internals\DiscountCouponTable;

/**
 * Акции модуля. Источник правды — таблица fd_promo; для каждой акции ведётся правило корзины
 * (b_sale_discount) с действием Action: оно создаётся и обновляется при сохранении акции.
 */
class Store
{
	public const TABLE = 'fd_promo';
	public const XML_PREFIX = 'fd_promo_';

	public const TYPE_NAMES = [
		'nm' => 'N+M: часть товаров в подарок или со скидкой',
		'set' => 'Комплект из разных групп товаров',
		'bxgy' => 'Купи одни товары — получи другие',
		'tiers' => 'Скидка от количества',
		'fixed' => 'Несколько товаров за фиксированную цену',
	];

	public static function all(?string $siteId = null): array
	{
		$c = Application::getConnection();
		$where = $siteId !== null ? " WHERE SITE_ID = '" . $c->getSqlHelper()->forSql($siteId) . "'" : '';
		$res = $c->query('SELECT * FROM ' . self::TABLE . $where . ' ORDER BY ID DESC');
		$out = [];
		while ($r = $res->fetch()) { $out[] = self::unpack($r); }
		return $out;
	}

	public static function get(int $id): ?array
	{
		$r = $id > 0 ? Application::getConnection()->query('SELECT * FROM ' . self::TABLE . ' WHERE ID = ' . $id)->fetch() : null;
		return $r ? self::unpack($r) : null;
	}

	private static function unpack(array $r): array
	{
		$cfg = json_decode((string)$r['CONFIG'], true);
		return [
			'ID' => (int)$r['ID'], 'SITE_ID' => (string)$r['SITE_ID'], 'NAME' => (string)$r['NAME'], 'ACTIVE' => $r['ACTIVE'] === 'Y',
			'DISCOUNT_ID' => (int)$r['DISCOUNT_ID'], 'CONFIG' => self::normalize(is_array($cfg) ? $cfg : []),
			'DATE_UPDATE' => $r['DATE_UPDATE'] instanceof DateTime ? $r['DATE_UPDATE']->format('d.m.Y H:i') : '',
		];
	}

	/** Пустая акция выбранного вида — значения по умолчанию для формы. */
	public static function blank(string $type): array
	{
		return self::normalize(['type' => $type, 'n' => $type === 'fixed' ? 3 : 2, 'm' => 1, 'percent' => $type === 'set' ? 20 : 100,
			'parts' => ['a' => 1, 'b' => 1], 'tiers' => [['qty' => 2, 'percent' => 5], ['qty' => 5, 'percent' => 10]], 'groups_users' => [2]]);
	}

	/** Приводит настройки к виду, который хранится и компилируется в правило. */
	public static function normalize(array $in): array
	{
		$type = in_array($in['type'] ?? '', Engine::TYPES, true) ? $in['type'] : 'nm';
		$num = static fn($v) => $v === '' || $v === null ? null : max(0.0, round((float)str_replace([' ', ','], ['', '.'], (string)$v), 2));
		$groups = [];
		foreach (['a', 'b'] as $key)
		{
			$groups[$key] = Groups::normalize((array)($in['groups'][$key] ?? []));
		}
		$tiers = [];
		foreach ((array)($in['tiers'] ?? []) as $t)
		{
			$qty = (int)($t['qty'] ?? 0); $percent = (float)str_replace(',', '.', (string)($t['percent'] ?? 0));
			if ($qty > 0 && $percent > 0) { $tiers[$qty] = ['qty' => $qty, 'percent' => min(100.0, round($percent, 2))]; }
		}
		ksort($tiers);
		$date = static function ($v): string {
			$v = trim((string)$v);
			return $v !== '' && DateTime::isCorrect($v) ? (new DateTime($v))->toString() : '';
		};
		$price = $num($in['price'] ?? null);
		// «бесплатно» из формы — это скидка 100%
		if (($in['reward'] ?? '') === 'free') { $in['percent'] = 100; $in['price'] = null; }
		elseif (($in['reward'] ?? '') === 'percent') { $in['price'] = null; }
		return [
			'type' => $type,
			'groups' => $groups,
			'n' => max(1, min(999, (int)($in['n'] ?? 2))),
			'm' => max(1, min(999, (int)($in['m'] ?? 1))),
			'parts' => ['a' => max(1, min(99, (int)($in['parts']['a'] ?? 1))), 'b' => max(1, min(99, (int)($in['parts']['b'] ?? 1)))],
			'percent' => min(100.0, max(0.0, round((float)str_replace(',', '.', (string)($in['percent'] ?? 100)), 2))),
			// цена «за столько-то»: у набора и фиксированной цены — за весь набор, у остальных — за штуку
			'price' => in_array($type, ['fixed'], true) ? ($price ?? 0.0) : (($in['reward'] ?? (isset($in['price']) && $in['price'] !== '' && $in['price'] !== null ? 'price' : 'percent')) === 'price' ? $price : null),
			'tiers' => array_values($tiers),
			'min_sum' => $num($in['min_sum'] ?? 0) ?? 0.0,
			'count' => ($in['count'] ?? 'units') === 'rows' ? 'rows' : 'units',
			'pick' => ($in['pick'] ?? 'cheap') === 'expensive' ? 'expensive' : 'cheap',
			'max_times' => max(0, min(999, (int)($in['max_times'] ?? 0))),
			'skip_discounted' => !empty($in['skip_discounted']),
			'zero' => in_array($in['zero'] ?? '', ['one', 'spread'], true) ? $in['zero'] : 'zero',
			// условия правила корзины
			'date_from' => $date($in['date_from'] ?? ''),
			'date_to' => $date($in['date_to'] ?? ''),
			'groups_users' => array_values(array_unique(array_filter(array_map('intval', (array)($in['groups_users'] ?? [2]))))) ?: [2],
			'priority' => max(0, min(9999, (int)($in['priority'] ?? 100))),
			'last' => !empty($in['last']),
			'coupon' => preg_match('/^[A-Za-z0-9_\-]{3,32}$/', (string)($in['coupon'] ?? '')) ? (string)$in['coupon'] : '',
		];
	}

	/** Ошибки настроек, понятные человеку; пустой список — можно сохранять. */
	public static function validate(string $name, array $cfg): array
	{
		$errors = [];
		if (trim($name) === '') { $errors[] = 'Укажите название акции.'; }
		if (Groups::isEmpty($cfg['groups']['a'])) { $errors[] = 'Выберите товары акции: разделы, отдельные товары или значение свойства.'; }
		if (in_array($cfg['type'], ['set', 'bxgy'], true) && Groups::isEmpty($cfg['groups']['b'])) { $errors[] = 'Выберите товары второй группы.'; }
		if ($cfg['type'] === 'tiers' && !$cfg['tiers']) { $errors[] = 'Добавьте хотя бы одну ступень: количество и процент скидки.'; }
		if ($cfg['type'] === 'fixed' && $cfg['price'] <= 0) { $errors[] = 'Укажите цену за набор.'; }
		if (in_array($cfg['type'], ['nm', 'set', 'bxgy'], true) && $cfg['price'] === null && $cfg['percent'] <= 0) { $errors[] = 'Укажите скидку больше нуля.'; }
		if ($cfg['date_from'] !== '' && $cfg['date_to'] !== '' && (new DateTime($cfg['date_from']))->getTimestamp() >= (new DateTime($cfg['date_to']))->getTimestamp())
		{
			$errors[] = 'Окончание акции должно быть позже начала.';
		}
		return $errors;
	}

	/** Сохраняет акцию и её правило корзины. Возвращает ID акции. */
	public static function save(int $id, string $siteId, string $name, bool $active, array $cfg): int
	{
		global $USER;
		$cfg = self::normalize($cfg);
		$errors = self::validate($name, $cfg);
		if ($errors)
		{
			throw new \InvalidArgumentException(implode("\n", $errors));
		}
		$c = Application::getConnection();
		$h = $c->getSqlHelper();
		$old = self::get($id);
		$set = "SITE_ID = '" . $h->forSql($siteId) . "', NAME = '" . $h->forSql(mb_substr(trim($name), 0, 200)) . "', ACTIVE = '" . ($active ? 'Y' : 'N')
			. "', CONFIG = '" . $h->forSql(json_encode($cfg, JSON_UNESCAPED_UNICODE)) . "', DATE_UPDATE = NOW(), USER_ID = " . (is_object($USER) ? (int)$USER->GetID() : 'NULL');
		if ($old)
		{
			$c->queryExecute('UPDATE ' . self::TABLE . ' SET ' . $set . ' WHERE ID = ' . $id);
		}
		else
		{
			$c->queryExecute('INSERT INTO ' . self::TABLE . ' SET DISCOUNT_ID = 0, ' . $set);
			$id = (int)$c->getInsertedId();
		}
		try
		{
			self::sync($id, $old['CONFIG']['coupon'] ?? '');
		}
		catch (\Throwable $e)
		{
			if (!$old) { $c->queryExecute('DELETE FROM ' . self::TABLE . ' WHERE ID = ' . $id); }
			throw $e;
		}
		return $id;
	}

	/** Часть настроек, которая компилируется в правило корзины и нужна расчёту. */
	public static function engineConfig(array $cfg): array
	{
		return array_intersect_key($cfg, array_flip(['type', 'groups', 'n', 'm', 'parts', 'percent', 'price', 'tiers', 'min_sum', 'count', 'pick', 'max_times', 'skip_discounted', 'zero']));
	}

	public static function engineConfigByDiscount(int $discountId): ?array
	{
		$row = Application::getConnection()->query('SELECT ID FROM ' . self::TABLE . ' WHERE DISCOUNT_ID = ' . $discountId)->fetch();
		$promo = $row ? self::get((int)$row['ID']) : null;
		return $promo ? self::engineConfig($promo['CONFIG']) : null;
	}

	/** Создаёт или обновляет правило корзины акции. */
	public static function sync(int $id, string $oldCoupon = ''): void
	{
		$promo = self::get($id);
		if (!$promo || !Loader::includeModule('sale'))
		{
			return;
		}
		$cfg = $promo['CONFIG'];
		$engine = self::engineConfig($cfg);
		$fields = [
			'LID' => $promo['SITE_ID'], 'NAME' => $promo['NAME'], 'ACTIVE' => $promo['ACTIVE'] ? 'Y' : 'N', 'XML_ID' => self::XML_PREFIX . $id,
			'CURRENCY' => \Bitrix\Sale\Internals\SiteCurrencyTable::getSiteCurrency($promo['SITE_ID']) ?: \Bitrix\Currency\CurrencyManager::getBaseCurrency(),
			'ACTIVE_FROM' => $cfg['date_from'], 'ACTIVE_TO' => $cfg['date_to'],
			'PRIORITY' => $cfg['priority'], 'SORT' => 100, 'LAST_DISCOUNT' => $cfg['last'] ? 'Y' : 'N', 'LAST_LEVEL_DISCOUNT' => 'N',
			'USER_GROUPS' => $cfg['groups_users'],
			'CONDITIONS' => ['CLASS_ID' => 'CondGroup', 'DATA' => ['All' => 'AND', 'True' => 'True'], 'CHILDREN' => []],
			'ACTIONS' => ['CLASS_ID' => 'CondGroup', 'DATA' => ['All' => 'AND'], 'CHILDREN' => [
				['CLASS_ID' => Action::GetControlID(), 'DATA' => ['cfg' => $engine, 'All' => 'AND', 'True' => 'True'], 'CHILDREN' => []],
			]],
		];
		$discountId = $promo['DISCOUNT_ID'];
		if ($discountId > 0 && !\Bitrix\Sale\Internals\DiscountTable::getById($discountId)->fetch())
		{
			$discountId = 0; // правило удалили в стандартном списке — создаём заново
		}
		global $APPLICATION;
		if ($discountId > 0)
		{
			$ok = \CSaleDiscount::Update($discountId, $fields);
		}
		else
		{
			$ok = $discountId = (int)\CSaleDiscount::Add($fields);
			if ($discountId > 0)
			{
				Application::getConnection()->queryExecute('UPDATE ' . self::TABLE . ' SET DISCOUNT_ID = ' . $discountId . ' WHERE ID = ' . $id);
			}
		}
		if (!$ok)
		{
			$ex = $APPLICATION->GetException();
			// подробности ядра (могут содержать текст ошибки БД) — только в журнал событий, не в интерфейс
			self::log('Правило корзины акции ' . $id . ' не сохранено: ' . ($ex ? $ex->GetString() : 'без описания'));
			throw new \RuntimeException('Правило корзины не сохранено. Подробности — в журнале событий (Настройки → Инструменты → Журнал событий).');
		}
		// Купон акции: старый код убираем, новый добавляем; купоны, заведённые в ядре вручную, не трогаем
		if ($oldCoupon !== '' && $oldCoupon !== $cfg['coupon'])
		{
			foreach (DiscountCouponTable::getList(['filter' => ['=DISCOUNT_ID' => $discountId, '=COUPON' => $oldCoupon], 'select' => ['ID']])->fetchAll() as $row)
			{
				DiscountCouponTable::delete($row['ID']);
			}
		}
		if ($cfg['coupon'] !== '' && !DiscountCouponTable::getList(['filter' => ['=COUPON' => $cfg['coupon']], 'select' => ['ID']])->fetch())
		{
			$add = DiscountCouponTable::add(['DISCOUNT_ID' => $discountId, 'COUPON' => $cfg['coupon'], 'TYPE' => DiscountCouponTable::TYPE_MULTI_ORDER, 'ACTIVE' => 'Y']);
			if (!$add->isSuccess())
			{
				self::log('Купон акции ' . $id . ' не создан: ' . implode('; ', $add->getErrorMessages()));
				throw new \RuntimeException('Купон не создан: возможно, такой код уже есть у другого правила. Подробности — в журнале событий.');
			}
		}
	}

	/** Запись в журнал событий: ошибки ядра показываются администратору сайта там, а не на странице модуля. */
	public static function log(string $message): void
	{
		\CEventLog::Add(['SEVERITY' => 'ERROR', 'AUDIT_TYPE_ID' => 'FD_PROMO_ERROR', 'MODULE_ID' => 'foliadesign.promo',
			'ITEM_ID' => 'promo', 'DESCRIPTION' => mb_substr($message, 0, 2000)]);
	}

	public static function setActive(int $id, bool $active): void
	{
		if (self::get($id))
		{
			Application::getConnection()->queryExecute('UPDATE ' . self::TABLE . " SET ACTIVE = '" . ($active ? 'Y' : 'N') . "', DATE_UPDATE = NOW() WHERE ID = " . $id);
			self::sync($id, self::get($id)['CONFIG']['coupon']);
		}
	}

	public static function delete(int $id): void
	{
		$promo = self::get($id);
		if (!$promo)
		{
			return;
		}
		if ($promo['DISCOUNT_ID'] > 0 && Loader::includeModule('sale'))
		{
			\CSaleDiscount::Delete($promo['DISCOUNT_ID']);
		}
		Application::getConnection()->queryExecute('DELETE FROM ' . self::TABLE . ' WHERE ID = ' . $id);
	}

	/** Правила корзины всех акций: выключить (модуль удаляют с сохранением данных) или удалить. */
	public static function dropRules(bool $delete): void
	{
		if (!Loader::includeModule('sale'))
		{
			return;
		}
		foreach (self::all() as $promo)
		{
			if ($promo['DISCOUNT_ID'] <= 0) { continue; }
			$delete ? \CSaleDiscount::Delete($promo['DISCOUNT_ID']) : \CSaleDiscount::Update($promo['DISCOUNT_ID'], ['ACTIVE' => 'N']);
		}
	}

	/** Условия акции одной фразой — для списка и подсказки в форме. */
	public static function describe(array $cfg, array $names = []): string
	{
		$a = $names['a'] ?? 'товаров акции'; $b = $names['b'] ?? 'второй группы';
		$money = static fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ' '), '0'), ',') . ' ₽';
		$pct = static fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ',') . '%';
		$gift = $cfg['price'] !== null ? 'за ' . $money($cfg['price']) : ($cfg['percent'] >= 100 ? 'бесплатно' : 'со скидкой ' . $pct($cfg['percent']));
		$which = $cfg['pick'] === 'expensive' ? 'самые дорогие' : 'самые дешёвые';
		switch ($cfg['type'])
		{
			case 'nm':
				return 'Из каждых ' . ($cfg['n'] + $cfg['m']) . ' шт. ' . $a . ' — ' . $cfg['m'] . ' шт. ' . $gift . ' (' . $which . ')';
			case 'set':
				return $cfg['parts']['a'] . ' шт. ' . $a . ' + ' . $cfg['parts']['b'] . ' шт. ' . $b . ' — '
					. ($cfg['price'] !== null ? 'комплект за ' . $money($cfg['price']) : 'скидка ' . $pct($cfg['percent']) . ' на комплект');
			case 'bxgy':
				return 'За каждые ' . $cfg['n'] . ' шт. ' . $b . ($cfg['min_sum'] > 0 ? ' на сумму от ' . $money($cfg['min_sum']) : '') . ' — ' . $cfg['m'] . ' шт. ' . $a . ' ' . $gift;
			case 'tiers':
				return 'Скидка на товары ' . $a . ': ' . implode(', ', array_map(static fn($t) => 'от ' . $t['qty'] . ' шт. — ' . $pct($t['percent']), $cfg['tiers']));
			case 'fixed':
				return 'Каждые ' . $cfg['n'] . ' шт. ' . $a . ' — за ' . $money($cfg['price']);
		}
		return '';
	}
}
