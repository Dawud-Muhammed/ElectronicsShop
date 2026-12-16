<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Verify isolation before RefreshDatabase runs migrations or resets any tables. */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (! $app->environment('testing')
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.database') !== 'electronics_test'
            || config('database.connections.pgsql.url')) {
            throw new \RuntimeException('Tests require the isolated electronics_test PostgreSQL database. Clear cached configuration before running tests.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }
}
