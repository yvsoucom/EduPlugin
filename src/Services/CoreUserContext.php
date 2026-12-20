<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use InvalidArgumentException;

/**
 * Minimal Core identity projection. The numeric ID is an opaque reference,
 * never a foreign key to a Core table and never a basis for local role checks.
 */
final class CoreUserContext
{
    public function __construct(
        public readonly int $coreUserId,
        public readonly ?string $displayName = null,
    ) {
        if ($coreUserId < 1) {
            throw new InvalidArgumentException('Core user ID must be positive.');
        }
    }

    /**
     * @param array<string, mixed> $payload Result of CoreApiClient::currentUser()
     */
    public static function fromCorePayload(array $payload): self
    {
        $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new InvalidArgumentException('Core API user payload has no valid ID.');
        }

        $name = $payload['alias_name'] ?? $payload['name'] ?? null;

        return new self($id, is_string($name) ? $name : null);
    }
}
