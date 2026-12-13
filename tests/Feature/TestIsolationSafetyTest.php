<?php

namespace Tests\Feature;

use App\Models\MikroTikDevice;
use App\Models\Tenant;
use App\Services\MikroTik\MikroTikService;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

class TestIsolationSafetyTest extends TestCase
{
    public function test_database_is_a_disposable_in_memory_sqlite_connection(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
    }

    public function test_external_database_connections_are_blocked(): void
    {
        $this->expectException(LogicException::class);

        DB::connection('pgsql');
    }

    public function test_file_backed_sqlite_connections_are_blocked(): void
    {
        config(['database.connections.unsafe_sqlite' => [
            'driver' => 'sqlite',
            'database' => database_path('database.sqlite'),
            'prefix' => '',
        ]]);

        try {
            $this->expectException(LogicException::class);
            DB::connection('unsafe_sqlite');
        } finally {
            DB::purge('unsafe_sqlite');
            config(['database.connections.unsafe_sqlite' => null]);
        }
    }

    public function test_unfaked_http_requests_are_blocked(): void
    {
        $this->expectException(StrayRequestException::class);

        Http::get('https://smartoh-test-only.invalid');
    }

    public function test_mikrotik_connection_attempts_are_blocked_during_tests(): void
    {
        $tenant = Tenant::create([
            'name' => 'Socket Isolation Test ISP',
            'status' => 'active',
        ]);
        $router = MikroTikDevice::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Public IP must not be contacted',
            'ip_address' => '8.8.8.8',
            'api_port' => 443,
            'api_username' => 'test-only',
            'api_password_encrypted' => encrypt('test-only'),
            'is_online' => true,
        ]);

        $result = app(MikroTikService::class)->testConnection($router);

        $this->assertFalse($result['success']);
        $this->assertSame('Router connections are disabled during automated tests.', $result['message']);
    }
}
