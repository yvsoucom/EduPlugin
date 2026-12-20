<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Tests\Unit;

use InvalidArgumentException;
use Plugins\EduPlugin\Services\CoreApiClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CoreApiClientTest extends TestCase
{
    public function test_it_fails_closed_until_a_plugin_bound_delegation_exists(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Core API delegation is unavailable');

        (new CoreApiClient())->currentUser();
    }

    public function test_it_rejects_malformed_domain_identifiers_before_delegation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Core domain identifier.');

        (new CoreApiClient())->domainMembership('../17');
    }

    public function test_it_does_not_permit_core_api_calls_even_for_valid_domain_ids(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Core API delegation is unavailable');

        (new CoreApiClient())->domainMembership('17');
    }
}
