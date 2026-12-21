<?php
$root = $_SERVER['DOCUMENT_ROOT'];
$path = '/modules/klodo.promo/admin/promos.php';
require $root . (is_file($root . '/local' . $path) ? '/local' : '/bitrix') . $path;
