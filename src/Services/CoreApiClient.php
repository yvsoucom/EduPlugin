<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Fail-closed placeholder for the future Core delegation transport.
 *
 * Ordinary browser/Core user bearer tokens must never be passed into this
 * plugin process. The isolated runtime identity and Core delegation protocol
 * are not implemented yet, so no Core API request is currently permitted.
 */
final class CoreApiClient
{
    /**
     * Resolve the subject from a runtime-bound Core delegation.
     *
     * @return array<string, mixed>
     */
    public function currentUser(): array
    {
        throw new RuntimeException(
            'Core API delegation is unavailable until the isolated plugin identity is provisioned.'
        );
    }

    /**
     * Resolve current Core membership using the same request-scoped delegation.
     *
     * @return array<string, mixed>
     */
    public function domainMembership(string $domainId): array
    {
        if (preg_match('/\A(?:[0-9]+\.)*[0-9]+\z/D', $domainId) !== 1) {
            throw new InvalidArgumentException('Invalid Core domain identifier.');
        }

        throw new RuntimeException(
            'Core API delegation is unavailable until the isolated plugin identity is provisioned.'
        );
    }
}
