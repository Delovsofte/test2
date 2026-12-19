<?php
/**
 * Маркетинг → Акции 2+1 и комплекты. Одна страница: список акций, форма акции и пробная корзина.
 */
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';
// Пробный период закончился — страница закрыта, вместо неё сообщение, что продолжает работать.
require_once dirname(__DIR__) . '/lib/trial.php';
if (\Foliadesign\Promo\Trial::expired())
{
	require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
	\Foliadesign\Promo\Trial::note();
	require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
	die();
}

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Foliadesign\Promo\Groups;
use Foliadesign\Promo\Report;
use Foliadesign\Promo\Store;
use Foliadesign\Promo\Tester;

$title = 'Акции: 2+1, комплекты, подарок за покупку';
if (!Loader::includeModule('foliadesign.promo') || !Loader::includeModule('sale') || !Loader::includeModule('catalog') || !Loader::includeModule('iblock'))
{
	require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
	ShowError('Нужны модули «Акции», «Интернет-магазин», «Торговый каталог» и «Информационные блоки».');
	require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
	return;
}
$right = $APPLICATION->GetGroupRight('foliadesign.promo');
if ($right < 'R')
{
	$APPLICATION->AuthForm('Доступ запрещён');
}
$canEdit = $right >= 'W';
$page = '/bitrix/admin/foliadesign_promo.php';
$request = Application::getInstance()->getContext()->getRequest();
$e = static fn($s) => htmlspecialcharsbx((string)$s);
$money = static fn($v) => number_format((float)$v, 2, ',', ' ');
$url = static fn(array $q = []) => $page . '?' . http_build_query(['lang' => LANGUAGE_ID] + $q);

$sites = [];
$res = \Bitrix\Main\SiteTable::getList(['select' => ['LID', 'NAME'], 'filter' => ['=ACTIVE' => 'Y'], 'order' => ['SORT' => 'ASC']]);
while ($s = $res->fetch()) { $sites[$s['LID']] = $s['NAME']; }

/** Каталоги (без каталогов предложений): разделы и свойства для выбора группы товаров. */
$catalogIblocks = [];
foreach (\Bitrix\Catalog\CatalogIblockTable::getList(['select' => ['IBLOCK_ID', 'PRODUCT_IBLOCK_ID']])->fetchAll() as $row)
{
	if ((int)$row['PRODUCT_IBLOCK_ID'] === 0) { $catalogIblocks[] = (int)$row['IBLOCK_ID']; }
}
$sectionOptions = []; $sectionNames = []; $propOptions = [];
foreach ($catalogIblocks as $iblockId)
{
	$res = CIBlockSection::GetList(['LEFT_MARGIN' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], false, ['ID', 'NAME', 'DEPTH_LEVEL']);
	while ($s = $res->Fetch())
	{
		$sectionOptions[(int)$s['ID']] = str_repeat('· ', max(0, (int)$s['DEPTH_LEVEL'] - 1)) . $s['NAME'];
		$sectionNames[(int)$s['ID']] = $s['NAME'];
	}
	$res = CIBlockProperty::GetList(['SORT' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
	while ($p = $res->Fetch())
	{
		if ($p['CODE'] !== '' && in_array($p['PROPERTY_TYPE'], ['L', 'S', 'E'], true)) { $propOptions[$p['CODE']] = $p['NAME'] . ' [' . $p['CODE'] . ']'; }
	}
}
/** Названия товаров по ID — для плашек выбранных товаров. */
$productNames = static function (array $ids): array {
	$out = [];
	if ($ids)
	{
		$res = CIBlockElement::GetList([], ['ID' => $ids, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'NAME']);
		while ($el = $res->Fetch()) { $out[(int)$el['ID']] = (string)$el['NAME']; }
	}
	return $out;
};
// Подсказки поиска товаров: по названию, артикулу, внешнему коду или номеру.
if ($request->get('ajax') === 'products')
{
	$APPLICATION->RestartBuffer();
	header('Content-Type: application/json; charset=UTF-8');
	$query = trim((string)$request->get('q'));
	$found = [];
	if ($catalogIblocks && mb_strlen($query) >= 2 && check_bitrix_sessid())
	{
		$db = Application::getConnection(); $sql = $db->getSqlHelper();
		$in = implode(',', array_map('intval', $catalogIblocks));
		$like = "'" . $sql->forSql('%' . addcslashes(mb_substr($query, 0, 80), '%_\\') . '%') . "'";
		$start = "'" . $sql->forSql(addcslashes(mb_substr($query, 0, 80), '%_\\') . '%') . "'";
		$where = "e.NAME LIKE $like OR e.XML_ID LIKE $start OR e.CODE LIKE $start" . (ctype_digit($query) ? ' OR e.ID = ' . (int)$query : '');
		// Артикул лежит в свойстве; ищем в инфоблоках с общим хранением свойств
		$articles = array_column($db->query("SELECT ID FROM b_iblock_property WHERE IBLOCK_ID IN ($in) AND VERSION = 1 AND CODE IN ('ARTNUMBER','CML2_ARTICLE','ARTICLE','ARTIKUL')")->fetchAll(), 'ID');
		if ($articles)
		{
			$where .= ' OR EXISTS (SELECT 1 FROM b_iblock_element_property a WHERE a.IBLOCK_ELEMENT_ID = e.ID AND a.IBLOCK_PROPERTY_ID IN (' . implode(',', array_map('intval', $articles)) . ") AND a.VALUE LIKE $start)";
		}
		$rows = $db->query("SELECT e.ID, e.NAME, e.ACTIVE, s.NAME SECTION_NAME FROM b_iblock_element e LEFT JOIN b_iblock_section s ON s.ID = e.IBLOCK_SECTION_ID
			WHERE e.IBLOCK_ID IN ($in) AND e.WF_PARENT_ELEMENT_ID IS NULL AND ($where) ORDER BY (e.NAME LIKE $start) DESC, e.NAME, e.ID LIMIT 20")->fetchAll();
		foreach ($rows as $row)
		{
			$found[] = ['id' => (int)$row['ID'], 'name' => (string)$row['NAME'], 'section' => (string)($row['SECTION_NAME'] ?? ''), 'active' => $row['ACTIVE'] === 'Y'];
		}
	}
	echo \Bitrix\Main\Web\Json::encode($found);
	die();
}
$userGroups = [];
$res = CGroup::GetList('c_sort', 'asc', ['ACTIVE' => 'Y']);
while ($g = $res->Fetch()) { $userGroups[(int)$g['ID']] = $g['NAME']; }

/** Название группы товаров для фразы об акции. */
$groupName = static function (array $g) use ($sectionNames): string {
	if (!empty($g['all'])) { return 'любых товаров'; }
	$parts = [];
	foreach (array_slice($g['sections'], 0, 2) as $id) { $parts[] = '«' . ($sectionNames[$id] ?? 'раздел ' . $id) . '»'; }
	if (count($g['sections']) > 2) { $parts[] = 'ещё ' . (count($g['sections']) - 2) . ' разд.'; }
	if ($g['products']) { $parts[] = count($g['products']) . ' тов.'; }
	if ($g['prop'] !== '') { $parts[] = $g['prop'] . ' = ' . implode(', ', array_slice($g['prop_values'], 0, 2)); }
	return $parts ? 'из ' . implode(', ', $parts) : 'товаров акции';
};
$describe = static fn(array $cfg) => Store::describe($cfg, ['a' => $groupName($cfg['groups']['a']), 'b' => $groupName($cfg['groups']['b'])]);

$id = (int)$request->get('id');
$mode = (string)$request->get('mode'); // '' — список, 'edit' — форма
$errors = []; $note = ''; $preview = false;
$promo = $id > 0 ? Store::get($id) : null;
if ($id > 0 && !$promo) { $errors[] = 'Акция не найдена.'; $mode = ''; }

if ($request->isPost() && check_bitrix_sessid())
{
	$do = (string)$request->getPost('do');
	if (!$canEdit && !in_array($do, ['test', 'preview'], true))
	{
		$errors[] = 'Недостаточно прав для изменения акций.';
	}
	elseif ($do === 'save')
	{
		$in = (array)$request->getPost('cfg');
		$siteId = isset($sites[(string)$request->getPost('site')]) ? (string)$request->getPost('site') : (string)array_key_first($sites);
		try
		{
			$id = Store::save($id, $siteId, (string)$request->getPost('name'), $request->getPost('active') === 'Y', $in);
			LocalRedirect($url(['mode' => 'edit', 'id' => $id, 'saved' => 'Y']));
		}
		catch (\InvalidArgumentException $ex) { $errors = explode("\n", $ex->getMessage()); }
		catch (\Throwable $ex)
		{
			// исключения модуля несут понятный текст, прочие — в журнал событий
			if (get_class($ex) === \RuntimeException::class) { $errors[] = $ex->getMessage(); }
			else { Store::log('Акция не сохранена: ' . get_class($ex) . ': ' . $ex->getMessage()); $errors[] = 'Не удалось сохранить акцию. Подробности — в журнале событий.'; }
		}
		// форма остаётся с введёнными значениями
		$promo = ['ID' => $id, 'SITE_ID' => $siteId, 'NAME' => (string)$request->getPost('name'), 'ACTIVE' => $request->getPost('active') === 'Y',
			'DISCOUNT_ID' => $promo['DISCOUNT_ID'] ?? 0, 'CONFIG' => Store::normalize($in), 'DATE_UPDATE' => ''];
		$mode = 'edit';
	}
	elseif ($do === 'preview')
	{
		$in = (array)$request->getPost('cfg');
		$siteId = isset($sites[(string)$request->getPost('site')]) ? (string)$request->getPost('site') : (string)array_key_first($sites);
		$promo = ['ID' => $id, 'SITE_ID' => $siteId, 'NAME' => (string)$request->getPost('name'), 'ACTIVE' => $request->getPost('active') === 'Y',
			'DISCOUNT_ID' => $promo['DISCOUNT_ID'] ?? 0, 'CONFIG' => Store::normalize($in), 'DATE_UPDATE' => ''];
		$errors = Store::validate($promo['NAME'] !== '' ? $promo['NAME'] : 'x', $promo['CONFIG']);
		$preview = !$errors;
		$mode = 'edit';
	}
	elseif ($do === 'toggle' && $promo)
	{
		Store::setActive($id, !$promo['ACTIVE']);
		LocalRedirect($url());
	}
	elseif ($do === 'delete' && $promo)
	{
		Store::delete($id);
		LocalRedirect($url(['deleted' => 'Y']));
	}
}
$days = in_array((int)$request->get('days'), [7, 30, 90, 365], true) ? (int)$request->get('days') : 30;
$reportSite = isset($sites[(string)$request->get('rsite')]) ? (string)$request->get('rsite') : (string)array_key_first($sites);
if ($request->get('csv') === 'Y' && check_bitrix_sessid())
{
	$APPLICATION->RestartBuffer();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="promo-report-' . $days . 'd.csv"');
	echo Report::csv($reportSite, $days);
	die();
}
if ($request->get('saved') === 'Y') { $note = 'Акция сохранена. Проверьте её на пробной корзине ниже.'; }
if ($request->get('deleted') === 'Y') { $note = 'Акция удалена.'; }

// Пробная корзина
$test = null; $testItems = [];
if ($mode === 'edit' && $promo && $promo['ID'] > 0 && $request->isPost() && check_bitrix_sessid() && $request->getPost('do') === 'test')
{
	foreach ((array)$request->getPost('test_id') as $i => $pid)
	{
		$qty = (float)str_replace(',', '.', (string)($request->getPost('test_qty')[$i] ?? 0));
		if ((int)$pid > 0 && $qty > 0) { $testItems[(int)$pid] = ($testItems[(int)$pid] ?? 0) + $qty; }
	}
	$test = Tester::run($promo['SITE_ID'], $testItems, $promo['CONFIG']['coupon']);
}

$APPLICATION->SetTitle($mode === 'edit' ? ($promo && $promo['ID'] ? 'Акция: ' . htmlspecialcharsbx($promo['NAME']) : 'Новая акция') : $title);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
\Foliadesign\Promo\Trial::note();
CJSCore::Init(['date']);
foreach ($errors as $err) { CAdminMessage::ShowMessage(['MESSAGE' => htmlspecialcharsbx($err), 'TYPE' => 'ERROR']); }
if ($note !== '') { CAdminMessage::ShowNote($note); }
?>
<style>
	.fd-pr-types{display:flex;flex-wrap:wrap;gap:12px;margin:0 0 18px}
	.fd-pr-type{display:block;width:230px;padding:12px 14px;border:1px solid #c5ced3;border-radius:6px;background:#fff;text-decoration:none;color:#333}
	.fd-pr-type:hover{border-color:#2f7fd4}
	.fd-pr-type b{display:block;margin-bottom:4px;color:#2067b0}
	.fd-pr-type span{color:#666;font-size:12px;line-height:1.35}
	.fd-pr-table{border-collapse:collapse;width:100%;background:#fff}
	.fd-pr-table th,.fd-pr-table td{border:1px solid #d5dde0;padding:8px 10px;text-align:left;vertical-align:top}
	.fd-pr-table th{background:#eef2f4;font-weight:600}
	.fd-pr-off{color:#999}
	.fd-pr-hint{color:#666;font-size:12px;margin:4px 0 0;line-height:1.4}
	.fd-pr-box > .fd-pr-hint{margin-left:248px}
	.fd-pr-more .fd-pr-grid{margin-top:4px}
	.fd-pr-box{border:1px solid #d5dde0;border-radius:6px;background:#fff;padding:14px 16px;margin:0 0 14px;max-width:900px}
	.fd-pr-box h3{margin:0 0 10px;font-size:14px}
	.fd-pr-row{display:grid;grid-template-columns:230px minmax(0,1fr);gap:4px 18px;align-items:start;margin:0 0 14px}
	.fd-pr-row > *{grid-column:2;min-width:0}
	.fd-pr-row > label.t{grid-column:1;grid-row:1;min-height:29px;display:flex;align-items:center;justify-content:flex-end;text-align:right;font-weight:600;line-height:1.25}
	.fd-pr-row > label:not(.t){min-height:29px;display:flex;align-items:center;gap:7px}
	.fd-pr-row > label:not(.t) input{margin:0}
	.fd-pr-row > input[type=text],.fd-pr-row > select{justify-self:start;max-width:100%}
	.fd-pr-line .adm-input-wrap{display:inline-block;position:relative;flex:none}
	.fd-pr-grid{display:grid;grid-template-columns:230px 1fr;gap:14px 18px;align-items:start}
	.fd-pr-grid .l{min-height:29px;display:flex;align-items:center;justify-content:flex-end;color:#333;font-weight:600;text-align:right;line-height:1.25}
	.fd-pr-line{display:flex;align-items:center;gap:7px;flex-wrap:wrap;min-height:29px}
	.fd-pr-box input[type=text],.fd-pr-box select{vertical-align:middle}
	.fd-pr-n{width:56px!important;text-align:right}
	.fd-pr-n--wide{width:96px!important}
	.fd-pr-opts label{display:flex;align-items:center;gap:7px;margin:0 0 8px;min-height:29px}
	.fd-pr-opts input[type=radio]{margin:0}
	.fd-pr-opts label:last-child{margin-bottom:0}
	.fd-pr-tier{margin:0 0 8px}
	.fd-pr-more{margin-top:16px;border-top:1px solid #e3e8ea;padding-top:12px}
	.fd-pr-more summary{cursor:pointer;color:#2067b0;margin-bottom:12px}
	.fd-pr-sum{font-size:14px;padding:10px 14px;background:#f1f8e9;border:1px solid #c5e1a5;border-radius:6px;max-width:870px;margin:0 0 14px}
	.fd-pr-num{text-align:right!important;white-space:nowrap}
	.fd-pr-pick{position:relative;max-width:560px}
	.fd-pr-pick-list{display:none;position:absolute;left:0;right:0;z-index:900;background:#fff;border:1px solid #b9c6cb;border-radius:0 0 6px 6px;box-shadow:0 6px 16px rgba(0,0,0,.16);max-height:320px;overflow:auto}
	.fd-pr-pick-list div{padding:7px 10px;cursor:pointer;border-bottom:1px solid #eef2f4;line-height:1.3}
	.fd-pr-pick-list div:hover{background:#eaf3f9}
	.fd-pr-pick-list small{color:#7b898e;display:block}
	.fd-pr-pick-list .none{color:#7b898e;cursor:default}
	.fd-pr-chips{margin-top:8px}
	.fd-pr-chip{display:inline-block;background:#eaf3f9;border:1px solid #c5dcea;border-radius:12px;padding:3px 6px 3px 10px;margin:0 6px 6px 0;font-size:13px}
	.fd-pr-chip i,.fd-pr-x{font-style:normal;cursor:pointer;color:#7b898e;margin-left:6px;padding:0 4px}
	.fd-pr-chip i:hover,.fd-pr-x:hover{color:#b3281a}
	.fd-pr-steps{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 14px;max-width:900px}
	.fd-pr-steps a{display:flex;align-items:center;gap:7px;padding:6px 12px;border:1px solid #c5ced3;border-radius:16px;background:#fff;color:#6b7880;text-decoration:none;font-size:13px}
	.fd-pr-steps a b{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:#e3e8ea;color:#4a565c;font-size:12px}
	.fd-pr-steps a.on{border-color:#2067b0;color:#2067b0;font-weight:600}
	.fd-pr-steps a.on b{background:#2067b0;color:#fff}
	.fd-pr-steps a.done{color:#2067b0}
	.fd-pr-steps a.done b{background:#c8e6c9;color:#1b5e20}
	.fd-pr-steps a.todo{pointer-events:none}
	.fd-pr-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
	.fd-pr-actions .fd-pr-nav,.fd-pr-actions .fd-pr-final{display:inline-flex;gap:8px}
	form:not([data-wizard]) .fd-pr-nav,form:not([data-wizard]) .fd-pr-all{display:none}
	form[data-wizard] .fd-pr-final{display:none}
	form[data-wizard].last .fd-pr-final{display:inline-flex}
	form[data-wizard].last .fd-pr-next,form[data-wizard].first .fd-pr-back{display:none}
	.fd-pr-err{color:#b3281a}
	.fd-pr-warn{font-size:13px;padding:10px 14px;background:#fff8e1;border:1px solid #ffd54f;border-radius:6px;max-width:870px;margin:0 0 14px;line-height:1.5}
</style>
<?php if ($mode !== 'edit'): ?>
	<?php
	$examples = [
		'nm' => 'Три по цене двух. Каждая четвёртая штука за 1 ₽. Самый дешёвый из трёх — бесплатно.',
		'set' => 'Толстовка + брюки — скидка 45% на пару. Лишний товар без пары идёт по обычной цене.',
		'bxgy' => 'За каждые два товара из раздела на сумму от 7 000 ₽ — товар из другого раздела в подарок.',
		'tiers' => 'От 2 штук — 5%, от 5 штук — 10%, от 10 штук — 15%.',
		'fixed' => 'Любые три товара из раздела за 3 000 ₽. Всё по 100.',
	];
	?>
	<?php if ($canEdit): ?>
		<p><b>Новая акция</b> — выберите, как она устроена:</p>
		<div class="fd-pr-types">
			<?php foreach (Store::TYPE_NAMES as $type => $name): ?>
				<a class="fd-pr-type" href="<?= $e($url(['mode' => 'edit', 'type' => $type])) ?>"><b><?= $e($name) ?></b><span><?= $e($examples[$type]) ?></span></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php $list = Store::all(); $report = Report::build($reportSite, $days); ?>
	<?php if (!$list): ?>
		<p class="fd-pr-hint">Акций пока нет. Акция действует как обычное правило корзины: у неё есть приоритет, период, группы покупателей и купон.</p>
	<?php else: ?>
		<form method="get" action="<?= $e($page) ?>" style="margin:0 0 10px">
			<input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
			Заказы за
			<select name="days" onchange="this.form.submit()"><?php foreach ([7 => '7 дней', 30 => '30 дней', 90 => '90 дней', 365 => 'год'] as $d => $dn): ?><option value="<?= $d ?>"<?= $d === $days ? ' selected' : '' ?>><?= $dn ?></option><?php endforeach; ?></select>
			<?php if (count($sites) > 1): ?><select name="rsite" onchange="this.form.submit()"><?php foreach ($sites as $lid => $sname): ?><option value="<?= $e($lid) ?>"<?= $lid === $reportSite ? ' selected' : '' ?>><?= $e($sname) ?></option><?php endforeach; ?></select><?php endif; ?>
			— всего <?= (int)$report['all']['orders'] ?>, средний чек <?= $money($report['all']['avg']) ?> ₽.
			<a href="<?= $e($url(['csv' => 'Y', 'days' => $days, 'rsite' => $reportSite, 'sessid' => bitrix_sessid()])) ?>">Скачать CSV</a>
			· <a href="/bitrix/admin/foliadesign_promo_stats.php?lang=<?= LANGUAGE_ID ?>">Подробная статистика</a>
		</form>
		<table class="fd-pr-table">
			<tr><th style="width:18%">Акция</th><th style="width:30%">Условия</th><th>Период</th><th>Состояние</th><th class="fd-pr-num">Заказов</th><th class="fd-pr-num">Сумма скидок</th><th class="fd-pr-num">Средний чек</th><?php if ($canEdit): ?><th></th><?php endif; ?></tr>
			<?php foreach ($list as $p): $cfg = $p['CONFIG']; ?>
				<tr<?= $p['ACTIVE'] ? '' : ' class="fd-pr-off"' ?>>
					<td><a href="<?= $e($url(['mode' => 'edit', 'id' => $p['ID']])) ?>"><b><?= $e($p['NAME']) ?></b></a>
						<?php if (count($sites) > 1): ?><div class="fd-pr-hint"><?= $e($sites[$p['SITE_ID']] ?? $p['SITE_ID']) ?></div><?php endif; ?></td>
					<td><?= $e($describe($cfg)) ?><?php if ($cfg['coupon'] !== ''): ?><div class="fd-pr-hint">по купону <?= $e($cfg['coupon']) ?></div><?php endif; ?></td>
					<td><?php $d = static fn(string $v) => preg_replace('~\s00:00(:00)?$~', '', $v); ?><?= $e($cfg['date_from'] !== '' || $cfg['date_to'] !== '' ? ($cfg['date_from'] !== '' ? 'с ' . $d($cfg['date_from']) : '') . ($cfg['date_to'] !== '' ? ' по ' . $d($cfg['date_to']) : '') : 'без срока') ?></td>
					<td><?= $p['ACTIVE'] ? 'включена' : 'выключена' ?></td>
					<?php $r = $report['promos'][$p['ID']] ?? null; ?>
					<td class="fd-pr-num"><?= $r ? (int)$r['orders'] : '—' ?></td>
					<td class="fd-pr-num"><?= $r && $r['orders'] ? $money($r['discount']) : '—' ?></td>
					<td class="fd-pr-num"><?= $r && $r['orders'] ? $money($r['avg']) : '—' ?></td>
					<?php if ($canEdit): ?>
						<td style="white-space:nowrap">
							<form method="post" action="<?= $e($url(['id' => $p['ID']])) ?>" style="display:inline"><?= bitrix_sessid_post() ?>
								<button type="submit" name="do" value="toggle" class="adm-btn"><?= $p['ACTIVE'] ? 'Выключить' : 'Включить' ?></button>
								<button type="submit" name="do" value="delete" class="adm-btn" onclick="return confirm('Удалить акцию? Скидки в оформленных заказах не изменятся.')">Удалить</button>
							</form>
						</td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
		</table>
		<p class="fd-pr-hint">Заказы и скидки — по записям магазина о сработавших правилах корзины, без отменённых заказов. Средний чек — без доставки.
			Что видит покупатель на витрине, настраивается в <a href="/bitrix/admin/settings.php?lang=<?= LANGUAGE_ID ?>&amp;mid=foliadesign.promo">настройках модуля</a>.</p>
	<?php endif; ?>
<?php else: ?>
	<?php
	$type = $promo ? $promo['CONFIG']['type'] : (isset(Store::TYPE_NAMES[(string)$request->get('type')]) ? (string)$request->get('type') : 'nm');
	$cfg = $promo ? $promo['CONFIG'] : Store::blank($type);
	$name = $promo['NAME'] ?? '';
	$active = $promo ? $promo['ACTIVE'] : true;
	$siteId = $promo['SITE_ID'] ?? (string)array_key_first($sites);
	$isNew = !$promo || !$promo['ID'];
	$dis = $canEdit ? '' : ' disabled';
	$two = in_array($type, ['set', 'bxgy'], true);
	$labelA = ['nm' => 'Товары акции', 'set' => 'Первая группа комплекта', 'bxgy' => 'Что покупатель получает', 'tiers' => 'Товары акции', 'fixed' => 'Товары акции'][$type];
	$labelB = ['set' => 'Вторая группа комплекта', 'bxgy' => 'Что нужно купить'][$type] ?? '';
	$productNames = $productNames(array_merge($cfg['groups']['a']['products'], $cfg['groups']['b']['products'], array_keys($testItems)));
	$groupForm = static function (string $key, string $label, array $g) use ($e, $sectionOptions, $propOptions, $dis, $productNames): void { ?>
		<div class="fd-pr-box">
			<h3><?= $e($label) ?></h3>
			<div class="fd-pr-row"><label><input type="checkbox" name="cfg[groups][<?= $key ?>][all]" value="1"<?= !empty($g['all']) ? ' checked' : '' ?><?= $dis ?>> Все товары каталога</label></div>
			<div class="fd-pr-row"><label class="t">Разделы каталога</label>
				<select name="cfg[groups][<?= $key ?>][sections][]" multiple size="8" style="min-width:360px"<?= $dis ?>>
					<?php foreach ($sectionOptions as $sid => $sname): ?><option value="<?= $sid ?>"<?= in_array($sid, $g['sections'], true) ? ' selected' : '' ?>><?= $e($sname) ?></option><?php endforeach; ?>
				</select>
				<p class="fd-pr-hint">Вместе с подразделами. Несколько разделов — с клавишей Ctrl (⌘ на Mac).</p></div>
			<div class="fd-pr-row"><label class="t">Отдельные товары</label>
				<div class="fd-pr-pick" data-mode="chips">
					<input type="hidden" name="cfg[groups][<?= $key ?>][products]" value="<?= $e(implode(',', $g['products'])) ?>">
					<input type="text" class="fd-pr-pick-input" autocomplete="off" size="60" placeholder="Начните вводить название или артикул"<?= $dis ?>>
					<div class="fd-pr-pick-list"></div>
					<div class="fd-pr-chips"><?php foreach ($g['products'] as $pid): ?><span class="fd-pr-chip" data-id="<?= (int)$pid ?>"><?= $e($productNames[$pid] ?? 'Товар удалён') ?><?php if ($dis === ''): ?><i title="Убрать">×</i><?php endif; ?></span><?php endforeach; ?></div>
				</div>
				<p class="fd-pr-hint">Товар с торговыми предложениями участвует целиком — со всеми размерами и цветами.</p></div>
			<div class="fd-pr-row"><label class="t">Значение свойства</label>
				<div class="fd-pr-line"><select name="cfg[groups][<?= $key ?>][prop]"<?= $dis ?>><option value="">— не выбрано —</option>
					<?php foreach ($propOptions as $code => $pname): ?><option value="<?= $e($code) ?>"<?= $g['prop'] === $code ? ' selected' : '' ?>><?= $e($pname) ?></option><?php endforeach; ?>
				</select>
				<span>=</span><input type="text" name="cfg[groups][<?= $key ?>][prop_values]" value="<?= $e(implode(', ', $g['prop_values'])) ?>" size="40" placeholder="значения через запятую"<?= $dis ?>></div>
				<p class="fd-pr-hint">Например, бренд или коллекция. Товар подходит, если у него есть любое из значений.</p></div>
			<p class="fd-pr-hint">Товар входит в группу, если выполнено хотя бы одно из условий.</p>
		</div>
	<?php };
	$num = static fn($v) => rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
	/** Чем покупатель вознаграждается: бесплатно, процент или цена. $free — показывать ли вариант «бесплатно». */
	$rewardForm = static function (array $cfg, string $priceLabel, bool $free = true) use ($e, $dis, $num): void {
		$kind = $cfg['price'] !== null ? 'price' : ($free && $cfg['percent'] >= 100 ? 'free' : 'percent'); ?>
		<div class="fd-pr-opts">
			<?php if ($free): ?><label><input type="radio" name="cfg[reward]" value="free"<?= $kind === 'free' ? ' checked' : '' ?><?= $dis ?>> бесплатно</label><?php endif; ?>
			<label><input type="radio" name="cfg[reward]" value="percent"<?= $kind === 'percent' ? ' checked' : '' ?><?= $dis ?>> со скидкой
				<input type="text" class="fd-pr-n" name="cfg[percent]" value="<?= $e($kind === 'percent' ? $num($cfg['percent']) : '') ?>" placeholder="50"<?= $dis ?>> %</label>
			<label><input type="radio" name="cfg[reward]" value="price"<?= $kind === 'price' ? ' checked' : '' ?><?= $dis ?>> <?= $e($priceLabel) ?>
				<input type="text" class="fd-pr-n fd-pr-n--wide" name="cfg[price]" value="<?= $e($kind === 'price' ? $num($cfg['price']) : '') ?>" placeholder="100"<?= $dis ?>> ₽</label>
		</div>
	<?php };
	?>
	<p><a href="<?= $e($url()) ?>">← Все акции</a></p>
	<?php if (!$isNew || $preview): ?><div class="fd-pr-sum"><b>Как это работает:</b> <?= $e($describe($cfg)) ?>.<?= $preview ? ' <span class="fd-pr-hint">Акция ещё не сохранена.</span>' : '' ?></div><?php endif; ?>
	<?php if (!$isNew && !$preview && ($overlaps = Report::overlaps($promo['ID']))): ?>
		<div class="fd-pr-warn"><b>На эти же товары действуют другие включённые акции:</b>
			<?php foreach ($overlaps as $o): ?><a href="<?= $e($url(['mode' => 'edit', 'id' => $o['ID']])) ?>"><?= $e($o['NAME']) ?></a> (приоритет <?= (int)$o['CONFIG']['priority'] ?>)<?= $o === end($overlaps) ? '.' : ', ' ?><?php endforeach; ?>
			Скидки сложатся по порядку приоритетов. Чтобы товар получал только одну, включите у акций «Не считать товары, которые уже получили скидку» или «После этой акции другие правила корзины не применять».</div>
	<?php endif; ?>
	<?php $wizard = $isNew && !$preview && !$errors && $canEdit; ?>
	<form method="post" name="fd_promo_form" action="<?= $e($url(['mode' => 'edit', 'id' => $promo['ID'] ?? 0])) ?>"<?= $wizard ? ' data-wizard="1"' : '' ?>>
		<?php if ($wizard): ?>
			<div class="fd-pr-steps" id="fd-pr-steps"></div>
		<?php endif; ?>
		<?= bitrix_sessid_post() ?>
		<input type="hidden" name="cfg[type]" value="<?= $e($type) ?>">
		<div class="fd-pr-box">
			<h3><?= $e(Store::TYPE_NAMES[$type]) ?></h3>
			<div class="fd-pr-row"><label class="t">Название акции</label>
				<input type="text" name="name" value="<?= $e($name) ?>" size="60" maxlength="200" placeholder="Например: Три футболки по цене двух"<?= $dis ?>>
				<p class="fd-pr-hint">Покупатель видит название в корзине и в заказе рядом со скидкой.</p></div>
			<div class="fd-pr-row"><label><input type="checkbox" name="active" value="Y"<?= $active ? ' checked' : '' ?><?= $dis ?>> Акция включена</label></div>
			<?php if (count($sites) > 1): ?>
				<div class="fd-pr-row"><label class="t">Сайт</label><select name="site"<?= $dis ?>><?php foreach ($sites as $lid => $sname): ?><option value="<?= $e($lid) ?>"<?= $lid === $siteId ? ' selected' : '' ?>><?= $e($sname) ?></option><?php endforeach; ?></select></div>
			<?php else: ?><input type="hidden" name="site" value="<?= $e($siteId) ?>"><?php endif; ?>
		</div>

		<?php if ($type === 'bxgy'): $groupForm('b', $labelB, $cfg['groups']['b']); endif; ?>
		<?php $groupForm('a', $labelA, $cfg['groups']['a']); ?>
		<?php if ($type === 'set'): $groupForm('b', $labelB, $cfg['groups']['b']); endif; ?>

		<div class="fd-pr-box">
			<h3>Условия акции</h3>
			<div class="fd-pr-grid">
			<?php if ($type === 'nm'): ?>
				<div class="l">По обычной цене</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[n]" value="<?= (int)$cfg['n'] ?>"<?= $dis ?>> шт.</div></div>
				<div class="l">По акции</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[m]" value="<?= (int)$cfg['m'] ?>"<?= $dis ?>> шт.</div>
					<p class="fd-pr-hint">«Три по цене двух» — 2 шт. по обычной цене и 1 шт. по акции.</p></div>
				<div class="l">Товар по акции покупатель получает</div>
				<div><?php $rewardForm($cfg, 'по цене'); ?></div>
			<?php elseif ($type === 'set'): ?>
				<div class="l">Из первой группы</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[parts][a]" value="<?= (int)$cfg['parts']['a'] ?>"<?= $dis ?>> шт.</div></div>
				<div class="l">Из второй группы</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[parts][b]" value="<?= (int)$cfg['parts']['b'] ?>"<?= $dis ?>> шт.</div></div>
				<div class="l">Комплект покупатель получает</div>
				<div><?php $rewardForm($cfg, 'весь комплект за', false); ?>
					<p class="fd-pr-hint">Скидку получают только товары, собранные в комплект. Лишний товар без пары идёт по обычной цене.</p></div>
			<?php elseif ($type === 'bxgy'): ?>
				<div class="l">Нужно купить</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[n]" value="<?= (int)$cfg['n'] ?>"<?= $dis ?>> шт.</div></div>
				<div class="l">На сумму не меньше</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n fd-pr-n--wide" name="cfg[min_sum]" value="<?= $e($cfg['min_sum'] > 0 ? $num($cfg['min_sum']) : '') ?>" placeholder="без порога"<?= $dis ?>> ₽</div></div>
				<div class="l">За это по акции</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[m]" value="<?= (int)$cfg['m'] ?>"<?= $dis ?>> шт.</div>
					<p class="fd-pr-hint">Товар по акции покупатель кладёт в корзину сам — скидка включится автоматически.</p></div>
				<div class="l">Товар по акции покупатель получает</div>
				<div><?php $rewardForm($cfg, 'по цене'); ?></div>
			<?php elseif ($type === 'tiers'): ?>
				<div class="l">Ступени скидки</div>
				<div>
					<?php $tiers = array_pad($cfg['tiers'], 5, ['qty' => '', 'percent' => '']); ?>
					<?php foreach (array_slice($tiers, 0, 5) as $i => $t): ?>
						<div class="fd-pr-line fd-pr-tier"><span>от</span><input type="text" class="fd-pr-n" name="cfg[tiers][<?= $i ?>][qty]" value="<?= $e($t['qty']) ?>"<?= $dis ?>><span>шт. — скидка</span>
							<input type="text" class="fd-pr-n" name="cfg[tiers][<?= $i ?>][percent]" value="<?= $e($t['percent'] === '' ? '' : $num($t['percent'])) ?>"<?= $dis ?>> %</div>
					<?php endforeach; ?>
					<p class="fd-pr-hint">Считаются все товары акции в корзине вместе, скидку получает каждый. Пустые строки пропускаются.</p></div>
			<?php elseif ($type === 'fixed'): ?>
				<div class="l">Товаров в наборе</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[n]" value="<?= (int)$cfg['n'] ?>"<?= $dis ?>> шт.</div></div>
				<div class="l">Цена за весь набор</div>
				<div><div class="fd-pr-line"><input type="text" class="fd-pr-n fd-pr-n--wide" name="cfg[price]" value="<?= $e($cfg['price'] > 0 ? $num($cfg['price']) : '') ?>"<?= $dis ?>> ₽</div>
					<p class="fd-pr-hint">«Всё по 100» — 1 шт. в наборе за 100 ₽. Если набор и так дешевле, цена не меняется.</p></div>
			<?php endif; ?>
			</div>
			<details class="fd-pr-more"<?= $cfg['pick'] !== 'cheap' || $cfg['count'] !== 'units' || $cfg['max_times'] > 0 ? ' open' : '' ?>>
				<summary>Дополнительные условия</summary>
				<div class="fd-pr-grid">
					<?php if (in_array($type, ['nm', 'bxgy'], true)): ?>
						<div class="l">По акции идут</div>
						<div><select name="cfg[pick]"<?= $dis ?>><option value="cheap"<?= $cfg['pick'] === 'cheap' ? ' selected' : '' ?>>самые дешёвые товары</option><option value="expensive"<?= $cfg['pick'] === 'expensive' ? ' selected' : '' ?>>самые дорогие товары</option></select></div>
					<?php endif; ?>
					<div class="l">Считать</div>
					<div><select name="cfg[count]"<?= $dis ?>><option value="units"<?= $cfg['count'] === 'units' ? ' selected' : '' ?>>штуки: 3 штуки одного товара — это три</option><option value="rows"<?= $cfg['count'] === 'rows' ? ' selected' : '' ?>>строки корзины: 3 штуки одного товара — это одна</option></select></div>
					<?php if ($type !== 'tiers'): ?>
						<div class="l">В одном заказе акция срабатывает</div>
						<div><div class="fd-pr-line"><input type="text" class="fd-pr-n" name="cfg[max_times]" value="<?= (int)$cfg['max_times'] ?: '' ?>" placeholder="∞"<?= $dis ?>> раз</div>
							<p class="fd-pr-hint">Пусто — сколько угодно раз.</p></div>
					<?php endif; ?>
				</div>
			</details>
		</div>

		<div class="fd-pr-box">
			<h3>Когда и для кого</h3>
			<div class="fd-pr-row"><label class="t">Период действия</label>
				<div class="fd-pr-line"><span>с</span><?= CalendarDate('cfg[date_from]', $cfg['date_from'], 'fd_promo_form', 20, $dis) ?><span>по</span><?= CalendarDate('cfg[date_to]', $cfg['date_to'], 'fd_promo_form', 20, $dis) ?></div>
				<p class="fd-pr-hint">Пустые поля — без срока.</p></div>
			<div class="fd-pr-row"><label class="t">Группы покупателей</label>
				<select name="cfg[groups_users][]" multiple size="5" style="min-width:360px"<?= $dis ?>>
					<?php foreach ($userGroups as $gid => $gname): ?><option value="<?= $gid ?>"<?= in_array($gid, $cfg['groups_users'], true) ? ' selected' : '' ?>><?= $e($gname) ?></option><?php endforeach; ?>
				</select></div>
			<div class="fd-pr-row"><label class="t">Купон</label>
				<input type="text" name="cfg[coupon]" value="<?= $e($cfg['coupon']) ?>" size="30" maxlength="32" placeholder="без купона"<?= $dis ?>>
				<p class="fd-pr-hint">Если указан, акция действует только для покупателей, которые ввели этот купон. Латинские буквы, цифры, дефис; от 3 знаков.</p></div>
		</div>

		<div class="fd-pr-box">
			<h3>Вместе с другими скидками</h3>
			<div class="fd-pr-row"><label><input type="checkbox" name="cfg[skip_discounted]" value="1"<?= $cfg['skip_discounted'] ? ' checked' : '' ?><?= $dis ?>> Не считать товары, которые уже получили скидку по другому правилу корзины</label></div>
			<div class="fd-pr-row"><label><input type="checkbox" name="cfg[last]" value="1"<?= $cfg['last'] ? ' checked' : '' ?><?= $dis ?>> После этой акции другие правила корзины не применять</label></div>
			<div class="fd-pr-row"><label class="t">Приоритет</label>
				<input type="text" name="cfg[priority]" value="<?= (int)$cfg['priority'] ?>" size="6"<?= $dis ?>>
				<p class="fd-pr-hint">Правила корзины применяются от большего приоритета к меньшему. У акций и обычных правил магазина приоритеты общие.</p></div>
			<div class="fd-pr-row"><label class="t">Товар со скидкой 100%</label>
				<select name="cfg[zero]"<?= $dis ?>>
					<option value="zero"<?= $cfg['zero'] === 'zero' ? ' selected' : '' ?>>цена 0 ₽</option>
					<option value="one"<?= $cfg['zero'] === 'one' ? ' selected' : '' ?>>цена 1 ₽</option>
					<option value="spread"<?= $cfg['zero'] === 'spread' ? ' selected' : '' ?>>разделить скидку по всем товарам акции</option>
				</select>
				<p class="fd-pr-hint">Строка с нулевой ценой может не пройти в кассовый чек или обмен с 1С — тогда выберите 1 ₽ или распределение.</p></div>
		</div>

		<?php if ($canEdit): ?>
			<div class="fd-pr-actions">
				<input type="hidden" name="do" value="save">
				<span class="fd-pr-nav"><input type="button" class="adm-btn fd-pr-back" value="← Назад"><input type="button" class="adm-btn-save fd-pr-next" value="Далее →"></span>
				<span class="fd-pr-final">
					<input type="submit" value="<?= $isNew ? 'Создать акцию' : 'Сохранить' ?>" class="adm-btn-save">
					<input type="submit" value="Показать, как это работает" class="adm-btn" onclick="this.form.elements['do'].value='preview'">
				</span>
				<a href="#" class="fd-pr-all">Показать все поля сразу</a>
				<span class="fd-pr-err"></span>
			</div>
		<?php endif; ?>
	</form>

	<?php if (!$isNew): ?>
		<div id="fd-pr-testarea" style="max-width:920px">
		<h2 style="margin-top:26px">Пробная корзина</h2>
		<p class="fd-pr-hint" style="max-width:900px">Заказ считается теми же правилами, что на витрине, включая остальные скидки магазина, и нигде не сохраняется.
			<?= $promo['ACTIVE'] ? '' : '<b>Акция выключена — в расчёте она не участвует.</b>' ?>
			<?= $cfg['coupon'] !== '' ? 'Купон ' . $e($cfg['coupon']) . ' в расчёте применён.' : '' ?>
			<?= array_intersect($cfg['groups_users'], array_map('intval', $USER->GetUserGroupArray())) ? '' : '<b>Вы не входите в группы покупателей акции — для вас она не сработает.</b>' ?></p>
		<form method="post" action="<?= $e($url(['mode' => 'edit', 'id' => $promo['ID']])) ?>#fd-pr-test" id="fd-pr-test">
			<?= bitrix_sessid_post() ?><input type="hidden" name="do" value="test">
			<div class="fd-pr-pick" data-mode="rows" style="max-width:620px">
				<input type="text" class="fd-pr-pick-input" autocomplete="off" size="60" placeholder="Добавьте товар: начните вводить название или артикул">
				<div class="fd-pr-pick-list"></div>
				<table class="fd-pr-table fd-pr-rows" style="margin-top:8px<?= $testItems ? '' : ';display:none' ?>">
					<tr><th>Товар</th><th>Количество</th><th></th></tr>
					<?php foreach ($testItems as $pid => $qty): ?>
						<tr data-id="<?= (int)$pid ?>"><td><?= $e($productNames[$pid] ?? 'Товар ' . $pid) ?><input type="hidden" name="test_id[]" value="<?= (int)$pid ?>"></td>
							<td><input type="text" name="test_qty[]" value="<?= $e(rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.')) ?>" size="5"></td><td><i class="fd-pr-x" title="Убрать">×</i></td></tr>
					<?php endforeach; ?>
				</table>
			</div>
			<p class="fd-pr-hint">У товара с торговыми предложениями в расчёт берётся первое доступное предложение.</p>
			<p><input type="submit" value="Посчитать" class="adm-btn"></p>
		</form>
		<?php if ($test): ?>
			<?php foreach ($test['errors'] as $err): CAdminMessage::ShowMessage(['MESSAGE' => htmlspecialcharsbx($err), 'TYPE' => 'ERROR']); endforeach; ?>
			<?php if ($test['rows']): ?>
				<table class="fd-pr-table" style="max-width:900px">
					<tr><th>Товар</th><th class="fd-pr-num">Кол-во</th><th class="fd-pr-num">Цена</th><th class="fd-pr-num">Цена со скидкой</th><th class="fd-pr-num">Скидка</th><th class="fd-pr-num">Сумма</th></tr>
					<?php foreach ($test['rows'] as $r): ?>
						<tr><td><?= $e($r['name']) ?> <span class="fd-pr-hint">[<?= (int)$r['id'] ?>]</span><?php if (isset($test['margin'][$r['id']])): ?><div class="fd-pr-hint">Защита маржи: скидка ограничена, минимум <?= $money($test['margin'][$r['id']]) ?></div><?php endif; ?></td><td class="fd-pr-num"><?= $e(rtrim(rtrim(number_format($r['qty'], 3, ',', ''), '0'), ',')) ?></td>
							<td class="fd-pr-num"><?= $money($r['base']) ?></td><td class="fd-pr-num"><?= $money($r['price']) ?></td>
							<td class="fd-pr-num"><?= $r['discount'] > 0 ? '−' . $money($r['discount']) : '—' ?></td><td class="fd-pr-num"><?= $money($r['sum']) ?></td></tr>
					<?php endforeach; ?>
					<tr><th colspan="4">Итого без доставки</th><th class="fd-pr-num"><?= $test['base'] > $test['total'] ? '−' . $money($test['base'] - $test['total']) : '—' ?></th><th class="fd-pr-num"><?= $money($test['total']) ?></th></tr>
				</table>
				<p class="fd-pr-hint">Сработавшие правила корзины: <?= $test['rules'] ? $e(implode('; ', $test['rules'])) : 'ни одного' ?>.</p>
				<?php if (\Foliadesign\Promo\Margin::enabled()): ?><p class="fd-pr-hint">Защита маржи включена (Настройки модуля → «Защита маржи»): скидка акции не опускает цену ниже минимальной.</p><?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>
		</div>
	<?php endif; ?>
<?php endif; ?>
<script>
// Мастер новой акции: блоки формы по шагам. Поля те же — без JavaScript форма видна целиком.
(function () {
	var form = document.querySelector('form[data-wizard]');
	if (!form) { return; }
	var boxes = Array.prototype.slice.call(form.querySelectorAll(':scope > .fd-pr-box'));
	var title = function (b) { var h = b.querySelector('h3'); return h ? h.textContent.trim() : ''; };
	var steps = [
		{ name: 'Название', boxes: boxes.slice(0, 1) },
		{ name: 'Товары', boxes: boxes.filter(function (b) { return b.querySelector('.fd-pr-pick'); }) },
		{ name: 'Условия', boxes: boxes.filter(function (b) { return title(b) === 'Условия акции'; }) },
		{ name: 'Когда и для кого', boxes: boxes.filter(function (b) { return title(b) === 'Когда и для кого'; }) },
		{ name: 'Вместе с другими скидками', boxes: boxes.filter(function (b) { return title(b) === 'Вместе с другими скидками'; }) }
	].filter(function (s) { return s.boxes.length; });
	var bar = document.getElementById('fd-pr-steps'), err = form.querySelector('.fd-pr-err'), cur = 0, reached = 0;
	function filled(box) {
		if (box.querySelector('input[type=checkbox][name$="[all]"]:checked')) { return true; }
		var sel = box.querySelector('select[name$="[sections][]"]');
		if (sel && sel.selectedOptions.length) { return true; }
		var prod = box.querySelector('input[type=hidden][name$="[products]"]');
		if (prod && prod.value) { return true; }
		var prop = box.querySelector('select[name$="[prop]"]'), vals = box.querySelector('input[name$="[prop_values]"]');
		return !!(prop && prop.value && vals && vals.value.trim());
	}
	function check(i) {
		if (i === 0 && !form.elements['name'].value.trim()) { return 'Укажите название акции.'; }
		if (steps[i].name === 'Товары') {
			for (var k = 0; k < steps[i].boxes.length; k++) {
				if (!filled(steps[i].boxes[k])) { return 'Выберите товары в блоке «' + title(steps[i].boxes[k]) + '»: разделы, отдельные товары или значение свойства.'; }
			}
		}
		return '';
	}
	function show(i) {
		cur = i; reached = Math.max(reached, i); err.textContent = '';
		boxes.forEach(function (b) { b.style.display = 'none'; });
		steps[i].boxes.forEach(function (b) { b.style.display = ''; });
		form.classList.toggle('first', i === 0);
		form.classList.toggle('last', i === steps.length - 1);
		bar.textContent = '';
		steps.forEach(function (s, k) {
			var a = document.createElement('a'), n = document.createElement('b');
			a.href = '#'; n.textContent = k + 1; a.appendChild(n); a.appendChild(document.createTextNode(s.name));
			a.className = k === i ? 'on' : (k <= reached ? 'done' : 'todo');
			a.onclick = function (ev) { ev.preventDefault(); if (k <= reached) { show(k); } };
			bar.appendChild(a);
		});
		window.scrollTo({ top: Math.max(0, bar.getBoundingClientRect().top + window.pageYOffset - 80) });
	}
	form.querySelector('.fd-pr-next').onclick = function () { var m = check(cur); if (m) { err.textContent = m; return; } show(cur + 1); };
	form.querySelector('.fd-pr-back').onclick = function () { show(cur - 1); };
	form.querySelector('.fd-pr-all').onclick = function (ev) {
		ev.preventDefault(); form.removeAttribute('data-wizard'); bar.remove(); err.textContent = '';
		boxes.forEach(function (b) { b.style.display = ''; });
	};
	// Enter в поле не отправляет форму, пока не дошли до последнего шага
	form.addEventListener('keydown', function (ev) {
		if (ev.key === 'Enter' && form.hasAttribute('data-wizard') && !form.classList.contains('last') && ev.target.tagName === 'INPUT') { ev.preventDefault(); }
	});
	show(0);
})();
</script>
<script>
// Выбор товаров поиском по названию или артикулу. Режим chips — список товаров группы, rows — строки пробной корзины.
(function () {
	var endpoint = <?= CUtil::PhpToJSObject($url(['ajax' => 'products', 'sessid' => bitrix_sessid()])) ?>;
	Array.prototype.forEach.call(document.querySelectorAll('.fd-pr-pick'), function (box) {
		var input = box.querySelector('.fd-pr-pick-input'), list = box.querySelector('.fd-pr-pick-list'), timer = null, seq = 0;
		var rowsMode = box.getAttribute('data-mode') === 'rows';
		var hidden = box.querySelector('input[type=hidden][name^="cfg"]'), chips = box.querySelector('.fd-pr-chips'), table = box.querySelector('.fd-pr-rows');
		function ids() { return hidden.value ? hidden.value.split(',') : []; }
		function bindChip(chip) {
			var x = chip.querySelector('i');
			if (x) { x.onclick = function () { hidden.value = ids().filter(function (v) { return v !== chip.getAttribute('data-id'); }).join(','); chip.remove(); }; }
		}
		function bindRow(tr) {
			tr.querySelector('.fd-pr-x').onclick = function () { tr.remove(); if (table.rows.length < 2) { table.style.display = 'none'; } };
		}
		function add(item) {
			var id = String(item.id);
			if (rowsMode) {
				var old = table.querySelector('tr[data-id="' + id + '"]');
				if (old) { var q = old.querySelector('input[name="test_qty[]"]'); q.value = (parseFloat(q.value) || 0) + 1; return; }
				var tr = table.insertRow(-1), name = tr.insertCell(-1), qty = tr.insertCell(-1), del = tr.insertCell(-1);
				tr.setAttribute('data-id', id);
				name.textContent = item.name;
				var h = document.createElement('input'); h.type = 'hidden'; h.name = 'test_id[]'; h.value = id; name.appendChild(h);
				var n = document.createElement('input'); n.type = 'text'; n.name = 'test_qty[]'; n.value = '1'; n.size = 5; qty.appendChild(n);
				var x = document.createElement('i'); x.className = 'fd-pr-x'; x.title = 'Убрать'; x.textContent = '×'; del.appendChild(x);
				table.style.display = ''; bindRow(tr); n.focus(); n.select();
				return;
			}
			if (ids().indexOf(id) >= 0) { return; }
			hidden.value = ids().concat([id]).join(',');
			var chip = document.createElement('span'), i = document.createElement('i');
			chip.className = 'fd-pr-chip'; chip.setAttribute('data-id', id); chip.textContent = item.name;
			i.title = 'Убрать'; i.textContent = '×'; chip.appendChild(i); chips.appendChild(chip); bindChip(chip);
		}
		if (chips) { Array.prototype.forEach.call(chips.querySelectorAll('.fd-pr-chip'), bindChip); }
		if (table) { Array.prototype.forEach.call(table.querySelectorAll('tr[data-id]'), bindRow); }
		function show(items) {
			list.textContent = '';
			if (!items.length) { var e = document.createElement('div'); e.className = 'none'; e.textContent = 'Ничего не найдено'; list.appendChild(e); }
			items.forEach(function (item) {
				var row = document.createElement('div'), small = document.createElement('small');
				row.textContent = item.name;
				small.textContent = (item.section ? item.section : 'без раздела') + (item.active ? '' : ' · не активен');
				row.appendChild(small);
				row.onmousedown = function (ev) { ev.preventDefault(); add(item); input.value = ''; list.style.display = 'none'; };
				list.appendChild(row);
			});
			list.style.display = 'block';
		}
		input.addEventListener('input', function () {
			clearTimeout(timer);
			var q = input.value.trim(), mine = ++seq;
			if (q.length < 2) { list.style.display = 'none'; return; }
			timer = setTimeout(function () {
				fetch(endpoint + '&q=' + encodeURIComponent(q), {credentials: 'same-origin'})
					.then(function (r) { return r.json(); }).then(function (items) { if (mine === seq) { show(items); } }).catch(function () { list.style.display = 'none'; });
			}, 250);
		});
		input.addEventListener('blur', function () { setTimeout(function () { list.style.display = 'none'; }, 150); });
		// Enter в поле поиска выбирает первую подсказку, а не отправляет форму
		input.addEventListener('keydown', function (ev) {
			if (ev.key !== 'Enter') { return; }
			ev.preventDefault();
			var first = list.querySelector('div:not(.none)');
			if (list.style.display === 'block' && first) { first.onmousedown(ev); }
		});
	});
})();
</script>
<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
