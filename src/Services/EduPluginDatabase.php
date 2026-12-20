<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Explicit access to the isolated EduPlugin database only.
 *
 * No model or service should use DB::table(), DB::connection() with an
 * implicit/default name, or Eloquent's default connection.
 */
final class EduPluginDatabase
{
    public function connection(): Connection
    {
        $name = config('eduplugin.database.connection');
        $defaultName = config('database.default');

        if (!is_string($name) || $name === '' || !is_string($defaultName)
            || $name === $defaultName) {
            throw new RuntimeException('EduPlugin requires a non-default dedicated database connection.');
        }

        $plugin = config('database.connections.' . $name);
        $core = config('database.connections.' . $defaultName);

        if (!is_array($plugin) || !is_array($core)) {
            throw new RuntimeException('EduPlugin or Core database connection is not configured.');
        }

        $driver = strtolower((string) ($plugin['driver'] ?? ''));
        if (!in_array($driver, ['sqlite', 'mysql', 'mariadb', 'pgsql'], true)) {
            throw new RuntimeException('Unsupported EduPlugin database driver.');
        }

        if ($driver === 'sqlite') {
            $path = (string) ($plugin['database'] ?? '');
            if ($path === '' || $path === ':memory:' || !str_starts_with($path, DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('EduPlugin SQLite storage must use a dedicated absolute file path.');
            }
        }

        if ($this->sameDatabaseTarget($plugin, $core, $driver)) {
            throw new RuntimeException('EduPlugin database must be physically separate from the Core database.');
        }

        return DB::connection($name);
    }

    /**
     * @param array<string, mixed> $plugin
     * @param array<string, mixed> $core
     */
    private function sameDatabaseTarget(array $plugin, array $core, string $driver): bool
    {
        if (strtolower((string) ($core['driver'] ?? '')) !== $driver) {
            return false;
        }

        if ($driver === 'sqlite') {
            $pluginPath = $this->normalizePath((string) ($plugin['database'] ?? ''));
            $corePath = $this->normalizePath((string) ($core['database'] ?? ''));

            if ($pluginPath === '' || $pluginPath === ':memory:' || $corePath === '') {
                return true;
            }

            if ($pluginPath === $corePath) {
                return true;
            }

            $pluginStat = @stat($pluginPath);
            $coreStat = @stat($corePath);

            return is_array($pluginStat) && is_array($coreStat)
                && ($pluginStat['dev'] ?? null) === ($coreStat['dev'] ?? null)
                && ($pluginStat['ino'] ?? null) === ($coreStat['ino'] ?? null);
        }

        $pluginHost = strtolower((string) ($plugin['host'] ?? ''));
        $coreHost = strtolower((string) ($core['host'] ?? ''));
        $pluginPort = (string) ($plugin['port'] ?? '');
        $corePort = (string) ($core['port'] ?? '');
        $pluginDatabase = (string) ($plugin['database'] ?? '');
        $coreDatabase = (string) ($core['database'] ?? '');

        if ($pluginHost === $coreHost && $pluginPort === $corePort
            && $pluginDatabase !== '' && $pluginDatabase === $coreDatabase) {
            return true;
        }

        $pluginUser = (string) ($plugin['username'] ?? '');
        $coreUser = (string) ($core['username'] ?? '');

        // A separate schema is not enough: the isolated service must also use
        // a distinct restricted database principal.
        return $pluginUser === '' || $coreUser === '' || hash_equals($pluginUser, $coreUser);
    }

    private function normalizePath(string $path): string
    {
        if ($path === '' || $path === ':memory:') {
            return $path;
        }

        $real = realpath($path);

        return $real !== false ? $real : rtrim($path, DIRECTORY_SEPARATOR);
    }
}
