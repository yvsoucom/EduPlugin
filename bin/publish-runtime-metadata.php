#!/usr/bin/env php
<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

use Plugins\EduPlugin\Services\PluginRegistrationClient;

require dirname(__DIR__) . '/vendor/autoload.php';

$endpoint = rtrim((string) getenv('PLUGIN_PUBLIC_BASE_URL'), '/');
$parts = parse_url($endpoint);
if (!$parts || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
    || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
    || (isset($parts['path']) && $parts['path'] !== '')) {
    fwrite(STDERR, "PLUGIN_PUBLIC_BASE_URL must be an HTTPS origin.\n");
    exit(2);
}

$client = new PluginRegistrationClient();
$registration = $client->poll();
if (!in_array($registration['status'] ?? null, ['registered', 'enabled', 'disabled'], true)) {
    fwrite(STDERR, "Registration must be approved before publishing the endpoint.\n");
    exit(3);
}

$result = $client->updateRuntimeMetadata([
    'namespace' => 'eduplugin',
    'endpoint' => $endpoint,
    'version' => getenv('PLUGIN_VERSION') ?: '1.0.0',
]);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
