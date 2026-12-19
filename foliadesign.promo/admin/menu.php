<?php
use Bitrix\Main\Localization\Loc;

if ($APPLICATION->GetGroupRight('foliadesign.promo') < 'R') {
    return false;
}
Loc::loadMessages(__FILE__);
return [
    'parent_menu' => 'global_menu_marketing', 'section' => 'foliadesign_promo', 'sort' => 470,
    'text' => Loc::getMessage('FD_PROMO_MENU_TEXT'), 'title' => Loc::getMessage('FD_PROMO_MENU_TITLE'),
    'icon' => 'sale_menu_icon_marketing', 'page_icon' => 'sale_page_icon', 'items_id' => 'menu_foliadesign_promo',
    'items' => [
        ['text' => Loc::getMessage('FD_PROMO_MENU_LIST'), 'url' => 'foliadesign_promo.php?lang=' . LANGUAGE_ID, 'more_url' => ['foliadesign_promo.php']],
        ['text' => Loc::getMessage('FD_PROMO_MENU_STATS'), 'url' => 'foliadesign_promo_stats.php?lang=' . LANGUAGE_ID, 'more_url' => ['foliadesign_promo_stats.php']],
        ['text' => Loc::getMessage('FD_PROMO_MENU_SETTINGS'), 'url' => 'settings.php?mid=foliadesign.promo&lang=' . LANGUAGE_ID],
        ['text' => Loc::getMessage('FD_PROMO_MENU_GUIDE'), 'url' => 'foliadesign_promo_guide.php?lang=' . LANGUAGE_ID],
    ],
];
