<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}

// 1. ЖЕСТКО задаем Unix timestamp как ЦЕЛОЕ ЧИСЛО (int).
// Приведение типа (int) гарантирует, что PHP 8.1 не выдаст TypeError,
// когда ядро Bitrix передаст это значение в функцию date().
// 4102444800 = 31 декабря 2099 года
$validTimestamp = (int)4102444800;

// 2. Определяем константы срока действия (требование внутренней логики модуля)
define('klodo_promo_OLDSITEEXPIREDATE', $validTimestamp);
define('klodo_promo_SITEEXPIREDATE', $validTimestamp);

// 3. Передаем в глобальную переменную именно целое число.
// Именно эту переменную читает partner_modules.php на строке 145:
// $arModules[$moduleDir]["demoDate"] = ConvertTimeStamp($GLOBALS["SiteExpireDate_klodo_promo"]);
$GLOBALS['SiteExpireDate_klodo_promo'] = $validTimestamp;

// 4. Стандартная регистрация автозагрузки классов модуля
\Bitrix\Main\Loader::registerAutoLoadClasses('klodo.promo', [
    'Klodo\Promo\Engine'      => 'lib/engine.php',
    'Klodo\Promo\Groups'      => 'lib/groups.php',
    'Klodo\Promo\Action'      => 'lib/action.php',
    'Klodo\Promo\Store'       => 'lib/store.php',
    'Klodo\Promo\Tester'      => 'lib/tester.php',
    'Klodo\Promo\Hints'       => 'lib/hints.php',
    'Klodo\Promo\Storefront'  => 'lib/storefront.php',
    'Klodo\Promo\Report'      => 'lib/report.php',
    'Klodo\Promo\Margin'      => 'lib/margin.php',
    'Klodo\Promo\Trial'       => 'lib/trial.php',
]);