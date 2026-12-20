<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;
use Plugins\EduPlugin\Services\EduPluginDatabase;
use RuntimeException;

final class EduPluginDatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = new Application(sys_get_temp_dir());
        $app->instance('config', new Repository([
            'database' => [
                'default' => 'mysql',
                'connections' => [
                    'mysql' => [
                        'driver' => 'mysql',
                        'host' => 'db.internal',
                        'port' => 3306,
                        'database' => 'core',
                        'username' => 'core_user',
                    ],
                    'eduplugin' => [
                        'driver' => 'mysql',
                        'host' => 'db.internal',
                        'port' => 3306,
                        'database' => 'core',
                        'username' => 'edu_user',
                    ],
                ],
            ],
            'eduplugin' => [
                'database' => ['connection' => 'eduplugin'],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\Facade::clearResolvedInstances();
        \Illuminate\Support\Facades\Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    public function test_it_rejects_the_core_default_connection(): void
    {
        config(['eduplugin.database.connection' => 'mysql']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('non-default dedicated');

        (new EduPluginDatabase())->connection();
    }

    public function test_it_rejects_the_same_mysql_database_even_with_a_different_user(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('physically separate');

        (new EduPluginDatabase())->connection();
    }

    public function test_it_rejects_a_shared_database_principal(): void
    {
        config([
            'database.connections.eduplugin.database' => 'education',
            'database.connections.eduplugin.username' => 'core_user',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('physically separate');

        (new EduPluginDatabase())->connection();
    }

    public function test_it_rejects_sqlite_in_memory_storage(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite',
                'database' => '/tmp/core.sqlite',
            ],
            'database.connections.eduplugin' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('absolute file path');

        (new EduPluginDatabase())->connection();
    }
}
