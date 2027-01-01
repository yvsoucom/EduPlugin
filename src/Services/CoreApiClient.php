<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use RuntimeException;
use Yvsou\\PluginSdk\\DelegationVerifier;

/** Signed, registration-bound Core API access. Browser user tokens are never accepted here. */
final class CoreApiClient
{
    public function __construct(private readonly ?PluginRegistrationClient $registration = null) {}

    /** @return array<string,mixed> */
    public function identity(): array
    {
        return $this->request('GET', '/api/v1/plugins/core/identity');
    }

    /** @return array<string,mixed> */
    public function posts(): array
    {
        return $this->request('GET', '/api/v1/plugins/core/posts');
    }

    /** @return array<string,mixed> */
    public function introspectUserDelegation(string $delegationToken): array
    {
        $client = $this->registration ?? new PluginRegistrationClient();
        return $client->introspectDelegation('eduplugin', $delegationToken);
    }

    /** @return array{subject_id:int,plugin:string,scopes:list<string>,expires_at:string} */
    public function verifyUserDelegation(string $delegationToken, string $requiredScope): array
    {
        $client = $this->registration ?? new PluginRegistrationClient();
        return (new DelegationVerifier($client, 'eduplugin'))->verify($delegationToken, $requiredScope);
    }

    /** @return array<string,mixed> */
    public function currentUser(): array
    {
        throw new RuntimeException('Core API delegation is unavailable for user-profile access; the approved plugin API does not expose that route.');
    }

    /** @return array<string,mixed> */
    public function domainMembership(string $domainId): array
    {
        if (preg_match('/\A(?:[0-9]+\.)*[0-9]+\z/D', $domainId) !== 1) {
            throw new \InvalidArgumentException('Invalid Core domain identifier.');
        }
        throw new RuntimeException('Core API delegation is unavailable for domain membership; the approved plugin API does not expose that route.');
    }

    /** @return array<string,mixed> */
    private function request(string $method, string $path): array
    {
        $client = $this->registration ?? new PluginRegistrationClient();
        $credential = $client->issueCredential();
        $token = $credential['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new RuntimeException('Core did not issue a plugin-bound bearer credential.');
        }
        return $client->signedRequest($method, $path, '', $token);
    }
}
