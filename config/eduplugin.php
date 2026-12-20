<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

return [
    /*
     * This config is consumed only by the separately deployed EduPlugin
     * service. Never register this package's provider in the Core process.
     */
    'core_api' => [
        'base_url' => env('EDUPLUGIN_CORE_API_URL'),
        'connect_timeout' => 2,
        'timeout' => 5,
    ],

    'database' => [
        // Must name a dedicated connection defined by the isolated service.
        // Never set this to Laravel's default/Core connection.
        'connection' => env('EDUPLUGIN_DB_CONNECTION', 'eduplugin'),
    ],
];
