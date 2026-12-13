<?php

namespace Tests\Unit;

use App\Models\MikroTikDevice;
use App\Services\MikroTik\RouterOsRestClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class RouterOsRestClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.mikrotik.allowed_api_ports' => [443],
        ]);
    }

    public function test_reads_only_allowlisted_routeros_menus_over_authenticated_https(): void
    {
        Http::fake([
            'https://192.168.10.5/rest/system/identity*' => Http::response([['name' => 'edge-01']]),
        ]);

        $records = app(RouterOsRestClient::class)->read($this->device(), 'system/identity');

        $this->assertSame([['name' => 'edge-01']], $records);
        Http::assertSent(function (Request $request): bool {
            $url = parse_url($request->url());

            return ($url['scheme'] ?? null) === 'https'
                && ($url['host'] ?? null) === '192.168.10.5'
                && ($url['path'] ?? null) === '/rest/system/identity'
                && str_contains($url['query'] ?? '', 'name')
                && $request->hasHeader('Authorization', 'Basic ' . base64_encode('readonly:test-password'));
        });
    }

    public function test_rejects_untrusted_destinations_plaintext_ports_and_unapproved_menus_before_request(): void
    {
        $client = app(RouterOsRestClient::class);
        $device = $this->device();

        foreach ([
            [$this->device(['ip_address' => '203.0.113.8']), 'system/identity'],
            [$this->device(['use_ssl' => false]), 'system/identity'],
            [$this->device(['api_port' => 80]), 'system/identity'],
            [$device, 'system/reboot'],
        ] as [$candidate, $menu]) {
            try {
                $client->read($candidate, $menu);
                $this->fail('An unsupported RouterOS request was accepted.');
            } catch (RuntimeException|InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        Http::assertNothingSent();
    }

    public function test_rejects_oversized_routeros_responses(): void
    {
        Http::fake([
            '*' => Http::response(str_repeat('x', 2_097_153), 200),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('response exceeded the configured size limit');

        app(RouterOsRestClient::class)->read($this->device(), 'system/identity');
    }

    private function device(array $overrides = []): MikroTikDevice
    {
        return new MikroTikDevice(array_merge([
            'tenant_id' => 7,
            'name' => 'Test Router',
            'ip_address' => '192.168.10.5',
            'api_port' => 443,
            'api_username' => 'readonly',
            'api_password_encrypted' => encrypt('test-password'),
            'use_ssl' => true,
        ], $overrides));
    }
}
