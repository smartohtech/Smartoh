<?php

namespace App\Console\Commands;

use App\Services\RouterUnlock\RouterUnlockEntitlementService;
use Illuminate\Console\Command;

class ResetRouterUnlockCyclesCommand extends Command
{
    protected $signature = 'saas:reset-router-unlock-cycles';

    protected $description = 'Close ended ISP subscription router-unlock cycles (no carry-forward) and initialize fresh billing-cycle allowances.';

    public function handle(RouterUnlockEntitlementService $entitlements): int
    {
        $result = $entitlements->processScheduledCycleResets();

        $this->info(sprintf(
            'Router unlock billing cycles synchronized: %d closed, %d initialized.',
            $result['cycles_closed'],
            $result['cycles_initialized']
        ));

        return self::SUCCESS;
    }
}
