<?php
use Bitrix\Main\Localization\Loc;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) { return; }
Loc::loadMessages(__DIR__ . '/index.php');
CAdminMessage::ShowNote(Loc::getMessage('FD_PROMO_INSTALLED'));
?>
<p><a href="/bitrix/admin/foliadesign_promo.php?lang=<?= LANGUAGE_ID ?>"><?= htmlspecialcharsbx(Loc::getMessage('FD_PROMO_OPEN')) ?></a></p>
