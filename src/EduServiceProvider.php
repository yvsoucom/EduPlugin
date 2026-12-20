<?php
/**
 * SPDX-FileCopyrightText: (c) 2025 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * EduPlugin is intentionally inert until its isolated runtime and REST
 * integration are implemented and independently verified.
 */

namespace Plugins\\EduPlugin;

use Illuminate\\Support\\ServiceProvider;

/**
 * Legacy EduPlugin provider.
 *
 * Do not load the legacy routes, views, or migrations into the Core process.
 * The legacy models use Laravel's default database connection and therefore
 * are not safe to register in Core. A future isolated runtime must provide an
 * explicit plugin-owned database connection and a REST-only Core client before
 * any application functionality is enabled.
 */
class EduServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Deliberately empty: no Core bindings, credentials, or DB connections.
    }

    public function boot()
    {
        // Fail closed. In particular, do not call loadRoutesFrom(),
        // loadViewsFrom(), or loadMigrationsFrom() for the legacy application.
    }
}
