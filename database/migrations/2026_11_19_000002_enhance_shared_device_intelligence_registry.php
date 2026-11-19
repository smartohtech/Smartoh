<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devices')) {
            Schema::table('devices', function (Blueprint $table) {
                if (!Schema::hasColumn('devices', 'ownership_type')) {
                    $table->string('ownership_type', 40)->default('isp_owned')->after('device_type'); // isp_owned, customer_owned, unknown
                }
                if (!Schema::hasColumn('devices', 'authorization_status')) {
                    $table->string('authorization_status', 40)->default('authorized')->after('status'); // authorized, pending_review, quarantined
                }
                if (!Schema::hasColumn('devices', 'custom_image_path')) {
                    $table->string('custom_image_path', 255)->nullable()->after('tenant_device_model_id');
                }
                if (!Schema::hasColumn('devices', 'last_ip_address')) {
                    $table->string('last_ip_address', 45)->nullable()->after('ip_address');
                }
                if (!Schema::hasColumn('devices', 'last_firmware_version')) {
                    $table->string('last_firmware_version', 100)->nullable()->after('firmware_version');
                }
                if (!Schema::hasColumn('devices', 'encrypted_credentials')) {
                    $table->text('encrypted_credentials')->nullable()->after('notes');
                }
            });
        }

        if (Schema::hasTable('device_models')) {
            Schema::table('device_models', function (Blueprint $table) {
                if (!Schema::hasColumn('device_models', 'hardware_revision')) {
                    $table->string('hardware_revision', 80)->nullable()->after('product_class');
                }
                if (!Schema::hasColumn('device_models', 'min_firmware')) {
                    $table->string('min_firmware', 80)->nullable()->after('hardware_revision');
                }
                if (!Schema::hasColumn('device_models', 'capability_matrix')) {
                    $table->json('capability_matrix')->nullable()->after('capabilities');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('devices')) {
            Schema::table('devices', function (Blueprint $table) {
                $cols = array_filter(
                    ['ownership_type', 'authorization_status', 'custom_image_path', 'last_ip_address', 'last_firmware_version', 'encrypted_credentials'],
                    fn ($col) => Schema::hasColumn('devices', $col)
                );
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('device_models')) {
            Schema::table('device_models', function (Blueprint $table) {
                $cols = array_filter(
                    ['hardware_revision', 'min_firmware', 'capability_matrix'],
                    fn ($col) => Schema::hasColumn('device_models', $col)
                );
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
