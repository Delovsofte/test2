<?php

namespace Foliadesign\Promo;

use Bitrix\Main\Loader;
use Bitrix\Sale;

/** Пробная корзина: считает заказ в памяти теми же правилами, что и витрина, ничего не сохраняя. */
class Tester
{
	/**
	 * @param array<int, float> $items ID товара => количество
	 * @return array{rows: array, total: float, base: float, rules: string[], errors: string[], margin: array<int, float>}
	 */
	public static function run(string $siteId, array $items, string $coupon = ''): array
	{
		$out = ['rows' => [], 'total' => 0.0, 'base' => 0.0, 'rules' => [], 'errors' => [], 'margin' => []];
		if (!Loader::includeModule('sale') || !Loader::includeModule('catalog'))
		{
			$out['errors'][] = 'Нужны модули «Интернет-магазин» и «Торговый каталог».';
			return $out;
		}
		global $USER;
		$currency = Sale\Internals\SiteCurrencyTable::getSiteCurrency($siteId) ?: \Bitrix\Currency\CurrencyManager::getBaseCurrency();
		Sale\DiscountCouponsManager::init(Sale\DiscountCouponsManager::MODE_EXTERNAL);
		Sale\DiscountCouponsManager::clear(true);
		if ($coupon !== '')
		{
			Sale\DiscountCouponsManager::add($coupon);
		}
		$order = Sale\Order::create($siteId, is_object($USER) ? (int)$USER->GetID() : 0, $currency);
		$basket = Sale\Basket::create($siteId);
		foreach ($items as $productId => $qty)
		{
			if ($productId <= 0 || $qty <= 0) { continue; }
			// Товар с торговыми предложениями в корзину не кладётся — берём его первое доступное предложение
			if (\CCatalogSku::getExistOffers([$productId])[$productId] ?? false)
			{
				$offers = \CCatalogSku::getOffersList([$productId], 0, ['ACTIVE' => 'Y', 'AVAILABLE' => 'Y'], ['ID'])[$productId] ?? [];
				if (!$offers)
				{
					$out['errors'][] = 'У товара ' . $productId . ' нет доступных торговых предложений.';
					continue;
				}
				$productId = (int)array_key_first($offers);
			}
			$item = $basket->createItem('catalog', $productId);
			$res = $item->setFields(['QUANTITY' => $qty, 'CURRENCY' => $currency, 'LID' => $siteId,
				'PRODUCT_PROVIDER_CLASS' => \Bitrix\Catalog\Product\Basket::getDefaultProviderName()]);
			if (!$res->isSuccess() || $item->getBasePrice() <= 0)
			{
				$out['errors'][] = 'Товар ' . $productId . ' нельзя положить в корзину: нет цены или его нет в наличии.';
				$item->delete();
			}
		}
		if (!count($basket))
		{
			Sale\DiscountCouponsManager::clear(true);
			return $out;
		}
		Margin::resetHits();
		$order->setBasket($basket);
		foreach ($order->getBasket() as $item)
		{
			$qty = (float)$item->getQuantity();
			$out['rows'][] = ['id' => (int)$item->getProductId(), 'name' => (string)$item->getField('NAME'), 'qty' => $qty,
				'base' => (float)$item->getBasePrice(), 'price' => (float)$item->getPrice(),
				'sum' => round($item->getPrice() * $qty, 2), 'discount' => round(($item->getBasePrice() - $item->getPrice()) * $qty, 2)];
			$out['total'] += $item->getPrice() * $qty;
			$out['base'] += $item->getBasePrice() * $qty;
		}
		$out['total'] = round($out['total'], 2); $out['base'] = round($out['base'], 2);
		$result = $order->getDiscount()->getApplyResult(true);
		foreach (($result['DISCOUNT_LIST'] ?? []) as $d)
		{
			if (($d['APPLY'] ?? 'Y') === 'Y') { $out['rules'][] = (string)$d['NAME']; }
		}
		// Товары, скидку на которые ограничила защита маржи: ID => минимальная цена
		$out['margin'] = Margin::hits();
		Sale\DiscountCouponsManager::clear(true);
		return $out;
	}
}
