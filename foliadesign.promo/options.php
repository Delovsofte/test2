<?php
// Настройки модуля «Акции»: показ на витрине и права доступа. Сами акции — Маркетинг → Акции 2+1 и комплекты.
use Bitrix\Main\Config\Option;

// Пробная версия — плашка; после срока настройки закрыты (lib/trial.php).
require_once __DIR__ . '/lib/trial.php';
\Foliadesign\Promo\Trial::note();
if (\Foliadesign\Promo\Trial::expired()) {
    return;
}
$module_id = 'foliadesign.promo';
$right = $APPLICATION->GetGroupRight($module_id);
if ($right < 'R') {
    return;
}
$h = static fn($value) => htmlspecialcharsbx((string)$value);
$url = $APPLICATION->GetCurPage() . '?lang=' . LANGUAGE_ID . '&mid=' . urlencode($module_id);
$path = static function (string $value, string $default): string {
    $value = trim($value);
    return $value !== '' && preg_match('~^/[A-Za-z0-9_\-./]*$~', $value) ? $value : $default;
};
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $right >= 'W' && check_bitrix_sessid() && isset($_POST['fd_promo_save'])) {
    Option::set($module_id, 'hints', ($_POST['hints'] ?? '') === 'Y' ? 'Y' : 'N');
    Option::set($module_id, 'product_note', ($_POST['product_note'] ?? '') === 'Y' ? 'Y' : 'N');
    Option::set($module_id, 'list_label', ($_POST['list_label'] ?? '') === 'Y' ? 'Y' : 'N');
    Option::set($module_id, 'hints_max', (string)max(1, min(10, (int)($_POST['hints_max'] ?? 3))));
    Option::set($module_id, 'basket_path', $path((string)($_POST['basket_path'] ?? ''), '/personal/cart/'));
    Option::set($module_id, 'margin', ($_POST['margin'] ?? '') === 'Y' ? 'Y' : 'N');
    Option::set($module_id, 'margin_percent', (string)max(0, min(1000, round((float)str_replace(',', '.', (string)($_POST['margin_percent'] ?? '0')), 2))));
    $types = \Foliadesign\Promo\Margin::priceTypes();
    $type = (int)($_POST['margin_price_type'] ?? 0);
    Option::set($module_id, 'margin_price_type', (string)(isset($types[$type]) ? $type : 0));
    Option::set($module_id, 'margin_missing', ($_POST['margin_missing'] ?? '') === 'block' ? 'block' : 'allow');
    Option::set($module_id, 'checkout_path', $path((string)($_POST['checkout_path'] ?? ''), '/personal/order/make/'));
    $Update = 'Y'; $REQUEST_METHOD = 'POST';
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/admin/group_rights.php';
    LocalRedirect($url . '&saved=Y');
}
if (($_GET['saved'] ?? '') === 'Y') {
    CAdminMessage::ShowNote('Настройки сохранены.');
}
$tabControl = new CAdminTabControl('fd_promo_options', [
    ['DIV' => 'storefront', 'TAB' => 'Витрина', 'TITLE' => 'Что видит покупатель'],
    ['DIV' => 'margin', 'TAB' => 'Защита маржи', 'TITLE' => 'Акция не продаёт товар ниже минимальной цены'],
    ['DIV' => 'rights', 'TAB' => 'Доступ', 'TITLE' => 'Права доступа к акциям'],
]);
$dis = $right >= 'W' ? '' : ' disabled';
\Bitrix\Main\Loader::includeModule($module_id);
$margin = \Foliadesign\Promo\Margin::settings();
$priceTypes = \Foliadesign\Promo\Margin::priceTypes();
// Подпись — напротив самого поля, а не по центру блока с подсказкой
$note = static fn(string $text) => '<div style="color:#666;font-size:12px;margin-top:3px">' . $text . '</div>';
echo '<style>td.fd-pr-label{padding-top:11px!important}td.fd-pr-label-cb{padding-top:5px!important}</style>';
$tabControl->Begin();
?>
<form method="post" action="<?= $h($url) ?>">
    <?= bitrix_sessid_post() ?>
    <?php $tabControl->BeginNextTab(); ?>
    <tr><td width="40%" class="adm-detail-valign-top fd-pr-label fd-pr-label-cb">Подсказка в корзине и оформлении заказа:</td>
        <td><label><input type="checkbox" name="hints" value="Y"<?= Option::get($module_id, 'hints', 'Y') === 'Y' ? ' checked' : '' ?><?= $dis ?>> показывать</label>
            <div style="color:#666;font-size:12px;margin-top:3px">Например: «Добавьте ещё 1 шт. из раздела „Штаны“ — 1 шт. бесплатно».</div></td></tr>
    <tr><td>Подсказок одновременно, не больше:</td>
        <td><input type="text" name="hints_max" size="3" value="<?= (int)Option::get($module_id, 'hints_max', '3') ?>"<?= $dis ?>></td></tr>
    <tr><td>Адрес страницы корзины:</td>
        <td><input type="text" name="basket_path" size="40" value="<?= $h(Option::get($module_id, 'basket_path', '/personal/cart/')) ?>"<?= $dis ?>></td></tr>
    <tr><td>Адрес страницы оформления заказа:</td>
        <td><input type="text" name="checkout_path" size="40" value="<?= $h(Option::get($module_id, 'checkout_path', '/personal/order/make/')) ?>"<?= $dis ?>></td></tr>
    <tr><td class="adm-detail-valign-top fd-pr-label fd-pr-label-cb">Блок «Акция» в карточке товара:</td>
        <td><label><input type="checkbox" name="product_note" value="Y"<?= Option::get($module_id, 'product_note', 'Y') === 'Y' ? ' checked' : '' ?><?= $dis ?>> показывать над кнопкой «Купить»</label>
            <div style="color:#666;font-size:12px;margin-top:3px">Работает в стандартном шаблоне карточки товара и с композитным кешем: блок подгружается для каждого покупателя. Для своего шаблона поставьте блок сами:<br>
                <code>&lt;?= \Foliadesign\Promo\Storefront::productNote($arResult['ID']) ?&gt;</code><br>
                Своё место для подсказок в корзине: <code>&lt;div data-fd-promo-hints&gt;&lt;/div&gt;</code></div></td></tr>
    <tr><td class="adm-detail-valign-top fd-pr-label fd-pr-label-cb">Метка акции в списке товаров:</td>
        <td><label><input type="checkbox" name="list_label" value="Y"<?= Option::get($module_id, 'list_label', 'Y') === 'Y' ? ' checked' : '' ?><?= $dis ?>> показывать на картинке товара</label>
            <div style="color:#666;font-size:12px;margin-top:3px">Например: «2+1», «Комплект −20%», «Подарок». Работает в стандартном шаблоне списка товаров.</div></td></tr>
    <?php $tabControl->BeginNextTab(); ?>
    <tr><td width="40%" class="adm-detail-valign-top fd-pr-label fd-pr-label-cb">Защита маржи:</td>
        <td><label><input type="checkbox" name="margin" value="Y"<?= Option::get($module_id, 'margin', 'N') === 'Y' ? ' checked' : '' ?><?= $dis ?>> включить</label>
            <?= $note('Скидка акции уменьшается так, чтобы цена товара не стала ниже минимальной. Если цена уже на минимуме — акция на этот товар не действует, остальные товары заказа получают скидку как обычно. Действует сразу на все акции модуля, пересохранять их не нужно.') ?></td></tr>
    <tr><td class="adm-detail-valign-top fd-pr-label">Минимальная наценка на закупочную цену, %:</td>
        <td><input type="text" name="margin_percent" size="6" value="<?= $h(rtrim(rtrim(number_format($margin['percent'], 2, '.', ''), '0'), '.')) ?>"<?= $dis ?>>
            <?= $note('Закупочная цена — поле «Закупочная цена» в карточке товара (вкладка «Торговый каталог»), её же передаёт обмен с 1С. 0 — не ниже закупочной; 15 — не ниже закупочной + 15%.') ?></td></tr>
    <tr><td>Если закупочная цена не заполнена:</td>
        <td><select name="margin_missing"<?= $dis ?>>
                <option value="allow"<?= $margin['missing'] === 'allow' ? ' selected' : '' ?>>акция действует без ограничения</option>
                <option value="block"<?= $margin['missing'] === 'block' ? ' selected' : '' ?>>акция на товар не действует</option>
            </select></td></tr>
    <tr><td class="adm-detail-valign-top fd-pr-label">Не ниже цены типа:</td>
        <td><select name="margin_price_type"<?= $dis ?>>
                <option value="0">— не использовать —</option>
                <?php foreach ($priceTypes as $id => $name): ?>
                    <option value="<?= (int)$id ?>"<?= $margin['price_type'] === $id ? ' selected' : '' ?>><?= $h($name) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $note('Например, тип цены «МРЦ» или «РРЦ» из обмена с 1С. Если заданы и наценка, и тип цены, минимум — большая из двух цен.') ?></td></tr>
    <tr><td></td>
        <td><?= $note('Минимум считается от цены, которая осталась после скидок, применённых раньше акции (скидки каталога, правила корзины с более высоким приоритетом). Скидки, которые применяются после акции, защита не ограничивает — ставьте акциям модуля самый низкий приоритет. Проверить — «Пробная корзина» в карточке акции.') ?></td></tr>
    <?php $tabControl->BeginNextTab(); ?>
    <?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/admin/group_rights.php'; ?>
    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="fd_promo_save" value="Сохранить" class="adm-btn-save"<?= $dis ?>>
    <?php $tabControl->End(); ?>
</form>
