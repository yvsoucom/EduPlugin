<?php
declare(strict_types=1);

/*
 * Temporary standalone development boundary. This endpoint proves that the
 * plugin process and its dedicated database are reachable. Business routes
 * remain disabled until Core delegated identity middleware is integrated.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/healthz' && $path !== '/api/health') {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'route_not_available']);
    return;
}

$required = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
foreach ($required as $key) {
    if (!isset($_ENV[$key]) && getenv($key) === false) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'database_not_configured']);
        return;
    }
}

try {
    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_DATABASE'));
    $pdo = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 3,
    ]);
    $pdo->query('SELECT 1');
    echo json_encode([
        'success' => true,
        'data' => [
            'service' => getenv('PLUGIN_NAME') ?: 'plugin',
            'status' => 'ready',
            'database' => 'connected',
            'business_api' => 'disabled_pending_core_delegation',
        ],
    ], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'database_unavailable']);
}
