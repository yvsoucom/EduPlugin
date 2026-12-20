<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use RuntimeException;

/**
 * First domain service using the isolated DB and Core REST identity contract.
 *
 * This intentionally exposes only owner-scoped operations. Student/course
 * sharing and instructor grants need a reviewed authorization contract before
 * they are added.
 */
final class CourseService
{
    public function __construct(
        private readonly EduPluginDatabase $database,
        private readonly CoreApiClient $coreApi,
    ) {
    }

    /**
     * Create an education-owned course under a Core domain.
     *
     * @return array<string, mixed>
     */
    public function createForCurrentUser(
        string $coreDomainId,
        string $title,
        string $userBearerToken,
        ?string $description = null
    ): array {
        $coreUser = CoreUserContext::fromCorePayload(
            $this->coreApi->currentUser($userBearerToken)
        );

        $membership = $this->coreApi->domainMembership($coreDomainId, $userBearerToken);
        if (($membership['state'] ?? null) !== 'member') {
            throw new AuthorizationException('Core domain membership is required to create a course.');
        }

        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 255) {
            throw new InvalidArgumentException('Course title must contain 1 to 255 characters.');
        }

        if ($description !== null && mb_strlen($description) > 20000) {
            throw new InvalidArgumentException('Course description is too long.');
        }

        $connection = $this->database->connection();

        return $connection->transaction(function (Connection $connection) use (
            $coreDomainId,
            $coreUser,
            $title,
            $description
        ): array {
            $id = $connection->table('edu_courses')->insertGetId([
                'core_domain_id' => $coreDomainId,
                'core_owner_user_id' => $coreUser->coreUserId,
                'title' => $title,
                'description' => $description,
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $course = $connection->table('edu_courses')->where('id', $id)->first();
            if ($course === null) {
                throw new RuntimeException('Created course could not be reloaded.');
            }

            return (array) $course;
        });
    }

    /**
     * List only courses owned by the authenticated Core user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listOwnedByCurrentUser(string $userBearerToken): array
    {
        $coreUser = CoreUserContext::fromCorePayload(
            $this->coreApi->currentUser($userBearerToken)
        );

        $courses = $this->database->connection()
            ->table('edu_courses')
            ->where('core_owner_user_id', $coreUser->coreUserId)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $membershipByDomain = [];
        foreach ($courses as $course) {
            $domainId = (string) ($course->core_domain_id ?? '');

            // A course without a valid Core domain reference has no
            // authoritative membership boundary. Never treat it as public.
            if ($domainId === '' || array_key_exists($domainId, $membershipByDomain)) {
                continue;
            }

            try {
                $membership = $this->coreApi->domainMembership($domainId, $userBearerToken);
                $membershipByDomain[$domainId] = ($membership['state'] ?? null) === 'member';
            } catch (\\Throwable) {
                // Fail closed for malformed identifiers and Core API failures.
                $membershipByDomain[$domainId] = false;
            }
        }

        return $courses
            ->filter(static function (object $course) use ($membershipByDomain): bool {
                $domainId = (string) ($course->core_domain_id ?? '');

                return $domainId !== '' && ($membershipByDomain[$domainId] ?? false);
            })
            ->map(static fn (object $course): array => (array) $course)
            ->all();
    }

    /**
     * Fetch an owned course. The ID alone is never treated as authorization.
     *
     * @return array<string, mixed>
     */
    public function findOwnedByCurrentUser(int $courseId, string $userBearerToken): array
    {
        if ($courseId < 1) {
            throw new InvalidArgumentException('Invalid course identifier.');
        }

        $coreUser = CoreUserContext::fromCorePayload(
            $this->coreApi->currentUser($userBearerToken)
        );

        $course = $this->database->connection()
            ->table('edu_courses')
            ->where('id', $courseId)
            ->where('core_owner_user_id', $coreUser->coreUserId)
            ->first();

        if ($course === null) {
            // Do not reveal whether a course owned by another user exists.
            throw new AuthorizationException('Course not found or access denied.');
        }

        $domainId = (string) ($course->core_domain_id ?? '');
        if ($domainId === '') {
            throw new AuthorizationException('Course has no valid Core domain authorization boundary.');
        }

        try {
            $membership = $this->coreApi->domainMembership($domainId, $userBearerToken);
        } catch (\\Throwable) {
            throw new AuthorizationException('Core domain membership could not be verified.');
        }

        if (($membership['state'] ?? null) !== 'member') {
            throw new AuthorizationException('Core domain membership is required to access this course.');
        }

        return (array) $course;
    }
}
