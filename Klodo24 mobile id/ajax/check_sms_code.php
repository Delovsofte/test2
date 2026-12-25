<?php
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NOT_CHECK_PERMISSIONS', true);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Bitrix\Main\Security\Sign\Signer;
use Bitrix\Main\UserTable;
use Acme\StreamTelecomSession;

if (!class_exists('PhoneHelper')) {
    require_once($_SERVER['DOCUMENT_ROOT'] . '/local/classes/PhoneHelper.php');
}

Loader::includeModule('main');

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
    echo 'expired';
    exit;
}

/* ================================================================== *
 *  Отправляем код на шлюз.
 *  ВАЖНО: эндпоинт MobileId/Code/ всегда возвращает {"success":1, ...}
 *  — это подтверждение приёма, а НЕ результат проверки.
 *  Результат приходит асинхронно через callback (streamtelecom_callback.php):
 *  при верном коде callback ставит STATUS = AUTH.
 * ================================================================== */
$url = 'https://gateway.api.sc/rest/MobileId/Code/';
$reqData = http_build_query([
    'login'     => '79199647755',
    'pass'      => '0((];n)A3x',
    'messageId' => $messageId,
    'code'      => $code,
]);

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL            => $url,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $reqData,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
]);
$response = curl_exec($ch);
curl_close($ch);

file_put_contents(
    $_SERVER['DOCUMENT_ROOT'] . '/upload/sms_check_debug.log',
    '[' . date('Y-m-d H:i:s') . "] Phone: $phone, Code: $code, MessageId: $messageId\n" .
    "Response: " . print_r(json_decode((string)$response, true), true) . "\n\n",
    FILE_APPEND
);

/* ================================================================== *
 *  Polling сессии: ждём, пока callback обновит статус до AUTH.
 *  6 попыток по 0.5 секунды = максимум 3 секунды ожидания.
 * ================================================================== */
$attempts = 6;
$interval = 500000; // 0.5 секунды в микросекундах

for ($i = 0; $i < $attempts; $i++) {
    usleep($interval);

    // Перечитываем сессию из БД — callback мог её обновить
    $session = StreamTelecomSession::get($phone);
    if (!$session) {
        echo 'expired';
        exit;
    }

    // Успех: callback поставил AUTH
    if ($session['STATUS'] === 'AUTH') {
        $user = UserTable::getList([
            'filter' => ['PERSONAL_PHONE' => $phone],
            'select' => ['ID', 'ACTIVE'],
        ])->fetch();

        if ($user) {
            if ($user['ACTIVE'] !== 'Y') {
                (new \CUser())->Update($user['ID'], ['ACTIVE' => 'Y']);
            }
            global $USER;
            $USER->Authorize($user['ID']);
        }

        StreamTelecomSession::delete($phone);
        unset($_SESSION['AUTH_PHONE_NUMBER']);
        echo 'true';
        exit;
    }

    // Явный провал: callback поставил статус ошибки
    if (in_array($session['STATUS'], ['ERROR', 'REJECTED', 'FAILED', 'DECLINED'], true)) {
        echo 'false';
        exit;
    }
}

/* ================================================================== *
 *  За время polling статус не изменился на AUTH и не пришёл явный отказ —
 *  считаем код неверным.
 * ================================================================== */
echo 'false';
exit;