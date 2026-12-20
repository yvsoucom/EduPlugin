<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Plugins\EduPlugin\Services\CoreApiClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CoreApiClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = new Application(sys_get_temp_dir());
        $app->instance('config', new Repository([
            'eduplugin' => [
                'core_api' => [
                    'base_url' => 'https://core.example.test',
                    'connect_timeout' => 1,
                    'timeout' => 3,
                ],
            ],
        ]));
        $app->instance(Factory::class, new Factory());
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Http::preventStrayRequests(false);
        Http::swap(new Factory());
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    public function test_it_forwards_the_existing_user_token_to_the_core_me_endpoint(): void
    {
        Http::fake([
            'https://core.example.test/api/v1/auth/me' => Http::response([
                'success' => true,
                'data' => ['id' => 17, 'name' => 'Learner'],
            ]),
        ]);

        $result = (new CoreApiClient())->currentUser('user-token-123');

        self::assertSame(17, $result['id']);
        Http::assertSent(static function (Request $request): bool {
            return $request->method() === 'GET'
                && $request->url() === 'https://core.example.test/api/v1/auth/me'
                && $request->hasHeader('Authorization', 'Bearer user-token-123');
        });
    }

    public function test_it_rejects_non_https_core_api_endpoints(): void
    {
        config(['eduplugin.core_api.base_url' => 'http://core.example.test']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('credential-free HTTPS URL');

        (new CoreApiClient())->currentUser('user-token-123');
    }

    public function test_it_rejects_malformed_domain_identifiers_before_requesting_core(): void
    {
        Http::preventStrayRequests();

        $this->expectException(\\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Core domain identifier.');

        (new CoreApiClient())->domainMembership('../17', 'user-token-123');
    }

    public function test_it_rejects_core_api_redirects(): void
    {
        Http::fake([
            'https://core.example.test/api/v1/auth/me' => Http::response([], 302, [
                'Location' => 'https://attacker.example.test/collect',
            ]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Core API request failed.');

        (new CoreApiClient())->currentUser('user-token-123');
    }
}
