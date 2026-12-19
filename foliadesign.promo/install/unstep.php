<?php
use Bitrix\Main\Localization\Loc;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) { return; }
Loc::loadMessages(__DIR__ . '/index.php');
?>
<form method="post" action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>">
    <?= bitrix_sessid_post() ?>
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="hidden" name="id" value="foliadesign.promo">
    <input type="hidden" name="uninstall" value="Y"><input type="hidden" name="step" value="2">
    <p><label><input type="checkbox" name="keep" value="Y" checked> <?= htmlspecialcharsbx(Loc::getMessage('FD_PROMO_UNINSTALL_KEEP')) ?></label></p>
    <p><?= htmlspecialcharsbx(Loc::getMessage('FD_PROMO_UNINSTALL_NOTE')) ?></p>
    <input type="submit" value="<?= htmlspecialcharsbx(Loc::getMessage('FD_PROMO_UNINSTALL_BUTTON')) ?>">
</form>
