<?php

namespace Klodo\Promo;

use Bitrix\Main\Config\Option;

class License
{
    public const LICENSE_API_URL = 'https://api.klodo24.ru/lic';
    public const MARKETPLACE_URL = 'https://api.klodo24.ru/marketplace/router.php';

    public const MODULE_CODE = 'klodo.promo';
    public const MODULE = 'klodo.promo';

    private const OPTION_API_KEY = 'api_key';
    private const OPTION_SECRET_KEY = 'secret_key';
    private const OPTION_EXPIRES = 'license_expires';
    private const OPTION_CACHE = 'license_cache';
    private const OPTION_LAST_CHECK = 'license_last_check';
    private const CHECK_INTERVAL = 86400; // 24 часа

    public static function getApiKey(): string
    {
        return (string)Option::get(self::MODULE, self::OPTION_API_KEY, '');
    }

    public static function getSecretKey(): string
    {
        return (string)Option::get(self::MODULE, self::OPTION_SECRET_KEY, '');
    }

    public static function setCredentials(string $apiKey, string $secretKey, string $expires): void
    {
        Option::set(self::MODULE, self::OPTION_API_KEY, $apiKey);
        Option::set(self::MODULE, self::OPTION_SECRET_KEY, $secretKey);
        Option::set(self::MODULE, self::OPTION_EXPIRES, $expires);
        Option::delete(self::MODULE, ['name' => self::OPTION_CACHE]);
    }

    public static function getModuleVersion(): string
    {
        $file = dirname(__DIR__) . '/install/version.php';
        if (!file_exists($file)) return 'unknown';
        $ar = [];
        require $file;
        return $ar['VERSION'] ?? 'unknown';
    }

    public static function check(bool $force = false): array
    {
        $apiKey = self::getApiKey();
        $secretKey = self::getSecretKey();

        if ($apiKey === '' || $secretKey === '') {
            return ['valid' => false, 'error' => 'Лицензия не активирована'];
        }

        if (!$force) {
            $lastCheck = (int)Option::get(self::MODULE, self::OPTION_LAST_CHECK, '0');
            if ((time() - $lastCheck) < self::CHECK_INTERVAL) {
                $cached = Option::get(self::MODULE, self::OPTION_CACHE, '');
                if ($cached !== '') {
                    return json_decode($cached, true) ?? ['valid' => false, 'error' => 'Cache error'];
                }
            }
        }

        $result = self::requestLicense('/license.php?action=check', [
            'module_version' => self::getModuleVersion(),
            'bitrix_version' => \Bitrix\Main\Application::getVersion(),
        ]);

        Option::set(self::MODULE, self::OPTION_CACHE, json_encode($result));
        Option::set(self::MODULE, self::OPTION_LAST_CHECK, (string)time());

        return $result;
    }

    public static function activate(string $licenseKey, string $clientName = '', string $clientEmail = ''): array
    {
        $result = self::requestLicense('/license.php?action=activate', [
            'key' => $licenseKey,
            'domain' => $_SERVER['HTTP_HOST'] ?? 'unknown',
            'module' => self::MODULE_CODE,
            'client_name' => $clientName,
            'client_email' => $clientEmail,
            'module_version' => self::getModuleVersion(),
            'bitrix_version' => \Bitrix\Main\Application::getVersion(),
        ], false);

        if ($result['success'] ?? false) {
            self::setCredentials($result['api_key'], $result['secret_key'], $result['expires_at']);
        }

        return $result;
    }

    public static function deactivate(): array
    {
        return self::requestLicense('/license.php?action=deactivate', []);
    }

    public static function getLicenseInfo(): array
    {
        return self::requestLicense('/license.php?action=get_license_info', []);
    }

    public static function isValid(): bool
    {
        $result = self::check();
        return $result['valid'] ?? false;
    }

    // ============================================================
    // ЗАПРОС К СЕРВЕРУ ЛИЦЕНЗИЙ
    // ============================================================
    public static function requestLicense(string $endpoint, array $data, bool $signed = true): array
    {
        return self::doRequest(self::LICENSE_API_URL . $endpoint, $data, $signed);
    }

    // ============================================================
    // ЗАПРОС К MARKETPLACE (исполнение бизнес-логики)
    // ============================================================
    public static function requestMarketplace(string $endpointFile, array $data): array
    {
        return self::doRequest(
            self::MARKETPLACE_URL . '?module=' . urlencode(self::MODULE_CODE) . '&endpoint=' . urlencode($endpointFile),
            $data,
            true
        );
    }

    // ============================================================
    // УНИВЕРСАЛЬНЫЙ HTTP-КЛИЕНТ
    // ============================================================
    private static function doRequest(string $url, array $data, bool $signed): array
    {
        $payload = json_encode($data);

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Module: ' . self::MODULE_CODE,
            'X-Domain: ' . ($_SERVER['HTTP_HOST'] ?? 'unknown'),
            'X-Module-Version: ' . self::getModuleVersion(),
        ];

        if ($signed) {
            $apiKey = self::getApiKey();
            $secretKey = self::getSecretKey();
            $timestamp = (string)time();

            $signaturePayload = $timestamp . $apiKey . $payload;
            $signature = hash_hmac('sha256', $signaturePayload, $secretKey);

            $headers[] = 'X-API-Key: ' . $apiKey;
            $headers[] = 'X-Signature: ' . $signature;
            $headers[] = 'X-Timestamp: ' . $timestamp;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $payload,
                'timeout' => 15,
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            return ['valid' => false, 'error' => 'Не удалось связаться с сервером'];
        }

        return json_decode($response, true) ?? ['valid' => false, 'error' => 'Некорректный ответ сервера'];
    }
}