<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use Yvsou\\PluginSdk\\RegistrationClient;

/**
 * Plugin-specific configuration adapter around the shared protocol client.
 * Registration, polling, identity persistence, receipt verification and signed
 * Core requests are implemented by the reusable SDK.
 */
final class PluginRegistrationClient extends RegistrationClient
{
    public function __construct(?string $baseUrl = null, ?string $statePath = null, ?string $corePublicKey = null)
    {
        $statePath ??= (string) (getenv('PLUGIN_IDENTITY_FILE')
            ?: dirname(__DIR__, 2) . '/storage/plugin-identity.json');

        parent::__construct($baseUrl, $statePath, $corePublicKey);
    }
}
