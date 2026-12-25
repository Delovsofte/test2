<?php
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NOT_CHECK_PERMISSIONS', true);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Security\Sign\Signer;
use Acme\StreamTelecomSession;

if (!class_exists('PhoneHelper')) {
    require_once($_SERVER['DOCUMENT_ROOT'] . '/local/classes/PhoneHelper.php');
}

header('Content-Type: application/json; charset=utf-8');

if (!defined('ST_SMS_TTL'))   define('ST_SMS_TTL', 90);
if (!defined('ST_PUSH_DELAY')) define('ST_PUSH_DELAY', 15);

$phone  = trim((string)($_POST['PHONE_NUMBER'] ?? ''));
$signed = trim((string)($_POST['SIGNED_DATA'] ?? ''));

if ($phone === '' || $signed === '') {
    echo json_encode(['auth' => false, 'need_sms' => false, 'pending' => false]);
    exit;
}

// Защита через подпись
try {
    $data = unserialize((new Signer())->unsign($signed, 'registration.sms'), ['allowed_classes' => false]);
} catch (\Exception $e) {
    $data = null;
}
if (!is_array($data) || ($data['PHONE_NUMBER'] ?? '') !== $phone) {
    echo json_encode(['auth' => false, 'need_sms' => false, 'pending' => false, 'error' => 'invalid_signature']);
    exit;
}

$session = StreamTelecomSession::get($phone);

/* ================================================================== *
 *  TTL: если прошло больше ST_SMS_TTL секунд, а код не введён —
 *  удаляем сессию и неактивированного авто-пользователя
 * ================================================================== */
if ($session && in_array($session['STATUS'], ['SENT', 'NEED_SMS_CODE', 'AUTH', 'PENDING'], true)) {
    if (($session['TIMESTAMP'] ?? 0) + ST_SMS_TTL < time()) {
        $dead = \Bitrix\Main\UserTable::getList([
            'filter' => ['PERSONAL_PHONE' => $phone, 'ACTIVE' => 'N'],
            'select' => ['ID'],
        ])->fetch();
        if ($dead) {
            (new \CUser())->Delete($dead['ID']);
        }
        StreamTelecomSession::delete($phone);
        echo json_encode(['auth' => false, 'need_sms' => false, 'pending' => false, 'expired' => true]);
        exit;
    }
}

/* ================================================================== *
 *  PENDING: если наступило время (PENDING_UNTIL <= time()) —
 *  отправляем Push и меняем статус на SENT
 * ================================================================== */
if ($session && $session['STATUS'] === 'PENDING') {
    $pendingUntil = intval($session['PENDING_UNTIL'] ?? 0);

    if ($pendingUntil > 0 && $pendingUntil <= time()) {
        // Отправляем Push
        $url = 'https://gateway.api.sc/rest/MobileId/Send/';
        $data = http_build_query([
            'login'        => '79954259111',
            'pass'         => '!WoRador19893107QE',
            'phone'        => $phone,
            'callback_url' => 'https://' . $_SERVER['HTTP_HOST'] . '/streamtelecom_callback.php',
        ]);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $data,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        $result = json_decode((string)$response, true);

        if (!empty($result['success']) && !empty($result['id'])) {
            // Обновляем сессию: статус SENT, сохраняем messageId
            StreamTelecomSession::save($phone, array_merge($session, [
                'TEMP_MESSAGE_ID' => $result['id'],
                'STATUS'          => 'SENT',
            ]));
            // Перечитываем сессию для корректного ответа
            $session = StreamTelecomSession::get($phone);
        } else {
            // Ошибка отправки — логируем
            file_put_contents(
                $_SERVER['DOCUMENT_ROOT'] . '/upload/pending_push_error.log',
                '[' . date('Y-m-d H:i:s') . "] Phone: $phone, Response: " . print_r($result, true) . "\n",
                FILE_APPEND
            );
        }
    }
}

$status = $session['STATUS'] ?? '';

echo json_encode([
    'auth'     => $status === 'AUTH',
    'need_sms' => $status === 'NEED_SMS_CODE',
    'pending'  => $status === 'PENDING',
]);
exit;