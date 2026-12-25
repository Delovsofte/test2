<?php
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/local/classes/StreamTelecomSession.php');
use Bitrix\Main\Loader;
use Bitrix\Main\Security\Sign\Signer;
use Bitrix\MessageService\Sender\Sms\StreamTelecomMobileId;
use Bitrix\Main\Diag\Debug;
use Acme\StreamTelecomSession;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo 'false';
    exit;
}

global $USER;
if ($USER->IsAuthorized()) {
    echo 'true';
    exit;
}

if (!Loader::includeModule('main')) {
    echo 'false';
    exit;
}

$phoneNumber = $_POST['USER_PHONE_NUMBER'] ?? '';
$smsCode     = $_POST['SMS_CODE'] ?? '';
$signedData  = $_POST['SIGNED_DATA'] ?? '';

$sender = new StreamTelecomMobileId();
$normalizedPhone = $sender->normalizePhone($phoneNumber);

if (empty($normalizedPhone) || empty($smsCode) || empty($signedData)) {
    echo 'false';
    exit;
}

try {
    $data = (new Signer())->unsign($signedData, 'registration.sms');
    $userData = unserialize($data, ['allowed_classes' => false]);
    if (!is_array($userData) || $userData['PHONE_NUMBER'] !== $normalizedPhone) {
        echo 'false';
        exit;
    }
} catch (Exception $e) {
    echo 'false';
    exit;
}

$session = StreamTelecomSession::get($normalizedPhone);
if (!$session) {
    echo 'false';
    exit;
}

$messageId = $session['MESSAGE_ID'] ?? $session['TEMP_MESSAGE_ID'] ?? null;
if (!$messageId) {
    echo 'false';
    exit;
}

$checkResult = $sender->checkCode($messageId, $smsCode);

Debug::writeToFile([
    'action' => 'ajax_check',
    'phone' => $normalizedPhone,
    'messageId' => $messageId,
    'success' => $checkResult->isSuccess(),
], 'AJAX_CHECK', '/upload/reg_debug.log');

if ($checkResult->isSuccess()) {
    StreamTelecomSession::delete($normalizedPhone);
    echo 'true';
    exit;
}

echo 'false';
exit;