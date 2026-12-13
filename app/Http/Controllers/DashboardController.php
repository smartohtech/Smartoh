<?php

namespace App\Http\Controllers;

use App\Models\BillingPlan;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\MikroTikDevice;
use App\Models\NOCIncident;
use App\Models\OLTDevice;
use App\Models\ONTDevice;
use App\Models\Payment;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Services\AI\AIOperationsAssistant;
use App\Services\RouterUnlock\RouterUnlockEntitlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(AIOperationsAssistant $aiAssistant, RouterUnlockEntitlementService $routerUnlockEntitlements)
    {
        $tenantId = app()->bound('current_tenant_id') ? app('current_tenant_id') : null;

        $totalClients = Client::count();
        $activeClients = Client::where('status', 'active')->count();
        $suspendedClients = Client::where('status', 'suspended')->count();
        $expiringClients = Client::where(function ($query) {
            $query->where('status', 'expired')
                ->orWhereBetween('current_cycle_end', [now(), now()->addDays(3)]);
        })
            ->count();
        $overdueClients = Client::where('status', 'overdue')->orWhere('status', 'expired')->count();

        // Hardware Devices
        $mikrotiks = MikroTikDevice::all();
        $olts = OLTDevice::all();
        $totalDevices = $mikrotiks->count() + $olts->count();
        $onlineDevices = $mikrotiks->where('is_online', true)->count() + $olts->where('is_online', true)->count();
        $offlineDevices = $totalDevices - $onlineDevices;
        $offlineAps = max(0, $offlineDevices);

        // NOC & Tickets
        $openIncidents = NOCIncident::whereIn('status', ['open', 'investigating'])->count();
        $openTickets = SupportTicket::whereIn('status', ['open', 'in_progress'])->count();

        // Revenue Breakdown
        $completedPayments = Payment::where('status', 'completed');
        $totalRevenue = (float) (clone $completedPayments)->sum('amount');
        $mpesaTotal = (float) (clone $completedPayments)
            ->whereRaw("LOWER(COALESCE(payment_method, '')) LIKE ?", ['%mpesa%'])
            ->sum('amount');
        $cardTotal = (float) (clone $completedPayments)
            ->whereRaw("LOWER(COALESCE(payment_method, '')) LIKE ?", ['%card%'])
            ->sum('amount');
        $cashTotal = max(0, $totalRevenue - $mpesaTotal - $cardTotal);

        $mpesaShare = $totalRevenue > 0 ? round(($mpesaTotal / $totalRevenue) * 100, 1) : 0;
        $cardShare = $totalRevenue > 0 ? round(($cardTotal / $totalRevenue) * 100, 1) : 0;
        $cashShare = $totalRevenue > 0 ? round(($cashTotal / $totalRevenue) * 100, 1) : 0;

        $currentMonthStart = now()->startOfMonth();
        $currentMonthEnd = now()->endOfMonth();
        $previousMonthStart = $currentMonthStart->copy()->subMonth();
        $previousMonthEnd = $currentMonthStart->copy()->subSecond();
        $monthlyRevenue = (float) (clone $completedPayments)
            ->whereBetween('paid_at', [$currentMonthStart, $currentMonthEnd])
            ->sum('amount');
        $previousMonthRevenue = (float) (clone $completedPayments)
            ->whereBetween('paid_at', [$previousMonthStart, $previousMonthEnd])
            ->sum('amount');
        $monthlyRevenueChange = $previousMonthRevenue > 0
            ? round((($monthlyRevenue - $previousMonthRevenue) / $previousMonthRevenue) * 100, 1)
            : null;

        $monthExpression = match (DB::connection()->getDriverName()) {
            'pgsql' => "TO_CHAR(paid_at, 'YYYY-MM')",
            'mysql' => "DATE_FORMAT(paid_at, '%Y-%m')",
            default => "strftime('%Y-%m', paid_at)",
        };
        $monthlyPaymentRows = (clone $completedPayments)
            ->whereBetween('paid_at', [$currentMonthStart->copy()->subMonths(5), $currentMonthEnd])
            ->selectRaw("{$monthExpression} AS month_key")
            ->selectRaw(
                "SUM(CASE WHEN LOWER(COALESCE(payment_method, '')) LIKE ? THEN amount ELSE 0 END) AS mpesa_total,
                 SUM(CASE WHEN LOWER(COALESCE(payment_method, '')) LIKE ? THEN amount ELSE 0 END) AS card_total,
                 SUM(CASE WHEN LOWER(COALESCE(payment_method, '')) NOT LIKE ? AND LOWER(COALESCE(payment_method, '')) NOT LIKE ? THEN amount ELSE 0 END) AS cash_total",
                ['%mpesa%', '%card%', '%mpesa%', '%card%']
            )
            ->groupByRaw($monthExpression)
            ->get()
            ->keyBy('month_key');

        $monthlyRevenueLabels = [];
        $monthlyRevenueSeries = ['mpesa' => [], 'card' => [], 'cash' => []];
        $firstMonth = $currentMonthStart->copy()->subMonths(5);
        for ($offset = 0; $offset < 6; $offset++) {
            $month = $firstMonth->copy()->addMonths($offset);
            $monthRow = $monthlyPaymentRows->get($month->format('Y-m'));
            $monthlyRevenueLabels[] = $month->format('M');
            $monthlyRevenueSeries['mpesa'][] = (float) ($monthRow->mpesa_total ?? 0);
            $monthlyRevenueSeries['card'][] = (float) ($monthRow->card_total ?? 0);
            $monthlyRevenueSeries['cash'][] = (float) ($monthRow->cash_total ?? 0);
        }

        $pendingInvoices = Invoice::whereIn('status', ['unpaid', 'partially_paid'])->first([
            DB::raw('COALESCE(SUM(total_amount), 0) AS total_amount'),
            DB::raw('COALESCE(SUM(paid_amount), 0) AS paid_amount'),
        ]);
        $pendingInvoicesAmount = max(0, (float) $pendingInvoices->total_amount - (float) $pendingInvoices->paid_amount);

        // Recent Activity Lists
        $recentTickets = SupportTicket::with('client')
            ->latest()
            ->limit(5)
            ->get();

        $recentIncidents = NOCIncident::with('technician.user')
            ->latest('started_at')
            ->limit(4)
            ->get();

        $recentPayments = Payment::with(['client', 'invoice'])
            ->latest('created_at')
            ->limit(5)
            ->get();

        // Devices Combined List
        $devicesList = collect();
        foreach ($mikrotiks as $m) {
            $devicesList->push((object)[
                'id' => 'mt-' . $m->id,
                'name' => $m->name,
                'type' => 'MikroTik RouterOS',
                'ip_address' => $m->ip_address,
                'status' => $m->is_online ? 'online' : 'offline',
                'model' => $m->model,
            ]);
        }
        foreach ($olts as $o) {
            $devicesList->push((object)[
                'id' => 'olt-' . $o->id,
                'name' => $o->name,
                'type' => 'Smart GPON OLT',
                'ip_address' => $o->ip_address,
                'status' => $o->is_online ? 'online' : 'offline',
                'model' => $o->model,
            ]);
        }

        // Optical Health
        $opticalHealth = [
            'good' => ONTDevice::where('rx_power_dbm', '>=', -24.0)->count(),
            'warning' => ONTDevice::whereBetween('rx_power_dbm', [-27.0, -24.01])->count(),
            'critical' => ONTDevice::where('rx_power_dbm', '<', -27.0)->count(),
        ];

        // AI Network Telemetry
        $aiInsights = $aiAssistant->scanNetworkHealth($tenantId);

        $tenantsList = Tenant::all();
        $currentTenant = $tenantId ? Tenant::find($tenantId) : auth()->user()?->tenant;
        $tenantSub = $currentTenant?->activeSubscription;
        $tenantUsage = $currentTenant?->usage ?? new \App\Models\TenantUsage();
        $routerUnlockSummary = $currentTenant
            ? $routerUnlockEntitlements->getTenantUsageSummary($currentTenant)
            : null;

        return view('dashboard.index', compact(
            'totalClients',
            'activeClients',
            'suspendedClients',
            'expiringClients',
            'overdueClients',
            'totalDevices',
            'onlineDevices',
            'offlineDevices',
            'offlineAps',
            'openIncidents',
            'openTickets',
            'totalRevenue',
            'monthlyRevenue',
            'monthlyRevenueChange',
            'monthlyRevenueLabels',
            'monthlyRevenueSeries',
            'mpesaTotal',
            'cardTotal',
            'cashTotal',
            'mpesaShare',
            'cardShare',
            'cashShare',
            'pendingInvoicesAmount',
            'recentTickets',
            'recentIncidents',
            'recentPayments',
            'devicesList',
            'opticalHealth',
            'aiInsights',
            'tenantsList',
            'currentTenant',
            'tenantSub',
            'tenantUsage',
            'routerUnlockSummary'
        ));
    }
}
