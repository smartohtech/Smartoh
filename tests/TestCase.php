<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        $requiredEnvironment = [
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
            'DATABASE_URL' => '',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '1',
            'DB_USERNAME' => 'smartoh_test_only',
            'DB_PASSWORD' => 'smartoh_test_only',
            'MAIL_MAILER' => 'array',
        ];

        foreach ($requiredEnvironment as $name => $expected) {
            $actual = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
            if ($actual !== $expected) {
                throw new LogicException("Unsafe PHPUnit environment: {$name} must be the test-only value.");
            }
        }

        parent::setUp();

        if (
            !app()->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || DB::connection()->getDriverName() !== 'sqlite'
        ) {
            throw new LogicException('Tests must use the disposable in-memory SQLite database.');
        }

        Http::preventStrayRequests();
        Mail::fake();
    }
}
