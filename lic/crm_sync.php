<?php
/**
 * Вебхук для Битрикс24 CRM (crm.klood24.ru)
 * Путь: api.klodo24.ru/lic/crm_sync.php
 *
 * События: ONCRMDEALADD, ONCRMDEALUPDATE
 *
 * Пользовательские поля сделки в Битрикс24:
 *   UF_CRM_LICENSE_KEY   — ключ лицензии
 *   UF_CRM_MODULE_CODE   — код модуля (klodo.promo)
 */
require_once __DIR__ . '/config.php';

$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['event'])) {
    sendResponse(['error' => 'Invalid webhook data'], 400);
}

$event  = $input['event'];
$fields = $input['data']['fields'] ?? [];

if ($event === 'ONCRMDEALUPDATE' || $event === 'ONCRMDEALADD') {
    handleDealUpdate($fields);
} else {
    sendResponse(['success' => true, 'message' => 'Event ignored']);
}

function handleDealUpdate(array $fields): void
{
    $licenseKey = trim($fields['UF_CRM_LICENSE_KEY']  ?? '');
    $moduleCode = trim($fields['UF_CRM_MODULE_CODE']  ?? '');
    $dealStatus = trim($fields['STATUS_ID']           ?? '');
    $dealId     = trim($fields['ID']                  ?? '');

    if ($licenseKey === '' || $moduleCode === '') {
        sendResponse(['success' => true, 'message' => 'No license data in deal']);
    }

    $pdo = getDB();

    $stmt = $pdo->prepare(
        "SELECT l.*, m.id AS module_id
         FROM licenses l
         JOIN modules m ON m.id = l.module_id
         WHERE l.license_key = ? AND m.code = ?"
    );
    $stmt->execute([$licenseKey, $moduleCode]);
    $license = $stmt->fetch();

    if (!$license) {
        sendResponse(['success' => true, 'message' => 'License not found']);
    }

    if ($dealStatus === 'WON') {
        $pdo->prepare(
            "UPDATE licenses
             SET is_active = 1, crm_deal_id = ?, activated_at = NOW()
             WHERE id = ?"
        )->execute([$dealId, $license['id']]);
        sendResponse(['success' => true, 'message' => 'License activated']);
    } elseif ($dealStatus === 'LOSE') {
        $pdo->prepare("UPDATE licenses SET is_active = 0 WHERE id = ?")
            ->execute([$license['id']]);
        sendResponse(['success' => true, 'message' => 'License deactivated']);
    } else {
        sendResponse(['success' => true, 'message' => 'Status ignored']);
    }
}