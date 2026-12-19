<?php
$root = $_SERVER['DOCUMENT_ROOT'];
$path = '/modules/foliadesign.promo/admin/stats.php';
require $root . (is_file($root . '/local' . $path) ? '/local' : '/bitrix') . $path;
