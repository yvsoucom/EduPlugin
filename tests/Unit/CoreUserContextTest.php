<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Plugins\EduPlugin\Services\CoreUserContext;

final class CoreUserContextTest extends TestCase
{
    public function test_it_maps_core_identity_to_an_opaque_reference(): void
    {
        $context = CoreUserContext::fromCorePayload([
            'id' => 42,
            'name' => 'Student',
            'alias_name' => 'Learner',
            'email' => 'learner@example.test',
            'role' => 'admin',
        ]);

        self::assertSame(42, $context->coreUserId);
        self::assertSame('Learner', $context->displayName);
        self::assertObjectNotHasProperty('email', $context);
        self::assertObjectNotHasProperty('role', $context);
    }

    public function test_it_rejects_missing_or_invalid_core_user_ids(): void
    {
        foreach ([[], ['id' => 0], ['id' => -1], ['id' => 'not-an-id']] as $payload) {
            try {
                CoreUserContext::fromCorePayload($payload);
                self::fail('Invalid Core identity payload was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
