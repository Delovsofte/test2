<?php
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NOT_CHECK_PERMISSIONS', true);
$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__);
require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;
use Bitrix\Main\UserTable;
use Acme\StreamTelecomSession;

if (!class_exists('PhoneHelper')) {
    require_once($_SERVER['DOCUMENT_ROOT'] . '/local/classes/PhoneHelper.php');
}

Loader::includeModule('main');

$logPath = $_SERVER['DOCUMENT_ROOT'] . '/upload/streamtelecom_callback/';
if (!is_dir($logPath)) {
    mkdir($logPath, 0775, true);
}

file_put_contents(
    $logPath . 'raw.log',
    '[' . date('Y-m-d H:i:s') . "]\n" . file_get_contents('php://input') . "\n---\n",
    FILE_APPEND
);

$data = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['id'], $data['phone'], $data['status'])) {
    http_response_code(400);
    file_put_contents($logPath . 'error.log', "Invalid JSON or missing fields\n", FILE_APPEND);
    exit;
}

$phone     = trim($data['phone']);
$status    = strtoupper($data['status']);
$messageId = $data['id'];

$normalizedPhone = PhoneHelper::normalize($phone);
if (!$normalizedPhone) {
    http_response_code(400);
    file_put_contents($logPath . 'error.log', "Invalid phone: $phone\n", FILE_APPEND);
    exit;
}

/* ================================================================== *
 *  КЛЮЧЕВАЯ ПРОВЕРКА: работаем только с существующей сессией.
 *  Если сессии нет (номер сменили, TTL истёк, флоу прерван кнопкой
 *  «Сменить номер») — игнорируем колбэк. Это предотвращает появление
 *  «призрачных» записей в таблице при подтверждении старого пуша.
 * ================================================================== */
$session = StreamTelecomSession::get($normalizedPhone);
if (!$session) {
    file_put_contents(
        $logPath . 'status.log',
        '[' . date('Y-m-d H:i:s') . "] [$normalizedPhone] IGNORED: no active session\n",
        FILE_APPEND
    );
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'no_active_session']);
    exit;
}

/* ================================================================== *
 *  Обновляем статус только если он полезный.
 *  save() идёт поверх существующей записи через array_merge,
 *  чтобы не потерять MESSAGE_ID / TEMP_MESSAGE_ID / TIMESTAMP / EXPIRES.
 * ================================================================== */
if (in_array($status, ['NEED_SMS_CODE', 'AUTH'], true)) {
    StreamTelecomSession::save($normalizedPhone, array_merge($session, [
        'MESSAGE_ID' => $messageId,
        'STATUS'     => $status,
    ]));

    file_put_contents(
        $logPath . 'status.log',
        '[' . date('Y-m-d H:i:s') . "] [$normalizedPhone] STATUS updated: $status\n",
        FILE_APPEND
    );
}
// При ERROR / SENT / других — ничего не делаем, статус не перезаписываем

/* ================================================================== *
 *  Активация пользователя при AUTH.
 *  Активация идемпотентна: если пользователь уже активен — ничего не делаем.
 *  Если пользователь был удалён (например, TTL-очисткой при смене номера)
 *  — логируем это, но не создаём запись в StreamTelecom.
 * ================================================================== */
if ($status === 'AUTH') {
    $user = UserTable::getList([
        'filter' => ['PERSONAL_PHONE' => $normalizedPhone],
        'select' => ['ID', 'ACTIVE'],
    ])->fetch();

    if (!$user) {
        // Пользователь уже удалён (смена номера + TTL) — просто логируем, не воскрешаем
        file_put_contents(
            $logPath . 'auth.log',
            '[' . date('Y-m-d H:i:s') . "] [$normalizedPhone] AUTH ignored: user not found (deleted by TTL/change)\n",
            FILE_APPEND
        );
        http_response_code(200);
        echo json_encode(['status' => 'ignored', 'reason' => 'user_not_found']);
        exit;
    }

    if ($user['ACTIVE'] !== 'Y') {
        (new CUser())->Update($user['ID'], ['ACTIVE' => 'Y']);
        file_put_contents(
            $logPath . 'auth.log',
            '[' . date('Y-m-d H:i:s') . "] User {$user['ID']} activated via AUTH for [$normalizedPhone]\n",
            FILE_APPEND
        );
    } else {
        file_put_contents(
            $logPath . 'auth.log',
            '[' . date('Y-m-d H:i:s') . "] User {$user['ID']} already active for [$normalizedPhone]\n",
            FILE_APPEND
        );
    }

    // Сессию здесь НЕ удаляем — это делает result_modifier.php при успешном входе
    // или stCleanupExpiredSession при истечении TTL
}

http_response_code(200);
echo json_encode(['status' => strtolower($status)]);