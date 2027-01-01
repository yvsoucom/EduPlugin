<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

use Yvsou\PluginSdk\DelegationVerifier;
use Yvsou\PluginSdk\PluginApiKernel;
use Plugins\EduPlugin\Services\PluginRegistrationClient;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $registration = new PluginRegistrationClient();
    $verifier = new DelegationVerifier($registration, 'eduplugin');
    $kernel = new PluginApiKernel(
        'eduplugin',
        static fn (string $token, string $scope): array => $verifier->verify($token, $scope),
        [
            'sdk-status' => static fn (array $attributes, string $content, array $claims): string =>
                '<section class="plugin-connection" data-plugin="eduplugin">EduPlugin independent process connected</section>',
        ],
        [],
    );

    $headers = function_exists('getallheaders') ? (array) getallheaders() : [];
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) $headers['Authorization'] = (string) $_SERVER['HTTP_AUTHORIZATION'];
    $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $body = file_get_contents('php://input');
    $result = $kernel->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        $path,
        $headers,
        is_string($body) ? $body : '',
    );
} catch (Throwable $exception) {
    error_log('eduplugin plugin API initialization/request failure: ' . $exception->getMessage());
    $result = ['status' => 503, 'body' => ['error' => 'plugin_api_unavailable']];
}

http_response_code($result['status']);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
echo json_encode($result['body'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
