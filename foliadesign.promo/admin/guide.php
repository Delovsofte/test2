<?php
/**
 * Маркетинг → Акции 2+1 и комплекты → Инструкция.
 * Текст — help/guide.html, его собирает tools/guides/build.py из docs/guides/foliadesign.promo.md (руками не править).
 * Страница открыта и после пробного периода: в ней нет действий, только текст.
 */
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';
require_once dirname(__DIR__) . '/lib/trial.php';

if ($APPLICATION->GetGroupRight('foliadesign.promo') < 'R')
{
	$APPLICATION->AuthForm('Доступ запрещён');
}

$APPLICATION->SetTitle('Акции: 2+1, комплекты, подарок за покупку — инструкция');
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
\Foliadesign\Promo\Trial::note();

$file = dirname(__DIR__) . '/help/guide.html';
echo is_file($file) ? file_get_contents($file) : '<p>Инструкция не найдена — переустановите модуль.</p>';
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
