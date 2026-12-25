<?php
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NOT_CHECK_PERMISSIONS', true);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Bitrix\Main\Security\Sign\Signer;
use Bitrix\Main\UserTable;
use Acme\StreamTelecomSession;

header('Content-Type: application/json; charset=utf-8');
global $USER;

$phone  = trim((string)($_POST['PHONE_NUMBER'] ?? ''));
$signed = trim((string)($_POST['SIGNED_DATA'] ?? ''));

if ($phone === '' || $signed === '') {
    echo json_encode(['success' => false, 'error' => 'invalid_data']);
    exit;
}

// Защита через подпись
try {
    $data = unserialize((new Signer())->unsign($signed, 'registration.sms'), ['allowed_classes' => false]);
} catch (\Exception $e) {
    echo json_encode(['success' => false, 'error' => 'invalid_signature']);
    exit;
}
if (!is_array($data) || ($data['PHONE_NUMBER'] ?? '') !== $phone) {
    echo json_encode(['success' => false, 'error' => 'invalid_signature']);
    exit;
}

$session = StreamTelecomSession::get($phone);
if (!$session || $session['STATUS'] !== 'AUTH') {
    echo json_encode(['success' => false, 'error' => 'not_authorized']);
    exit;
}

Loader::includeModule('main');
$user = UserTable::getList([
    'filter' => ['PERSONAL_PHONE' => $phone],
    'select' => ['ID', 'ACTIVE'],
])->fetch();

if (!$user) {
    echo json_encode(['success' => false, 'error' => 'user_not_found']);
    exit;
}

$USER->Authorize($user['ID']);
StreamTelecomSession::delete($phone);
unset($_SESSION['AUTH_PHONE_NUMBER']);

echo json_encode(['success' => true]);
exit;