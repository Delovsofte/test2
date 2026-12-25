<?php
namespace Acme;

use Bitrix\Main\Application;

class StreamTelecomSession
{
    const TABLE_NAME = 'b_streamtelecom_session';
    const TTL = 900; // общий срок жизни записи

    /**
     * Сохраняет/обновляет сессию.
     * Защита от перезаписи убрана: переходы статусов (PENDING→SENT→NEED_SMS_CODE→AUTH)
     * должны проходить свободно. Контроль дублей отправки лежит в result_modifier.php.
     */
    public static function save($phone, array $data)
    {
        // Игнорируем явный ERROR от провайдера — ничего не пишем
        if (isset($data['STATUS']) && $data['STATUS'] === 'ERROR') {
            return;
        }

        $connection = Application::getConnection();
        $helper     = $connection->getSqlHelper();

        // Явный белый список полей и их типов
        $fields = [
            'PHONE'           => "'" . $helper->forSql($phone) . "'",
            'STATUS'          => "'" . $helper->forSql((string)($data['STATUS'] ?? 'SENT')) . "'",
            'MESSAGE_ID'      => isset($data['MESSAGE_ID'])      ? (int)$data['MESSAGE_ID']      : 'NULL',
            'TEMP_MESSAGE_ID' => isset($data['TEMP_MESSAGE_ID']) ? (int)$data['TEMP_MESSAGE_ID'] : 'NULL',
            'PENDING_UNTIL'   => isset($data['PENDING_UNTIL'])   ? (int)$data['PENDING_UNTIL']   : 'NULL',
            'TIMESTAMP'       => (int)($data['TIMESTAMP'] ?? time()),
            'EXPIRES'         => (int)($data['EXPIRES']   ?? (time() + self::TTL)),
        ];

        $columns = implode('`, `', array_keys($fields));
        $values  = implode(', ', $fields);

        // Обновляем только указанные поля, TIMESTAMP трогаем только если он пришёл явно
        $updateParts = [];
        foreach ($fields as $col => $val) {
            if ($col === 'PHONE') continue;
            if ($col === 'TIMESTAMP' && !isset($data['TIMESTAMP'])) continue; // не трогаем TIMESTAMP при обновлении
            $updateParts[] = "`$col` = $val";
        }
        $onDup = implode(', ', $updateParts);

        $sql = "INSERT INTO `" . self::TABLE_NAME . "` (`$columns`) VALUES ($values)
                ON DUPLICATE KEY UPDATE $onDup";

        $connection->queryExecute($sql);
    }

    /**
     * Возвращает сессию по номеру (только живые — EXPIRES > time()).
     */
    public static function get($phone)
    {
        if ($phone === '') return null;

        $connection = Application::getConnection();
        $helper     = $connection->getSqlHelper();
        $phoneSql   = $helper->forSql($phone);

        $sql = "SELECT PHONE, STATUS, MESSAGE_ID, TEMP_MESSAGE_ID, PENDING_UNTIL, TIMESTAMP, EXPIRES
                FROM `" . self::TABLE_NAME . "`
                WHERE `PHONE` = '$phoneSql' AND `EXPIRES` > " . time();

        $result = $connection->query($sql);
        $row = $result->fetch();
        return $row ?: null;
    }

    /**
     * Удаляет сессию.
     */
    public static function delete($phone)
    {
        if ($phone === '') return;

        $connection = Application::getConnection();
        $helper     = $connection->getSqlHelper();
        $phoneSql   = $helper->forSql($phone);

        $connection->queryExecute("DELETE FROM `" . self::TABLE_NAME . "` WHERE `PHONE` = '$phoneSql'");
    }

    /**
     * Массовая очистка протухших записей (вызывать из агента/cron при необходимости).
     */
    public static function cleanupExpired()
    {
        $connection = Application::getConnection();
        $connection->queryExecute(
            "DELETE FROM `" . self::TABLE_NAME . "` WHERE `EXPIRES` <= " . time()
        );
    }
}