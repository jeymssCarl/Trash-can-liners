<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

abstract class DatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Run php -d extension=pdo_sqlite vendor/bin/phpunit for isolated database tests.');
        }

        // Each test starts with its own blank connection. No database reset commands.
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::scalar('PRAGMA foreign_keys'));
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    }
}
