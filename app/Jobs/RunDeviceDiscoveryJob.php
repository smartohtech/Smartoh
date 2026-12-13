<?php

namespace App\Jobs;

use App\Models\DiscoveryJob;
use App\Models\MikroTikDevice;
use App\Models\OLTDevice;
use App\Services\UDIE\Collectors\MikroTikCollector;
use App\Services\MikroTik\MikroTikService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RunDeviceDiscoveryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $discoveryJobId
    ) {}

    public function handle(
        MikroTikCollector $mikrotikCollector,
        MikroTikService $mikroTikService
    ): void
    {
        $job = DiscoveryJob::find($this->discoveryJobId);
        if (!$job) return;

        $job->update([
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            $discoveredCount = 0;
            $identifiedCount = 0;
            $tenantId = $job->tenant_id;

            if (!app()->environment(['local', 'testing']) && !config('services.mikrotik.live_readonly_enabled')) {
                $message = 'Live RouterOS discovery is disabled pending management-network validation. No demonstration inventory was generated.';
                $job->update([
                    'status' => 'failed',
                    'completed_at' => now(),
                    'error_message' => $message,
                ]);
                Log::warning("UDIE Discovery Job #{$job->id} was not run: {$message}");

                return;
            }

            // 1. Discover via MikroTik routers. Production snapshots are read-only and bounded.
            $routers = MikroTikDevice::where('tenant_id', $tenantId)->get();
            $errors = [];
            foreach ($routers as $r) {
                try {
                    $snapshot = app()->environment(['local', 'testing'])
                        ? [
                            'model' => $r->model,
                            'version' => $r->routeros_version,
                            'leases' => [
                                ['address' => '192.168.88.245', 'mac-address' => '48:8D:36:1A:2B:3C', 'host-name' => 'RB4011-Edge', 'interface' => 'ether2'],
                                ['address' => '192.168.88.246', 'mac-address' => '50:D4:F7:99:88:77', 'host-name' => 'Archer_C6', 'interface' => 'ether3'],
                            ],
                        ]
                        : $mikroTikService->collectReadOnlySnapshot($r);

                    $res = $mikrotikCollector->collectFromRouter($r, $snapshot);
                    $discoveredCount += 1 + ($res['downstream_discovered'] ?? 0);
                    $identifiedCount += 1 + ($res['downstream_discovered'] ?? 0);
                } catch (\Throwable $exception) {
                    $errors[] = "{$r->name}: RouterOS read-only discovery failed.";
                    Log::warning('UDIE RouterOS discovery failed.', [
                        'tenant_id' => $tenantId,
                        'router_id' => $r->id,
                        'exception' => $exception::class,
                    ]);
                }
            }

            // No vendor protocol has been verified for OLT collection; never ingest generated ONUs.
            $olts = OLTDevice::where('tenant_id', $tenantId)->get();
            if ($olts->isNotEmpty()) {
                $errors[] = "{$olts->count()} OLT device(s) skipped: no verified vendor read-only collector is configured.";
            }

            $status = $discoveredCount > 0 || ($routers->isEmpty() && $olts->isEmpty()) ? 'completed' : 'failed';
            $message = $errors === [] ? null : implode(' ', $errors);
            $job->update([
                'status' => $status,
                'completed_at' => now(),
                'devices_discovered_count' => $discoveredCount,
                'devices_identified_count' => $identifiedCount,
                'error_message' => $message,
            ]);

            Log::info("UDIE Discovery Job #{$job->id} finished with status {$status}: {$discoveredCount} discovered.");
        } catch (\Throwable $e) {
            $job->update([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => $e->getMessage(),
            ]);
            Log::error("UDIE Discovery Job #{$job->id} failed: " . $e->getMessage());
        }
    }
}
