<?php
declare(strict_types=1);

/*
 * Isolated EduPlugin HTTP boundary.
 * User credentials are opaque, short-lived Core delegations. Never accept a
 * browser user token or a user ID supplied in the request body.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

function verifyCoreDelegation(string $requiredScope): array
{
    $plugin = (string) (getenv('PLUGIN_ID') ?: 'eduplugin');
    $coreBase = rtrim((string) getenv('CORE_API_BASE_URL'), '/');
    $parts = parse_url($coreBase);
    $token = '';
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/\ABearer ([A-Za-z0-9]{32,128})\z/D', $header, $match) === 1) {
        $token = $match[1];
    }

    if (
        $plugin !== 'eduplugin' ||
        !$parts ||
        ($parts['scheme'] ?? null) !== 'https' ||
        empty($parts['host']) ||
        isset($parts['user']) || isset($parts['pass']) ||
        isset($parts['query']) || isset($parts['fragment']) ||
        $token === ''
    ) {
        respond(503, ['success' => false, 'error' => 'delegation_not_configured']);
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Accept: application/json\r\nAuthorization: Bearer {$token}\r\nContent-Length: 0\r\n",
            'content' => '',
            'timeout' => 3,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $body = @file_get_contents($coreBase . '/api/v1/plugins/' . $plugin . '/introspect', false, $context);
    $statusLine = $http_response_header[0] ?? '';
    if (!is_string($body) || !str_contains($statusLine, ' 200 ')) {
        respond(401, ['success' => false, 'error' => 'invalid_core_delegation']);
    }

    try {
        $decoded = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        respond(401, ['success' => false, 'error' => 'invalid_core_delegation']);
    }

    $data = $decoded['data'] ?? null;
    if (
        ($decoded['success'] ?? false) !== true ||
        !is_array($data) ||
        ($data['audience'] ?? null) !== $plugin ||
        !is_int($data['subject_id'] ?? null) ||
        $data['subject_id'] < 1 ||
        !is_array($data['scopes'] ?? null) ||
        !in_array($requiredScope, $data['scopes'], true)
    ) {
        respond(403, ['success' => false, 'error' => 'delegation_scope_denied']);
    }

    return $data;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/healthz' || $path === '/api/health') {
    $required = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
    foreach ($required as $key) {
        if (!isset($_ENV[$key]) && getenv($key) === false) {
            respond(503, ['success' => false, 'error' => 'database_not_configured']);
        }
    }

    try {
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_DATABASE'));
        $pdo = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 3,
        ]);
        $pdo->query('SELECT 1');
        respond(200, ['success' => true, 'data' => [
            'service' => 'eduplugin',
            'status' => 'ready',
            'database' => 'connected',
            'delegation' => 'core_introspection_required',
            'business_api' => 'disabled_pending_edu_handlers',
        ]]);
    } catch (Throwable) {
        respond(503, ['success' => false, 'error' => 'database_unavailable']);
    }
}

$operations = [
    '/api/v1/core/shortcodes/render' => 'shortcodes.render',
    '/api/v1/core/filters/apply' => 'filters.apply',
];
if (!isset($operations[$path]) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(404, ['success' => false, 'error' => 'route_not_available']);
}

$length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($length < 0 || $length > 131072) {
    respond(413, ['success' => false, 'error' => 'request_too_large']);
}
if (!str_contains(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    respond(415, ['success' => false, 'error' => 'json_required']);
}

$identity = verifyCoreDelegation($operations[$path]);
respond(503, [
    'success' => false,
    'error' => 'business_handler_not_ready',
    'subject_id' => $identity['subject_id'],
]);
