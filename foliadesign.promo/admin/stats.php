<?php
/** Маркетинг → Акции 2+1 и комплекты → Статистика. */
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

use Bitrix\Main\Loader;
use Foliadesign\Promo\Report;
use Foliadesign\Promo\Store;

if (!Loader::includeModule('foliadesign.promo') || !Loader::includeModule('sale'))
{
	require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
	ShowError('Нужны модули «Акции» и «Интернет-магазин».');
	require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
	return;
}
if ($APPLICATION->GetGroupRight('foliadesign.promo') < 'R')
{
	$APPLICATION->AuthForm('Доступ запрещён');
}

$e = static fn($s) => htmlspecialcharsbx((string)$s);
$money = static fn($v) => number_format((float)$v, 0, ',', ' ') . ' ₽';
$num = static fn($v, int $d = 0) => number_format((float)$v, $d, ',', ' ');
$pct = static fn($a, $b) => $b > 0 ? $num($a * 100 / $b, 1) . '%' : '—';
$day = static function (string $raw, string $default): string {
	$d = \DateTime::createFromFormat('Y-m-d', $raw);
	return $d ? $d->format('Y-m-d') : $default;
};
$presets = ['7' => '7 дней', '30' => '30 дней', '90' => '90 дней', '365' => 'год'];
$preset = (string)($_GET['p'] ?? '');
if (isset($presets[$preset]))
{
	$from = date('Y-m-d', strtotime('-' . ((int)$preset - 1) . ' days'));
	$to = date('Y-m-d');
}
else
{
	$from = $day((string)($_GET['from'] ?? ''), date('Y-m-d', strtotime('-29 days')));
	$to = $day((string)($_GET['to'] ?? ''), date('Y-m-d'));
	if ($from > $to) { [$from, $to] = [$to, $from]; }
	$preset = $from === date('Y-m-d', strtotime('-29 days')) && $to === date('Y-m-d') ? '30' : '';
}
$sites = [];
$res = \Bitrix\Main\SiteTable::getList(['select' => ['LID', 'NAME'], 'filter' => ['=ACTIVE' => 'Y'], 'order' => ['SORT' => 'ASC']]);
while ($s = $res->fetch()) { $sites[$s['LID']] = $s['NAME']; }
$siteId = isset($sites[(string)($_GET['site'] ?? '')]) ? (string)$_GET['site'] : (string)array_key_first($sites);

$st = Report::stats($siteId, $from, $to);
$withPromo = $st['orders']['promo'];
$without = $st['orders']['all'] - $withPromo;
$avgPromo = $withPromo ? $st['sum']['promo'] / $withPromo : 0;
$avgOther = $without ? $st['sum']['other'] / $without : 0;
$unitsPromo = $withPromo ? $st['units']['promo'] / $withPromo : 0;
$unitsOther = $without ? $st['units']['other'] / $without : 0;
$fmtDate = static fn(string $ymd) => date('d.m.Y', strtotime($ymd));
$base = '/bitrix/admin/foliadesign_promo_stats.php?lang=' . LANGUAGE_ID . (count($sites) > 1 ? '&site=' . urlencode($siteId) : '');

$APPLICATION->SetTitle('Акции: статистика');
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
\Foliadesign\Promo\Trial::note();
?>
<style>
	.fd-ps-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:0 0 16px}
	.fd-ps-bar form{display:flex;align-items:center;gap:7px;margin:0}
	.fd-ps-presets a{display:inline-block;padding:4px 10px;border:1px solid #c5ced3;border-radius:14px;color:#2067b0;text-decoration:none;margin-right:4px;background:#fff}
	.fd-ps-presets a.on{background:#2067b0;border-color:#2067b0;color:#fff}
	.fd-ps-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:0 0 22px}
	.fd-ps-tile{background:#fff;border:1px solid #dce7ed;border-radius:6px;padding:12px 14px}
	.fd-ps-tile b{display:block;font-size:22px;margin:4px 0;color:#222}
	.fd-ps-tile small{color:#6b7880;line-height:1.4;display:block}
	.fd-ps-tile .up{color:#1b7a35}.fd-ps-tile .down{color:#b3281a}
	.fd-ps-h{font-size:16px;margin:22px 0 8px;color:#222}
	.fd-ps-box{background:#fff;border:1px solid #dce7ed;border-radius:6px;padding:14px 16px 10px}
	.fd-ps-legend{display:flex;gap:16px;font-size:12px;color:#4a565c;margin:0 0 10px}
	.fd-ps-legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:6px;vertical-align:-1px}
	.fd-ps-chart{position:relative;display:flex;align-items:flex-end;gap:2px;height:180px;border-bottom:1px solid #c9d3d8;padding-top:6px}
	.fd-ps-col{flex:1 1 0;min-width:3px;height:100%;display:flex;flex-direction:column;justify-content:flex-end;gap:2px;cursor:default}
	.fd-ps-col span{display:block;width:100%}
	.fd-ps-col .o{background:#c9d3d8;border-radius:4px 4px 0 0}
	.fd-ps-col .p{background:#257de0}
	.fd-ps-col .p:first-child{border-radius:4px 4px 0 0}
	.fd-ps-col:hover span{filter:brightness(.88)}
	.fd-ps-axis{display:flex;justify-content:space-between;font-size:11px;color:#6b7880;margin-top:4px}
	.fd-ps-gl{position:absolute;left:0;right:0;border-top:1px dashed #e3e8ea;font-size:10px;color:#8a979d;pointer-events:none}
	.fd-ps-gl em{position:absolute;right:0;top:-13px;font-style:normal;background:#fff;padding:0 2px}
	.fd-ps-tip{position:fixed;z-index:1000;display:none;background:#1f2a30;color:#fff;font-size:12px;line-height:1.5;padding:7px 10px;border-radius:5px;pointer-events:none;white-space:nowrap}
	.fd-ps-table{border-collapse:collapse;width:100%;background:#fff}
	.fd-ps-table th,.fd-ps-table td{border:1px solid #dce7ed;padding:7px 10px;text-align:left;vertical-align:middle}
	.fd-ps-table th{background:#eef2f4;font-weight:600}
	.fd-ps-table td.n,.fd-ps-table th.n{text-align:right;white-space:nowrap}
	.fd-ps-table .off{color:#8a979d}
	.fd-ps-meter{display:inline-block;width:70px;height:8px;background:#eef2f4;border-radius:4px;vertical-align:middle;margin-left:8px;overflow:hidden}
	.fd-ps-meter span{display:block;height:100%;background:#257de0;border-radius:4px}
	.fd-ps-note{color:#6b7880;font-size:12px;line-height:1.5;margin:8px 0 0;max-width:900px}
</style>

<div class="fd-ps-bar">
	<span class="fd-ps-presets"><?php foreach ($presets as $k => $label): ?><a href="<?= $e($base . '&p=' . $k) ?>"<?= $preset === (string)$k ? ' class="on"' : '' ?>><?= $e($label) ?></a><?php endforeach; ?></span>
	<form method="get" action="/bitrix/admin/foliadesign_promo_stats.php">
		<input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
		<?php if (count($sites) > 1): ?><select name="site"><?php foreach ($sites as $lid => $sname): ?><option value="<?= $e($lid) ?>"<?= $lid === $siteId ? ' selected' : '' ?>><?= $e($sname) ?></option><?php endforeach; ?></select><?php endif; ?>
		<span>с</span><input type="date" name="from" value="<?= $e($from) ?>"><span>по</span><input type="date" name="to" value="<?= $e($to) ?>">
		<input type="submit" value="Показать" class="adm-btn">
	</form>
	<a href="/bitrix/admin/foliadesign_promo.php?lang=<?= LANGUAGE_ID ?>">К списку акций</a>
</div>

<?php if (!$st['promos']): ?>
	<div class="fd-ps-box"><p>Акций пока нет. <a href="/bitrix/admin/foliadesign_promo.php?lang=<?= LANGUAGE_ID ?>">Создайте первую</a> — статистика появится после первых заказов по ней.</p></div>
<?php else: ?>
	<div class="fd-ps-grid">
		<div class="fd-ps-tile">Заказы с акцией<b><?= $num($withPromo) ?></b><small><?= $pct($withPromo, $st['orders']['all']) ?> из <?= $num($st['orders']['all']) ?> заказов магазина</small></div>
		<div class="fd-ps-tile">Скидка по акциям<b><?= $money($st['discount']) ?></b>
			<small><?= $st['sum']['promo'] + $st['discount'] > 0 ? $pct($st['discount'], $st['sum']['promo'] + $st['discount']) . ' от суммы этих заказов до скидки' : 'заказов по акциям нет' ?></small></div>
		<div class="fd-ps-tile">Средний чек с акцией<b><?= $withPromo ? $money($avgPromo) : '—' ?></b>
			<small><?php if ($withPromo && $without): $d = $avgOther > 0 ? ($avgPromo - $avgOther) * 100 / $avgOther : 0; ?>
				<span class="<?= $d >= 0 ? 'up' : 'down' ?>"><?= $d >= 0 ? '+' : '−' ?><?= $num(abs($d), 1) ?>%</span> к заказам без акции (<?= $money($avgOther) ?>)
			<?php else: ?>без доставки<?php endif; ?></small></div>
		<div class="fd-ps-tile">Товаров в заказе с акцией<b><?= $withPromo ? $num($unitsPromo, 1) . ' шт.' : '—' ?></b>
			<small><?= $without ? 'без акции — ' . $num($unitsOther, 1) . ' шт.' : 'в среднем' ?></small></div>
		<div class="fd-ps-tile">Покупатели акций<b><?= $num($st['customers']['promo']) ?></b>
			<small><?= $st['customers']['promo'] ? 'новых — ' . $num($st['customers']['promo'] - $st['customers']['repeat']) . ', уже покупали раньше — ' . $num($st['customers']['repeat']) : 'зарегистрированные покупатели' ?></small></div>
	</div>

	<?php
	$buckets = $st['buckets'];
	$max = 0;
	foreach ($buckets as $b) { $max = max($max, $b['promo'] + $b['other']); }
	// верх шкалы — круглое чётное число, чтобы средняя линия тоже была целой
	$niceMax = $max <= 4 ? max(2, $max + $max % 2) : (int)(ceil($max / (10 ** floor(log10($max)) / 2)) * (10 ** floor(log10($max)) / 2));
	$niceMax += $niceMax % 2;
	$stepName = ['day' => 'по дням', 'week' => 'по неделям', 'month' => 'по месяцам'][$st['step']];
	$keys = array_keys($buckets);
	$label = static function (string $k) use ($st, $fmtDate): string {
		if ($st['step'] === 'month') { return FormatDate('f Y', strtotime($k)); }
		if ($st['step'] === 'week') { return 'неделя с ' . $fmtDate($k); }
		return FormatDate('j F, D', strtotime($k));
	};
	?>
	<div class="fd-ps-h">Заказы <?= $e($stepName) ?></div>
	<div class="fd-ps-box">
		<div class="fd-ps-legend"><span><i style="background:#257de0"></i>с акцией</span><span><i style="background:#c9d3d8"></i>без акции</span></div>
		<div class="fd-ps-chart" id="fd-ps-chart">
			<?php foreach ([$niceMax, $niceMax / 2] as $g): if ($g <= 0) { continue; } ?>
				<div class="fd-ps-gl" style="bottom:<?= round($g * 100 / $niceMax, 2) ?>%"><em><?= $num($g, $g == (int)$g ? 0 : 1) ?></em></div>
			<?php endforeach; ?>
			<?php foreach ($buckets as $k => $b): $total = $b['promo'] + $b['other']; ?>
				<div class="fd-ps-col" data-tip="<?= $e(json_encode(['t' => $label($k), 'p' => $b['promo'], 'o' => $b['other'], 'd' => $money($b['discount'])], JSON_UNESCAPED_UNICODE)) ?>">
					<?php if ($b['other'] > 0): ?><span class="o" style="height:<?= round($b['other'] * 100 / $niceMax, 2) ?>%"></span><?php endif; ?>
					<?php if ($b['promo'] > 0): ?><span class="p" style="height:<?= round($b['promo'] * 100 / $niceMax, 2) ?>%"></span><?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="fd-ps-axis"><span><?= $e($label($keys[0])) ?></span><?php if (count($keys) > 2): ?><span><?= $e($label($keys[intdiv(count($keys), 2)])) ?></span><?php endif; ?><span><?= $e($label(end($keys))) ?></span></div>
	</div>
	<div class="fd-ps-tip" id="fd-ps-tip"></div>

	<div class="fd-ps-h">По акциям</div>
	<?php $maxOrders = max(1, ...array_column($st['promos'], 'orders')); ?>
	<table class="fd-ps-table">
		<tr><th>Акция</th><th class="n">Заказов</th><th class="n">Скидка</th><th class="n">Доля скидки</th><th class="n">Средний чек</th><th class="n">Товаров в заказе</th></tr>
		<?php foreach ($st['promos'] as $id => $p): ?>
			<tr<?= $p['active'] ? '' : ' class="off"' ?>>
				<td><a href="/bitrix/admin/foliadesign_promo.php?lang=<?= LANGUAGE_ID ?>&amp;mode=edit&amp;id=<?= (int)$id ?>"><?= $e($p['name']) ?></a>
					<div class="fd-ps-note" style="margin:2px 0 0"><?= $e(Store::TYPE_NAMES[$p['type']] ?? '') ?><?= $p['active'] ? '' : ' · выключена' ?></div></td>
				<td class="n"><?= $num($p['orders']) ?><span class="fd-ps-meter"><span style="width:<?= round($p['orders'] * 100 / $maxOrders) ?>%"></span></span></td>
				<td class="n"><?= $p['orders'] ? $money($p['discount']) : '—' ?></td>
				<td class="n"><?= $p['orders'] ? $num($p['share'], 1) . '%' : '—' ?></td>
				<td class="n"><?= $p['orders'] ? $money($p['avg']) : '—' ?></td>
				<td class="n"><?= $p['orders'] ? $num($p['avg_units'], 1) : '—' ?></td>
			</tr>
		<?php endforeach; ?>
	</table>
	<p class="fd-ps-note">Доля скидки — какую часть суммы этих заказов до скидки магазин отдал по акции. Если в заказе сработали две акции, он считается у каждой.</p>

	<?php if ($st['products']): ?>
		<div class="fd-ps-h">Товары, на которые больше всего скидки</div>
		<table class="fd-ps-table" style="max-width:900px">
			<tr><th>Товар</th><th class="n">Штук в этих заказах</th><th class="n">Заказов</th><th class="n">Скидка</th></tr>
			<?php foreach ($st['products'] as $pid => $p): ?>
				<tr><td><?= $e($p['name']) ?></td><td class="n"><?= $num($p['units'], 0) ?></td><td class="n"><?= $num($p['orders']) ?></td><td class="n"><?= $money($p['discount']) ?></td></tr>
			<?php endforeach; ?>
		</table>
	<?php endif; ?>

	<p class="fd-ps-note">Считаются заказы сайта за <?= $fmtDate($from) ?> — <?= $fmtDate($to) ?> без отменённых; суммы — без доставки. Заказ «с акцией» — в нём сработала хотя бы одна акция модуля.
		Акция, удалённая из модуля, в статистике больше не видна.</p>

	<script>
	(function () {
		var tip = document.getElementById('fd-ps-tip');
		Array.prototype.forEach.call(document.querySelectorAll('#fd-ps-chart .fd-ps-col'), function (col) {
			col.addEventListener('mousemove', function (ev) {
				var d = JSON.parse(col.getAttribute('data-tip'));
				tip.textContent = '';
				var lines = [d.t, 'С акцией: ' + d.p, 'Без акции: ' + d.o, 'Скидка: ' + d.d];
				lines.forEach(function (l, i) { var div = document.createElement('div'); div.textContent = l; if (!i) { div.style.fontWeight = '600'; } tip.appendChild(div); });
				tip.style.display = 'block';
				var x = ev.clientX + 14, w = tip.offsetWidth;
				tip.style.left = (x + w > window.innerWidth - 8 ? ev.clientX - w - 14 : x) + 'px';
				tip.style.top = (ev.clientY - tip.offsetHeight - 10) + 'px';
			});
			col.addEventListener('mouseleave', function () { tip.style.display = 'none'; });
		});
	})();
	</script>
<?php endif; ?>
<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
