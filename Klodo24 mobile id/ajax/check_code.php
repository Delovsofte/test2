<?php
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NOT_CHECK_PERMISSIONS', true);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Security\Sign\Signer;
use Acme\StreamTelecomSession;

header('Content-Type: text/plain; charset=utf-8');

$phone  = trim((string)($_POST['USER_PHONE_NUMBER'] ?? ''));
$code   = trim((string)($_POST['SMS_CODE'] ?? ''));
$signed = trim((string)($_POST['SIGNED_DATA'] ?? ''));

if ($phone === '' || $code === '' || $signed === '') {
    echo 'false';
    exit;
}

// Защита через подпись
try {
    $data = unserialize((new Signer())->unsign($signed, 'registration.sms'), ['allowed_classes' => false]);
} catch (\Exception $e) {
    echo 'false';
    exit;
}
if (!is_array($data) || ($data['PHONE_NUMBER'] ?? '') !== $phone) {
    echo 'false';
    exit;
}

$session   = StreamTelecomSession::get($phone);
$messageId = $session['MESSAGE_ID'] ?? $session['TEMP_MESSAGE_ID'] ?? null;

if (!$messageId) {
    echo 'false';
    exit;
}

// Проверка кода
$url  = 'https://gateway.api.sc/rest/MobileId/Code/';
$data = http_build_query([
    'login'     => '79954259111',
    'pass'      => '!WoRador19893107QE',
    'messageId' => $messageId,
    'code'      => $code,
]);

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
$result = json_decode((string)curl_exec($ch), true);
curl_close($ch);

if (!empty($result['success'])) {
    StreamTelecomSession::delete($phone);
    echo 'true';
} else {
    echo 'false';
}
exit;