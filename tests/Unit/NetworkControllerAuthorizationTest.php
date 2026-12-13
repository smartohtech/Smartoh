<?php

namespace Tests\Unit;

use App\Http\Controllers\NetworkController;
use App\Models\MikroTikDevice;
use App\Models\User;
use App\Services\MikroTik\MikroTikService;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class NetworkControllerAuthorizationTest extends TestCase
{
    public function test_client_role_cannot_trigger_router_connection_checks(): void
    {
        $client = new User(['role' => 'client', 'tenant_id' => 1]);
        Auth::shouldReceive('user')->once()->andReturn($client);

        $this->expectException(HttpException::class);
        app(NetworkController::class)->testConnection(
            new MikroTikDevice(['tenant_id' => 1]),
            app(MikroTikService::class)
        );
    }
}
