<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

use Yvsou\PluginSdk\PluginApiKernel;
use Yvsou\PluginSdk\RegistrationClient;

require_once dirname(__DIR__) . '/vendor/autoload.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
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
$plugin = 'eduplugin';

try {
    $client = new RegistrationClient();
    $kernel = new PluginApiKernel(
        $plugin,
        static function (string $token, string $operation) use ($client, $plugin): array {
            $response = $client->introspectDelegation($plugin, $token);
            if (($response['success'] ?? false) !== true
                || ($response['plugin'] ?? null) !== $plugin
                || !is_int($response['subject_id'] ?? null)
                || !is_array($response['scopes'] ?? null)
                || !in_array($operation, $response['scopes'], true)) {
                throw new RuntimeException('Core delegation was rejected.');
            }
            return [
                'plugin' => $response['plugin'],
                'subject_id' => $response['subject_id'],
                'scopes' => $response['scopes'],
                'expires_at' => $response['expires_at'] ?? null,
            ];
        },
        [
            'course-list' => static function (array $attributes, string $content, array $claims): string {
                $db = database();
                ensureCourseTable($db);
                return renderCourseList($db, (int) $claims['subject_id']);
            },
        ],
        [
            'course-count' => static function (mixed $value, array $arguments, array $claims): mixed {
                $db = database();
                ensureCourseTable($db);
                $statement = $db->prepare('SELECT COUNT(*) FROM edu_courses WHERE core_owner_user_id = :owner');
                $statement->execute(['owner' => (string) $claims['subject_id']]);
                return (int) $statement->fetchColumn();
            },
        ],
    );

    $headers = function_exists('getallheaders') ? getallheaders() : [];
    if (!is_array($headers)) $headers = [];
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) $headers['Authorization'] = $_SERVER['HTTP_AUTHORIZATION'];
    $raw = file_get_contents('php://input');
    $result = $kernel->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        is_string($path) ? $path : '/',
        $headers,
        is_string($raw) ? $raw : '',
    );
    http_response_code($result['status']);
    echo json_encode($result['body'], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Plugin API request failed: ' . $error->getMessage());
    respond(503, ['error' => 'plugin_runtime_unavailable']);
}
