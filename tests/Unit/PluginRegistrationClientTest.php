<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Plugins\EduPlugin\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\EduPlugin\Services\PluginRegistrationClient;

final class PluginRegistrationClientTest extends TestCase
{
    private string $directory;
    private string $path;
    private string $corePublic;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/edu-plugin-identity-' . bin2hex(random_bytes(8));
        $this->path = $this->directory . '/identity.json';
        $pair = sodium_crypto_sign_keypair();
        $this->corePublic = rtrim(strtr(base64_encode(sodium_crypto_sign_publickey($pair)), '+/', '-_'), '=');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        @rmdir($this->directory);
    }

    public function test_identity_is_generated_durably_and_reused_after_restart(): void
    {
        $first = new PluginRegistrationClient('https://core.example.test', $this->path, $this->corePublic);
        $keyId = $first->keyId();
        self::assertFileExists($this->path);
        self::assertSame(0600, fileperms($this->path) & 0777);

        unset($first);
        $second = new PluginRegistrationClient('https://core.example.test', $this->path, $this->corePublic);
        self::assertSame($keyId, $second->keyId());
    }

    public function test_non_https_core_origin_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        new PluginRegistrationClient('http://core.example.test', $this->path, $this->corePublic);
    }

    public function test_invalid_pinned_core_key_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        new PluginRegistrationClient('https://core.example.test', $this->path, 'not-a-key');
    }
}
