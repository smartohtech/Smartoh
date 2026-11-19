<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add configurable monthly router unlock entitlement to SaaS Plans
        if (Schema::hasTable('saas_plans') && !Schema::hasColumn('saas_plans', 'monthly_router_unlocks')) {
            Schema::table('saas_plans', function (Blueprint $table) {
                $table->unsignedInteger('monthly_router_unlocks')->default(150)->after('trial_days');
            });

            // Backfill default entitlements for existing plans
            DB::table('saas_plans')->where('slug', 'starter')->update(['monthly_router_unlocks' => 150]);
            DB::table('saas_plans')->where('slug', 'pro')->update(['monthly_router_unlocks' => 350]);
            DB::table('saas_plans')->where('slug', 'enterprise')->update(['monthly_router_unlocks' => 1000]);
        }

        // 2. Persistent Billing-Cycle Entitlement Ledger per Tenant & Subscription Cycle
        Schema::create('router_unlock_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('saas_subscriptions')->cascadeOnDelete();
            $table->foreignId('saas_plan_id')->constrained('saas_plans');
            $table->string('cycle_key', 120);
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->string('status', 30)->default('active')->index(); // active, closed, suspended, cancelled
            $table->unsignedInteger('base_allowance')->default(150);
            $table->unsignedInteger('custom_limit_override')->nullable();
            $table->integer('bonus_allowance')->default(0);
            $table->unsignedInteger('reserved_count')->default(0);
            $table->unsignedInteger('successful_unlocks_count')->default(0);
            $table->unsignedInteger('failed_attempts_count')->default(0);
            $table->unsignedInteger('automatic_retries_count')->default(0);
            $table->unsignedInteger('non_billable_ops_count')->default(0);
            $table->timestamp('exhausted_at')->nullable();
            $table->timestamp('reset_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'subscription_id', 'cycle_key'], 'ru_cycles_tenant_sub_key_unique');
            $table->index(['tenant_id', 'status']);
            $table->index(['period_start', 'period_end']);
        });

        // 3. Persistent Router Unlock Operations & Usage Ledger (with Idempotency)
        Schema::create('router_unlock_operations', function (Blueprint $table) {
            $table->id();
            $table->string('operation_id', 64)->unique();
            $table->string('idempotency_key', 120);
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('saas_subscriptions')->nullOnDelete();
            $table->foreignId('subscription_cycle_id')->nullable()->constrained('router_unlock_cycles')->nullOnDelete();
            $table->unsignedBigInteger('router_device_id')->nullable()->index();
            $table->string('router_device_type', 40)->default('device'); // device, client_router, standalone
            $table->string('router_serial_number', 120)->nullable()->index();
            $table->string('mac_address', 64)->nullable()->index();
            $table->string('manufacturer', 100)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('operation_type', 50)->index();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('technician_name', 120)->nullable();
            $table->unsignedBigInteger('parent_operation_id')->nullable()->index();
            $table->boolean('is_automatic_retry')->default(false);
            $table->unsignedInteger('retry_count')->default(0);
            $table->boolean('quota_eligible')->default(false);
            $table->boolean('quota_reserved')->default(false);
            $table->boolean('quota_deducted')->default(false)->index();
            $table->boolean('repeat_recovery_exempt')->default(false);
            $table->string('exemption_reason', 255)->nullable();
            $table->string('status', 40)->default('pending')->index();
            $table->string('operation_result', 255)->nullable();
            $table->text('failure_reason')->nullable();
            $table->string('recovery_protocol', 50)->nullable();
            $table->json('hotspot_config')->nullable();
            $table->json('device_snapshot')->nullable();
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key'], 'ru_ops_tenant_idempotency_unique');
            $table->index(['tenant_id', 'subscription_cycle_id', 'status'], 'ru_ops_tenant_cycle_status_idx');
            $table->index(['tenant_id', 'router_serial_number'], 'ru_ops_tenant_serial_idx');
            $table->index(['tenant_id', 'mac_address'], 'ru_ops_tenant_mac_idx');
        });

        // 4. Super Admin Entitlement & Quota Adjustment Audit Ledger
        Schema::create('router_unlock_quota_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('saas_plan_id')->nullable()->constrained('saas_plans')->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('saas_subscriptions')->nullOnDelete();
            $table->foreignId('subscription_cycle_id')->nullable()->constrained('router_unlock_cycles')->nullOnDelete();
            $table->foreignId('admin_user_id')->constrained('users');
            $table->string('admin_name', 120);
            $table->string('adjustment_type', 60)->index();
            $table->integer('previous_limit')->nullable();
            $table->integer('new_limit')->nullable();
            $table->integer('delta_amount')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['saas_plan_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('router_unlock_quota_adjustments');
        Schema::dropIfExists('router_unlock_operations');
        Schema::dropIfExists('router_unlock_cycles');

        if (Schema::hasTable('saas_plans') && Schema::hasColumn('saas_plans', 'monthly_router_unlocks')) {
            Schema::table('saas_plans', function (Blueprint $table) {
                $table->dropColumn('monthly_router_unlocks');
            });
        }
    }
};
