<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Narrow client for Core-owned identity and membership data.
 *
 * The caller supplies the current user's existing Core bearer token for each
 * request. This class never stores, caches, logs, or persists that token.
 */
final class CoreApiClient
{
    /**
     * Resolve the authenticated Core user. Core remains authoritative for
     * identity and authorization; callers should persist only data['id'] as
     * an opaque core_user_id reference in EduPlugin-owned records.
     *
     * @return array<string, mixed>
     */
    public function currentUser(string $userBearerToken): array
    {
        return $this->get('/api/v1/auth/me', $userBearerToken);
    }

    /**
     * Ask Core whether the current user belongs to a Core domain.
     *
     * This is a Core-owned authorization decision, not a plugin-side guess.
     *
     * @return array<string, mixed>
     */
    public function domainMembership(string $domainId, string $userBearerToken): array
    {
        if (preg_match('/\A(?:[0-9]+\.)*[0-9]+\z/D', $domainId) !== 1) {
            throw new InvalidArgumentException('Invalid Core domain identifier.');
        }

        return $this->get('/api/v1/domains/' . rawurlencode($domainId) . '/membership', $userBearerToken);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path, string $userBearerToken): array
    {
        if ($userBearerToken === '' || strlen($userBearerToken) > 8192
            || preg_match('/\A[A-Za-z0-9._~+\/=-]+\z/D', $userBearerToken) !== 1) {
            throw new InvalidArgumentException('A valid current-user bearer token is required.');
        }

        $baseUrl = config('eduplugin.core_api.base_url');
        if (!is_string($baseUrl) || $baseUrl === '') {
            throw new RuntimeException('Core API endpoint is not configured.');
        }

        $parts = parse_url($baseUrl);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)) {
            throw new RuntimeException('Core API endpoint must be a credential-free HTTPS URL.');
        }

        $baseUrl = rtrim($baseUrl, '/');
        $connectTimeout = max(1, (int) config('eduplugin.core_api.connect_timeout', 2));
        $timeout = max($connectTimeout, (int) config('eduplugin.core_api.timeout', 5));

        try {
            $response = Http::acceptJson()
                ->withToken($userBearerToken)
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->withOptions(['allow_redirects' => false])
                ->get($baseUrl . $path);

            return $this->decodeSuccessfulResponse($response);
        } catch (Throwable) {
            // Do not include request headers, URL query data, or bearer tokens
            // in exception messages returned to controllers or application logs.
            throw new RuntimeException('Core API request failed.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeSuccessfulResponse(Response $response): array
    {
        if ($response->redirect()) {
            throw new RuntimeException('Core API redirects are not accepted.');
        }

        if (!$response->successful()) {
            throw new RuntimeException('Core API rejected the request (HTTP ' . $response->status() . ').');
        }

        $payload = $response->json();
        if (!is_array($payload) || ($payload['success'] ?? false) !== true
            || !is_array($payload['data'] ?? null)) {
            throw new RuntimeException('Core API returned an invalid response.');
        }

        return $payload['data'];
    }
}
