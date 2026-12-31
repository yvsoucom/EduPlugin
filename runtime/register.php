<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once dirname(__DIR__) . '/src/Services/PluginRegistrationClient.php';

use Plugins\\EduPlugin\\Services\\PluginRegistrationClient;

$mode = $argv[1] ?? 'poll';
$scopes = array_values(array_filter(array_map('trim', explode(',', (string) (getenv('PLUGIN_REQUESTED_SCOPES') ?: 'identity.read,posts.read')))));
$client = new PluginRegistrationClient();

try {
    if ($mode === 'register') {
        $registration = $client->register([
            'display_name' => getenv('PLUGIN_DISPLAY_NAME') ?: 'EduPlugin',
            'description' => getenv('PLUGIN_DESCRIPTION') ?: 'Independent EduPlugin application',
            'version' => getenv('PLUGIN_VERSION') ?: 'development',
            'operator' => getenv('PLUGIN_OPERATOR') ?: '',
            'deployment_type' => getenv('PLUGIN_DEPLOYMENT_TYPE') ?: 'remote',
            'requested_scopes' => $scopes,
        ]);
    } elseif ($mode === 'poll') {
        $registration = $client->poll();
    } else {
        throw new InvalidArgumentException('Usage: php runtime/register.php register|poll');
    }

    fwrite(STDOUT, json_encode([
        'registration_id' => $registration['registration_id'] ?? null,
        'status' => $registration['status'] ?? 'unknown',
        'approved_scopes' => $registration['approved_scopes'] ?? [],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, 'Plugin registration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
