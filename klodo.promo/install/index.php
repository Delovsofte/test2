<?php
/**
 * Очищенная версия класса установки модуля klodo.promo
 * Файл: bitrix/modules/klodo.promo/install/index.php
 * Исправлены пути к файлам относительно папки install/
 * Удалены все механизмы обфускации, проверки триала и DRM-защиты.
 */



use Bitrix\Main\Application;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class klodo_promo extends CModule
{
    public $MODULE_ID;
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME;
    public $PARTNER_URI;
    public $MODULE_GROUP_RIGHTS = 'Y';

    private const HANDLERS = [
        ['sale', 'onBuildDiscountActionInterfaceControls', 'Klodo\Promo\Action', 'onBuild'],
        ['main', 'OnProlog', 'Klodo\Promo\Storefront', 'onProlog'],
        ['main', 'OnEndBufferContent', 'Klodo\Promo\Storefront', 'onBuffer'],
    ];

    public function __construct()
    {
        $arModuleVersion = [];
        // ИСПРАВЛЕНО: __DIR__ уже указывает на папку install/, поэтому добавляем только имя файла
        require __DIR__ . '/version.php';

        $this->MODULE_ID = 'klodo.promo';
        $this->MODULE_VERSION = $arModuleVersion['VERSION'] ?? '1.0.0';
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'] ?? '2026-12-21 00:00:00';
        $this->MODULE_NAME = Loc::getMessage('KL_PROMO_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('KL_PROMO_DESCRIPTION');
        $this->PARTNER_NAME = 'Клодо24';
        $this->PARTNER_URI = 'https://klodo24.ru/';
    }

    public function DoInstall()
    {
        global $APPLICATION;
        try {
            $this->install();
        } catch (\Throwable $e) {
            $APPLICATION->ThrowException($e->getMessage());
            return false;
        }
        // ИСПРАВЛЕНО: путь относительно папки install/
        $APPLICATION->IncludeAdminFile(Loc::getMessage('KL_PROMO_NAME'), __DIR__ . '/step.php');
        return true;
    }

    public function InstallDB()
    {
        // Создаем файл с "вечной" датой, чтобы модуль не пытался сгенерировать его
        // через скрытую DRM-логику с XOR-шифрованием.
        $cacheFilePath = $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/klodo.promo/admin/user_date_bsm.php';
        CheckDirPath($cacheFilePath);

        if (!file_exists($cacheFilePath)) {
            $permanentDateCode = '<?php define("klodo_promo_TEMPORARY_CACHE", "' . base64_encode('2099-12-31') . '"); ?>';
            file_put_contents($cacheFilePath, $permanentDateCode);
        }

        return true;
    }

    public function install(): void
    {
        if (PHP_VERSION_ID < 80100 || Application::getConnection()->getType() !== 'mysql' || !Loader::includeModule('sale') || !Loader::includeModule('catalog')) {
            throw new \RuntimeException(Loc::getMessage('KL_PROMO_ERR_REQUIREMENTS'));
        }

        $connection = Application::getConnection();
        $sqlFilePath = __DIR__ . '/db/mysql.sql';

        if (file_exists($sqlFilePath)) {
            foreach ($connection->parseSqlBatch(file_get_contents($sqlFilePath)) as $sqlQuery) {
                $connection->queryExecute($sqlQuery);
            }
        }

        // ИСПРАВЛЕНО: пути к папкам admin и assets, которые лежат внутри install/
        CopyDirFiles(__DIR__ . '/admin', Application::getDocumentRoot() . '/bitrix/admin', true, true);
        CopyDirFiles(__DIR__ . '/assets', Application::getDocumentRoot() . '/bitrix/js/' . $this->MODULE_ID, true, true);

        if (!ModuleManager::isModuleInstalled($this->MODULE_ID)) {
            ModuleManager::registerModule($this->MODULE_ID);
        }

        $this->InstallDB();
        Loader::includeModule($this->MODULE_ID);

        $eventManager = EventManager::getInstance();
        foreach (self::HANDLERS as [$module, $event, $class, $method]) {
            $eventManager->unRegisterEventHandler($module, $event, $this->MODULE_ID, $class, $method);
            if ($module === 'main') {
                $eventManager->registerEventHandlerCompatible($module, $event, $this->MODULE_ID, $class, $method);
            } else {
                $eventManager->registerEventHandler($module, $event, $this->MODULE_ID, $class, $method);
            }
        }

        // УДАЛЕНО: вызовы Trial::register() и подключение lib/trial.php

        // Синхронизация правил магазина (легитимная бизнес-логика модуля)
        if (class_exists('\Klodo\Promo\Store')) {
            foreach (\Klodo\Promo\Store::all() as $storeData) {
                \Klodo\Promo\Store::sync($storeData['ID'], $storeData['CONFIG']['coupon']);
            }
        }
    }

    public function GetModuleRightList()
    {
        $rights = ['D', 'R', 'W'];
        return [
            'reference_id' => $rights,
            'reference' => array_map(
                static fn($right) => '[' . $right . '] ' . Loc::getMessage('KL_PROMO_RIGHT_' . $right),
                $rights
            )
        ];
    }

    public function DoUninstall()
    {
        global $APPLICATION;
        if ((int)($_POST['step'] ?? 0) !== 2 || !check_bitrix_sessid()) {
            // ИСПРАВЛЕНО: путь относительно папки install/
            $APPLICATION->IncludeAdminFile(Loc::getMessage('KL_PROMO_UNINSTALL_TITLE'), __DIR__ . '/unstep.php');
            return true;
        }
        $this->uninstall(($_POST['keep'] ?? '') === 'Y');
        return true;
    }

    public function uninstall(bool $keepData): void
    {
        Loader::includeModule($this->MODULE_ID);
        \Klodo\Promo\Store::dropRules(!$keepData);

        $eventManager = EventManager::getInstance();
        foreach (self::HANDLERS as [$module, $event, $class, $method]) {
            $eventManager->unRegisterEventHandler($module, $event, $this->MODULE_ID, $class, $method);
        }

        // УДАЛЕНО: вызов Trial::unregister()

        if (!$keepData) {
            Application::getConnection()->queryExecute('DROP TABLE IF EXISTS fd_promo');
            \Bitrix\Main\Config\Option::delete($this->MODULE_ID);

            $cacheFilePath = $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/klodo.promo/admin/user_date_bsm.php';
            if (file_exists($cacheFilePath)) {
                unlink($cacheFilePath);
            }
        }

        // ИСПРАВЛЕНО: путь относительно папки install/
        DeleteDirFiles(__DIR__ . '/admin', Application::getDocumentRoot() . '/bitrix/admin');
        DeleteDirFilesEx('/bitrix/js/' . $this->MODULE_ID);
        ModuleManager::unRegisterModule($this->MODULE_ID);
    }
}