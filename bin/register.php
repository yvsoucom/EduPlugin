#!/usr/bin/env php
<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Plugins\EduPlugin\Services\PluginRegistrationClient;

$client = new PluginRegistrationClient();
$result = $client->register([
    'display_name' => 'EduPlugin',
    'description' => 'Independent education plugin',
    'version' => getenv('PLUGIN_VERSION') ?: '1.0.0',
    'operator' => getenv('PLUGIN_OPERATOR') ?: 'Plugin operator',
    'deployment_type' => getenv('PLUGIN_DEPLOYMENT_TYPE') ?: 'remote',
    'requested_scopes' => ['shortcodes.render', 'filters.apply'],
]);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
