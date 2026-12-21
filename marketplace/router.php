<?php
/**
 * Универсальный роутер marketplace
 * Путь: api.klodo24.ru/marketplace/router.php
 */
require_once __DIR__ . '/../lic/config.php';

$moduleCode = trim($_GET['module'] ?? $_SERVER['HTTP_X_MODULE'] ?? '');
$endpoint = trim($_GET['endpoint'] ?? '');

if (!preg_match('/^[a-z0-9._-]+$/i', $moduleCode)) {
    sendResponse(['error' => 'Invalid module code'], 400);
}
if (!preg_match('/^[a-z0-9._-]+$/i', $endpoint)) {
    sendResponse(['error' => 'Invalid endpoint'], 400);
}

$auth = verifyLicense();
if (!$auth['valid']) {
    sendResponse(['error' => $auth['error']], 403);
}

$input = json_decode($auth['input'], true) ?: [];

updateInstallationVersion(
    $auth['installation']['id'],
    $_SERVER['HTTP_X_MODULE_VERSION'] ?? $input['module_version'] ?? 'unknown',
    $input['module_version_date'] ?? '',
    $input['bitrix_version'] ?? ''
);

$moduleDir = MARKETPLACE_ROOT . '/' . $moduleCode;
$moduleFile = $moduleDir . '/' . $endpoint;

$realModuleDir = realpath($moduleDir);
$realFile = realpath($moduleFile);

if ($realModuleDir === false || $realFile === false
    || strpos($realFile, $realModuleDir) !== 0
    || !is_file($realFile)) {
    sendResponse(['error' => 'Module or endpoint not found'], 404);
}

require $realFile;