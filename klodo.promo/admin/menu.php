<?php
use Bitrix\Main\Localization\Loc;

if ($APPLICATION->GetGroupRight('klodo.promo') < 'R') {
    return false;
}
Loc::loadMessages(__FILE__);
return [
    'parent_menu' => 'global_menu_marketing', 'section' => 'klodo_promo', 'sort' => 470,
    'text' => Loc::getMessage('KL_PROMO_MENU_TEXT'), 'title' => Loc::getMessage('KL_PROMO_MENU_TITLE'),
    'icon' => 'sale_menu_icon_marketing', 'page_icon' => 'sale_page_icon', 'items_id' => 'menu_klodo_promo',
    'items' => [
        ['text' => Loc::getMessage('KL_PROMO_MENU_LIST'), 'url' => 'klodo_promo.php?lang=' . LANGUAGE_ID, 'more_url' => ['klodo_promo.php']],
        ['text' => Loc::getMessage('KL_PROMO_MENU_STATS'), 'url' => 'klodo_promo_stats.php?lang=' . LANGUAGE_ID, 'more_url' => ['klodo_promo_stats.php']],
        ['text' => Loc::getMessage('KL_PROMO_MENU_SETTINGS'), 'url' => 'settings.php?mid=klodo.promo&lang=' . LANGUAGE_ID],
        ['text' => Loc::getMessage('KL_PROMO_MENU_GUIDE'), 'url' => 'klodo_promo_guide.php?lang=' . LANGUAGE_ID],
    ],
];
