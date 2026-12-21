<?php
/**
 * Ядро сервера лицензий Klodo
 * Путь: api.klodo24.ru/lic/config.php
 * База: dbcrm (та же, что у Битрикс24 CRM)
 * Префикс таблиц: klodo_
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'dbcrm');
define('DB_USER', 'usercrm');
define('DB_PASS', '@JBH(7}4?p)c!LT');

define('DB_PREFIX', 'klodo_');

define('BITRIX24_WEBHOOK', 'https://crm.klodo24.ru/rest/1/3edm5p2cot0fl59c/');

define('API_VERSION', '1.0');
define('REQUEST_TIMEOUT', 300);
define('MAX_REQUEST_SIZE', 1048576);

// Путь к папке marketplace (для роутера)
define('MARKETPLACE_ROOT', dirname(__DIR__) . '/marketplace');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key, X-Signature, X-Timestamp, X-Module, X-Domain, X-Module-Version');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}

/**
 * Универсальная проверка лицензии (HMAC + API-ключ)
 * Используется и в /lic/, и в /marketplace/
 */
function verifyLicense(): array
{
    $apiKey    = $_SERVER['HTTP_X_API_KEY']    ?? '';
    $signature = $_SERVER['HTTP_X_SIGNATURE']  ?? '';
    $timestamp = $_SERVER['HTTP_X_TIMESTAMP']  ?? '';
    $module    = $_SERVER['HTTP_X_MODULE']     ?? '';
    $domain    = $_SERVER['HTTP_X_DOMAIN']     ?? '';

    if ($apiKey === '' || $signature === '' || $timestamp === '' || $module === '' || $domain === '') {
        return ['valid' => false, 'error' => 'Missing authentication headers'];
    }

    if (abs(time() - (int)$timestamp) > REQUEST_TIMEOUT) {
        return ['valid' => false, 'error' => 'Request timestamp expired'];
    }

    $pdo = getDB();

    $stmt = $pdo->prepare(
        "SELECT l.*, m.code AS module_code, m.name AS module_name
         FROM " . DB_PREFIX . "licenses l
         JOIN " . DB_PREFIX . "modules m ON m.id = l.module_id
         WHERE l.api_key = ? AND l.is_active = 1"
    );
    $stmt->execute([$apiKey]);
    $license = $stmt->fetch();

    if (!$license) {
        return ['valid' => false, 'error' => 'Invalid API key'];
    }
    if ($license['module_code'] !== $module) {
        return ['valid' => false, 'error' => 'Module mismatch'];
    }
    if (strtotime($license['expires_at']) < time()) {
        return ['valid' => false, 'error' => 'License expired'];
    }

    $stmt = $pdo->prepare(
        "SELECT * FROM " . DB_PREFIX . "installations
         WHERE license_id = ? AND domain = ? AND is_active = 1"
    );
    $stmt->execute([$license['id'], $domain]);
    $installation = $stmt->fetch();

    if (!$installation) {
        return ['valid' => false, 'error' => 'Installation not found'];
    }

    $input = file_get_contents('php://input');
    $payload = $timestamp . $apiKey . $input;
    $expected = hash_hmac('sha256', $payload, $license['secret_key']);

    if (!hash_equals($expected, $signature)) {
        return ['valid' => false, 'error' => 'Invalid signature'];
    }

    $pdo->prepare("UPDATE " . DB_PREFIX . "installations SET last_check_at = NOW() WHERE id = ?")
        ->execute([$installation['id']]);

    return [
        'valid'        => true,
        'license'      => $license,
        'module'       => ['code' => $license['module_code'], 'name' => $license['module_name']],
        'installation' => $installation,
        'input'        => $input,
    ];
}

function updateInstallationVersion(int $id, string $moduleVersion, string $moduleVersionDate, string $bitrixVersion): void
{
    $pdo = getDB();
    $pdo->prepare(
        "UPDATE " . DB_PREFIX . "installations
         SET module_version = ?, module_version_date = ?, bitrix_version = ?, last_check_at = NOW()
         WHERE id = ?"
    )->execute([$moduleVersion, $moduleVersionDate, $bitrixVersion, $id]);
}

function logStatistics(
    int $installationId, int $licenseId, string $moduleCode,
    string $endpoint, string $action, string $method,
    int $requestSize, int $responseSize, int $responseCode,
    float $executionTime, string $ip, string $ua
): void {
    $pdo = getDB();

    $pdo->prepare(
        "INSERT INTO " . DB_PREFIX . "api_statistics
         (installation_id, license_id, module_code, endpoint, action, request_method,
          request_size, response_size, response_code, execution_time, ip_address, user_agent)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)"
    )->execute([
        $installationId, $licenseId, $moduleCode, $endpoint, $action, $method,
        $requestSize, $responseSize, $responseCode, $executionTime, $ip, $ua,
    ]);

    $today = date('Y-m-d');
    $pdo->prepare(
        "INSERT INTO " . DB_PREFIX . "daily_statistics
         (license_id, module_code, stat_date, total_requests, unique_endpoints,
          total_request_size, total_response_size, avg_execution_time, error_count)
         VALUES (?,?,?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
            total_requests      = total_requests + 1,
            total_request_size  = total_request_size + VALUES(total_request_size),
            total_response_size = total_response_size + VALUES(total_response_size),
            avg_execution_time  = (avg_execution_time * total_requests + VALUES(avg_execution_time)) / (total_requests + 1),
            error_count         = error_count + VALUES(error_count)"
    )->execute([
        $licenseId, $moduleCode, $today, 1, 1,
        $requestSize, $responseSize, $executionTime,
        $responseCode >= 400 ? 1 : 0,
    ]);
}

function sendResponse(array $data, int $code = 200, ?array $auth = null): void
{
    $start = microtime(true);
    $json  = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $size  = strlen($json);

    http_response_code($code);
    echo $json;

    if ($auth && isset($auth['installation'])) {
        $exec = microtime(true) - $start;
        logStatistics(
            $auth['installation']['id'],
            $auth['license']['id'],
            $auth['module']['code'],
            $_SERVER['REQUEST_URI'] ?? '',
            $_GET['action'] ?? 'unknown',
            $_SERVER['REQUEST_METHOD'] ?? 'POST',
            strlen($auth['input'] ?? ''),
            $size,
            $code,
            $exec,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        );
    }

    exit;
}

function sendToBitrix24(string $method, array $params = []): array
{
    $url = rtrim(BITRIX24_WEBHOOK, '/') . '/' . ltrim($method, '/');
    $ctx = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($params),
            'timeout' => 10,
        ],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp === false) {
        return ['success' => false, 'error' => 'Bitrix24 request failed'];
    }
    return json_decode($resp, true) ?: ['success' => false, 'error' => 'Invalid response'];
}

