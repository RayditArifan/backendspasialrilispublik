<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = (string) $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        // Guard keras sebelum RefreshDatabase/DatabaseTransactions menyentuh database utama
        if ($connection === 'pgsql' && (strcasecmp($database, 'Sinergi_spasial') === 0 || ! str_contains(strtolower($database), 'test'))) {
            throw new RuntimeException(
                "PHPUnit safety guard: dilarang menjalankan pengujian di database '{$database}'. Gunakan database testing (backendspasial_testing)."
            );
        }

        return $app;
    }

    public function actingAs(Authenticatable $user, $driver = null)
    {
        $driver = $driver ?: 'api';

        auth('api')->setUser($user);
        auth('sanctum')->setUser($user);

        return parent::actingAs($user, $driver);
    }
}
