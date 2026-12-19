<?php

namespace Foliadesign\Promo;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Page\Asset;

/** Витрина: подсказка в корзине и оформлении заказа, блок «Акция» в карточке товара. */
class Storefront
{
	public const ASSET = '/bitrix/js/foliadesign.promo/';
	private const MODULE = 'foliadesign.promo';

	private static function path(string $path): string
	{
		return '/' . trim(preg_replace('~index\.php$~', '', $path), '/');
	}

	/** main:OnProlog — подключает скрипт подсказок на страницах корзины и оформления; отвечает на его запрос. */
	public static function onProlog(): void
	{
		if (PHP_SAPI === 'cli' || (defined('ADMIN_SECTION') && ADMIN_SECTION) || !defined('SITE_ID'))
		{
			return;
		}
		try
		{
			if (($_GET['fd_promo'] ?? '') === 'hints')
			{
				$hints = Option::get(self::MODULE, 'hints', 'Y') === 'Y' ? Hints::forBasket((string)SITE_ID) : [];
				$GLOBALS['APPLICATION']->RestartBuffer();
				header('Content-Type: application/json; charset=UTF-8');
				header('Cache-Control: private, no-store');
				header('X-Robots-Tag: noindex, nofollow');
				echo json_encode(['hints' => $hints], JSON_UNESCAPED_UNICODE);
				\CMain::FinalActions();
				die();
			}
			if (($_GET['fd_promo'] ?? '') === 'labels')
			{
				$ids = array_map('intval', explode(',', (string)($_GET['ids'] ?? '')));
				$labels = Option::get(self::MODULE, 'list_label', 'Y') === 'Y' ? Hints::forList((string)SITE_ID, $ids) : [];
				$GLOBALS['APPLICATION']->RestartBuffer();
				header('Content-Type: application/json; charset=UTF-8');
				header('Cache-Control: private, no-store');
				header('X-Robots-Tag: noindex, nofollow');
				echo json_encode(['labels' => (object)$labels], JSON_UNESCAPED_UNICODE);
				\CMain::FinalActions();
				die();
			}
			if (($_GET['fd_promo'] ?? '') === 'note')
			{
				$html = Option::get(self::MODULE, 'product_note', 'Y') === 'Y' ? self::renderNote((int)($_GET['id'] ?? 0)) : '';
				$GLOBALS['APPLICATION']->RestartBuffer();
				header('Content-Type: application/json; charset=UTF-8');
				header('Cache-Control: private, no-store');
				header('X-Robots-Tag: noindex, nofollow');
				echo json_encode(['html' => $html], JSON_UNESCAPED_UNICODE);
				\CMain::FinalActions();
				die();
			}
			$hasPromos = static fn() => (bool)array_filter(Store::all((string)SITE_ID), static fn($p) => $p['ACTIVE']);
			if (Option::get(self::MODULE, 'list_label', 'Y') === 'Y' && $hasPromos())
			{
				Asset::getInstance()->addCss(self::ASSET . 'promo.css');
				Asset::getInstance()->addJs(self::ASSET . 'promo.js');
			}
			if (Option::get(self::MODULE, 'hints', 'Y') !== 'Y')
			{
				return;
			}
			$dir = defined('SITE_DIR') ? rtrim((string)SITE_DIR, '/') : '';
			$page = self::path($GLOBALS['APPLICATION']->GetCurPage());
			$pages = [self::path(Option::get(self::MODULE, 'basket_path', $dir . '/personal/cart/')), self::path(Option::get(self::MODULE, 'checkout_path', $dir . '/personal/order/make/'))];
			if (in_array($page, $pages, true) && Store::all((string)SITE_ID))
			{
				Asset::getInstance()->addCss(self::ASSET . 'promo.css');
				Asset::getInstance()->addJs(self::ASSET . 'promo.js');
			}
		}
		catch (\Throwable $e)
		{
			// витрина работает как без модуля
		}
	}

	/**
	 * Место под блок «Акция» в карточке товара. Сам блок приходит отдельным запросом для каждого покупателя:
	 * так страница может лежать в композитном кеше, а покупатель видит только свои акции (группа, купон, срок).
	 * Для своего шаблона: <?= \Foliadesign\Promo\Storefront::productNote($arResult['ID']) ?>
	 */
	public static function productNote(int $productId): string
	{
		if ($productId <= 0)
		{
			return '';
		}
		return '<link rel="stylesheet" href="' . self::ASSET . 'promo.css">'
			. '<div data-fd-promo-note-slot="' . $productId . '"></div>'
			. '<script src="' . self::ASSET . 'promo.js" defer></script>';
	}

	/** Готовый блок «Акция» для текущего покупателя; пусто — акций на товар нет. */
	public static function renderNote(int $productId): string
	{
		if ($productId <= 0 || !defined('SITE_ID') || !Loader::includeModule('catalog'))
		{
			return '';
		}
		$html = '';
		foreach (Hints::forProduct((string)SITE_ID, $productId) as $p)
		{
			$html .= '<div class="fd-promo-note__item"><b>' . htmlspecialcharsbx($p['title']) . '</b><span>' . htmlspecialcharsbx($p['text'])
				. ($p['until'] !== '' ? ' <i>' . htmlspecialcharsbx($p['until']) . '</i>' : '') . '</span></div>';
		}
		return $html === '' ? '' : '<div class="fd-promo-note" data-fd-promo-note><div class="fd-promo-note__label">Акция</div>' . $html . '</div>';
	}

	/** main:OnEndBufferContent — ставит блок «Акция» над кнопкой «Купить» в стандартной карточке товара. */
	public static function onBuffer(&$content): void
	{
		try
		{
			if ((defined('ADMIN_SECTION') && ADMIN_SECTION === true) || !is_string($content) || $content === ''
				|| Option::get(self::MODULE, 'product_note', 'Y') !== 'Y')
			{
				return;
			}
			$elementId = (int)($GLOBALS['CATALOG_CURRENT_ELEMENT_ID'] ?? 0);
			if ($elementId <= 0 || strpos($content, 'data-fd-promo-note') !== false || !defined('SITE_ID')
				|| !array_filter(Store::all((string)SITE_ID), static fn($p) => $p['ACTIVE']))
			{
				return;
			}
			if (!preg_match('~<div\b(?=[^>]*data-entity="main-button-container")[^>]*>~u', $content, $m, PREG_OFFSET_CAPTURE))
			{
				return;
			}
			$content = substr($content, 0, $m[0][1]) . self::productNote($elementId) . substr($content, $m[0][1]);
		}
		catch (\Throwable $e)
		{
			// страница остаётся как есть
		}
	}
}
