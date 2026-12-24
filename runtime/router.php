<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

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
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $token = preg_match('/\ABearer ([A-Za-z0-9]{32,128})\z/D', $header, $match) === 1
        ? $match[1]
        : '';

    if ($plugin !== 'eduplugin' || !$parts || ($parts['scheme'] ?? null) !== 'https'
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['query']) || isset($parts['fragment']) || $token === '') {
        respond(503, ['success' => false, 'error' => 'delegation_not_configured']);
    }

    // The per-instance bearer secret authenticates this runtime independently
    // of the short-lived user delegation token. Never accept a browser-provided ID.
    $instanceId = (string) getenv('PLUGIN_INSTANCE_ID');
    $instanceSecret = (string) getenv('PLUGIN_INSTANCE_SECRET');
    if (!preg_match('/\\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\\z/D', $instanceId)
        || !preg_match('/\\A[A-Za-z0-9_-]{43}\\z/D', $instanceSecret)) {
        respond(503, ['success' => false, 'error' => 'instance_identity_not_configured']);
    }

    // HTTPS server authentication remains mandatory. CORE_CA_BUNDLE is an
    // optional private trust bundle; no client certificate is presented.
    $ssl = [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
        'SNI_enabled' => true,
        'disable_compression' => true,
    ];
    $caBundle = (string) (getenv('CORE_CA_BUNDLE') ?: '');
    if ($caBundle !== '') {
        if (!is_file($caBundle) || !is_readable($caBundle)) {
            respond(503, ['success' => false, 'error' => 'core_trust_bundle_not_configured']);
        }
        $ssl['cafile'] = $caBundle;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Accept: application/json\r\nAuthorization: Bearer {$token}\r\nX-Plugin-Instance-ID: {$instanceId}\r\nX-Plugin-Instance-Secret: {$instanceSecret}\r\nContent-Length: 0\r\n",
            'content' => '',
            'timeout' => 3,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
            'protocol_version' => 1.1,
        ],
        'ssl' => $ssl,
    ]);

    $body = @file_get_contents(
        $coreBase . '/api/v1/plugins/' . $plugin . '/introspect',
        false,
        $context
    );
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
    if (($decoded['success'] ?? false) !== true || !is_array($data)
        || ($data['audience'] ?? null) !== $plugin
        || ($data['instance_id'] ?? null) !== $instanceId
        || !is_int($data['subject_id'] ?? null) || $data['subject_id'] < 1
        || !is_array($data['scopes'] ?? null)
        || !in_array($requiredScope, $data['scopes'], true)) {
        respond(403, ['success' => false, 'error' => 'delegation_scope_denied']);
    }

    return $data;
}

function database(): PDO
{
    $required = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
    foreach ($required as $key) {
        if (getenv($key) === false || getenv($key) === '') {
            respond(503, ['success' => false, 'error' => 'database_not_configured']);
        }
    }

    try {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            getenv('DB_HOST'),
            getenv('DB_PORT'),
            getenv('DB_DATABASE')
        );
        return new PDO($dsn, (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3,
        ]);
    } catch (Throwable) {
        respond(503, ['success' => false, 'error' => 'database_unavailable']);
    }
}

function ensureCourseTable(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS edu_courses (
            id BIGSERIAL PRIMARY KEY,
            core_domain_id VARCHAR(191) NULL,
            core_owner_user_id BIGINT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'draft',
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL
        )"
    );
    $db->exec('CREATE INDEX IF NOT EXISTS edu_courses_owner_idx ON edu_courses (core_owner_user_id)');
}

function renderCourseList(PDO $db, int $subjectId): string
{
    $statement = $db->prepare(
        "SELECT id, title, description, status
         FROM edu_courses
         WHERE core_owner_user_id = :owner
         ORDER BY id DESC
         LIMIT 100"
    );
    $statement->execute(['owner' => $subjectId]);
    $courses = $statement->fetchAll();

    if ($courses === []) {
        return '<div class="edu-course-list"><p>No courses available.</p></div>';
    }

    $html = '<ul class="edu-course-list">';
    foreach ($courses as $course) {
        $title = htmlspecialchars((string) $course['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html .= '<li><span class="edu-course-title">' . $title . '</span></li>';
    }
    return $html . '</ul>';
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/internal/healthz') {
    $expectedId = (string) getenv('PLUGIN_INSTANCE_ID');
    $expectedSecret = (string) getenv('PLUGIN_INSTANCE_SECRET');
    $claimedId = (string) ($_SERVER['HTTP_X_PLUGIN_INSTANCE_ID'] ?? '');
    $authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $bearer = preg_match('/\\ABearer ([A-Za-z0-9_-]{43})\\z/D', $authorization, $match) === 1
        ? $match[1]
        : '';

    if (!preg_match('/\\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\\z/D', $expectedId)
        || !preg_match('/\\A[A-Za-z0-9_-]{43}\\z/D', $expectedSecret)) {
        respond(503, ['success' => false, 'error' => 'instance_identity_not_configured']);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || !hash_equals($expectedId, $claimedId)
        || $bearer === ''
        || !hash_equals($expectedSecret, $bearer)) {
        respond(401, ['success' => false, 'error' => 'instance_authentication_failed']);
    }

    respond(200, ['status' => 'ok', 'instance_id' => $expectedId]);
}

if ($path === '/healthz' || $path === '/api/health') {
    $db = database();
    ensureCourseTable($db);
    respond(200, ['success' => true, 'data' => [
        'service' => 'eduplugin',
        'status' => 'ready',
        'database' => 'connected',
        'shortcode_api' => 'course-list-ready',
        'course_create_api' => 'disabled_pending_core_domain_authorization',
    ]]);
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
$raw = file_get_contents('php://input');
try {
    $payload = json_decode(is_string($raw) ? $raw : '', true, 32, JSON_THROW_ON_ERROR);
} catch (Throwable) {
    respond(400, ['success' => false, 'error' => 'invalid_json']);
}
if (!is_array($payload)) {
    respond(400, ['success' => false, 'error' => 'invalid_payload']);
}

$db = database();
ensureCourseTable($db);

if ($path === '/api/v1/core/shortcodes/render') {
    if (($payload['tag'] ?? null) !== 'course-list') {
        respond(404, ['success' => false, 'error' => 'shortcode_not_found']);
    }
    $html = renderCourseList($db, $identity['subject_id']);
    respond(200, ['success' => true, 'html' => $html]);
}

if (($payload['tag'] ?? null) !== 'course-count') {
    respond(404, ['success' => false, 'error' => 'filter_not_found']);
}
$count = $db->prepare('SELECT COUNT(*) FROM edu_courses WHERE core_owner_user_id = :owner');
$count->execute(['owner' => $identity['subject_id']]);
respond(200, ['success' => true, 'value' => (int) $count->fetchColumn()]);
