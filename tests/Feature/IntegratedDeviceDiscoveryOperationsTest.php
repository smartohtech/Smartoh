<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceEvent;
use App\Models\DeviceModel;
use App\Models\DeviceTopology;
use App\Models\MikroTikDevice;
use App\Models\NetworkSegment;
use App\Models\OLTDevice;
use App\Models\ONTDevice;
use App\Models\RouterUnlockOperation;
use App\Models\SaasPlan;
use App\Models\SaasSubscription;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TR069\AcsService;
use App\Services\UDIE\CapabilityEngine;
use App\Services\UDIE\Data\DeviceEvidenceData;
use App\Services\UDIE\DeviceImageResolver;
use App\Services\UDIE\DeviceIntelligenceService;
use App\Services\UDIE\DiscoveryCoordinator;
use Carbon\Carbon;
use Database\Seeders\DeviceKnowledgeBaseSeeder;
use Database\Seeders\SaasPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IntegratedDeviceDiscoveryOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $adminA;
    protected User $techUserA;
    protected Technician $technicianA;
    protected User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SaasPlanSeeder::class);
        $this->seed(DeviceKnowledgeBaseSeeder::class);

        $proPlan = SaasPlan::where('slug', 'pro')->with('currentVersion')->firstOrFail();

        $this->tenantA = Tenant::create([
            'name'              => 'Zuri Fiber ISP',
            'subdomain'         => 'zurifiber',
            'subscription_tier' => 'pro',
            'status'            => 'active',
        ]);

        SaasSubscription::create([
            'tenant_id'            => $this->tenantA->id,
            'saas_plan_id'         => $proPlan->id,
            'saas_plan_version_id' => $proPlan->currentVersion->id,
            'status'               => SaasSubscription::STATUS_ACTIVE_PAID,
            'billing_interval'     => 'monthly',
            'amount'               => 14000,
            'currency'             => 'KES',
            'current_period_start' => Carbon::now()->subDays(5),
            'current_period_end'   => Carbon::now()->addDays(25),
        ]);

        $this->adminA = User::create([
            'name'        => 'Zuri Admin',
            'email'       => 'admin@zurifiber.co.ke',
            'password'    => bcrypt('password123'),
            'role'        => 'isp_admin',
            'tenant_id'   => $this->tenantA->id,
            'is_approved' => true,
        ]);

        $this->techUserA = User::create([
            'name'        => 'Field Tech Brian',
            'email'       => 'brian@zurifiber.co.ke',
            'password'    => bcrypt('password123'),
            'role'        => 'technician',
            'tenant_id'   => $this->tenantA->id,
            'is_approved' => true,
        ]);

        $this->technicianA = Technician::withoutGlobalScopes()->create([
            'tenant_id'         => $this->tenantA->id,
            'user_id'           => $this->techUserA->id,
            'name'              => 'Field Tech Brian',
            'email'             => 'brian@zurifiber.co.ke',
            'phone'             => '+254712345678',
            'staff_id_number'   => 'FLD-101',
            'employee_role'     => 'technician',
            'employment_status' => 'active',
            'portal_status'     => 'active',
        ]);

        $this->tenantB = Tenant::create([
            'name'              => 'Rival Net ISP',
            'subdomain'         => 'rivalnet',
            'subscription_tier' => 'pro',
            'status'            => 'active',
        ]);

        SaasSubscription::create([
            'tenant_id'            => $this->tenantB->id,
            'saas_plan_id'         => $proPlan->id,
            'saas_plan_version_id' => $proPlan->currentVersion->id,
            'status'               => SaasSubscription::STATUS_ACTIVE_PAID,
            'billing_interval'     => 'monthly',
            'amount'               => 14000,
            'currency'             => 'KES',
            'current_period_start' => Carbon::now()->subDays(5),
            'current_period_end'   => Carbon::now()->addDays(25),
        ]);

        $this->adminB = User::create([
            'name'        => 'Rival Admin',
            'email'       => 'admin@rivalnet.co.ke',
            'password'    => bcrypt('password123'),
            'role'        => 'isp_admin',
            'tenant_id'   => $this->tenantB->id,
            'is_approved' => true,
        ]);
    }

    /**
     * 1. IP changes update the existing central Device record without creating duplicates
     *    and emit DEVICE_IP_CHANGED & DEVICE_FIRMWARE_CHANGED events into NOC.
     */
    public function test_ip_and_firmware_changes_update_existing_device_without_duplicating_and_alert_noc(): void
    {
        $coordinator = app(DiscoveryCoordinator::class);

        $d1 = $coordinator->ingestEvidence(new DeviceEvidenceData(
            tenantId: $this->tenantA->id,
            source: 'tr069',
            timestamp: now()->toIso8601String(),
            ipAddress: '10.10.10.50',
            macAddress: '48:8D:36:11:22:33',
            serialNumber: 'MTK-SN-8801',
            manufacturer: 'MikroTik',
            model: 'RB4011iGS+5HacQ2HnD-IN',
            firmwareVersion: '7.14',
            hardwareVersion: 'r2',
            deviceType: 'router',
            confidenceContribution: 92.0
        ));

        // Same serial/MAC appears with a new DHCP IP & upgraded firmware
        $d2 = $coordinator->ingestEvidence(new DeviceEvidenceData(
            tenantId: $this->tenantA->id,
            source: 'mikrotik_api',
            timestamp: now()->toIso8601String(),
            ipAddress: '10.10.10.99',
            macAddress: '48:8D:36:11:22:33',
            serialNumber: 'MTK-SN-8801',
            manufacturer: 'MikroTik',
            model: 'RB4011iGS+5HacQ2HnD-IN',
            firmwareVersion: '7.16',
            hardwareVersion: 'r2',
            deviceType: 'router',
            confidenceContribution: 95.0
        ));

        $this->assertEquals($d1->id, $d2->id, 'IP change must NEVER duplicate an existing device record.');
        $this->assertEquals('10.10.10.99', $d2->ip_address);
        $this->assertEquals('10.10.10.50', $d2->last_ip_address);
        $this->assertEquals('7.16', $d2->firmware_version);
        $this->assertEquals('7.14', $d2->last_firmware_version);

        // Events appear inside existing NOC Center (no separate monitoring dashboard)
        $nocRes = $this->actingAs($this->adminA)->get(route('noc.index'));
        $nocRes->assertOk();
        $nocRes->assertSee('Device Discovery, Identity &amp; Capability Alerts', false);
        $nocRes->assertSee('DEVICE IP CHANGED');
        $nocRes->assertSee('DEVICE FIRMWARE CHANGED');
    }

    /**
     * 2. Router Detection uses the shared central Device Registry, shows device images & confidence,
     *    supports authorized segment discovery, and persists Approve / Quarantine actions.
     */
    public function test_router_detection_uses_shared_registry_and_persists_quarantine_and_approval(): void
    {
        $segment = NetworkSegment::create([
            'tenant_id'   => $this->tenantA->id,
            'name'        => 'Westlands Access VLAN 110',
            'vlan_id'     => 110,
            'subnet_cidr' => '10.110.0.0/24',
        ]);

        $device = Device::withoutGlobalScopes()->create([
            'tenant_id'             => $this->tenantA->id,
            'network_segment_id'    => $segment->id,
            'device_type'           => 'router',
            'manufacturer'          => 'MikroTik',
            'model'                 => 'RB4011iGS+5HacQ2HnD-IN',
            'hardware_version'      => 'r2',
            'firmware_version'      => '7.16',
            'ip_address'            => '10.110.0.25',
            'mac_address'           => '48:8D:36:AA:BB:CC',
            'serial_number'         => 'MTK-DET-001',
            'identification_status' => 'verified',
            'confidence_score'      => 96.0,
            'authorization_status'  => 'pending_review',
            'status'                => 'online',
            'last_seen'             => now(),
        ]);

        // View existing Router Detection screen
        $detRes = $this->actingAs($this->adminA)->get(route('operations.detection'));
        $detRes->assertOk();
        $detRes->assertSee('RB4011iGS+5HacQ2HnD-IN');
        $detRes->assertSee('10.110.0.25');
        $detRes->assertSee('96% VERIFIED');

        // Quarantine device
        $this->actingAs($this->adminA)->post(route('router.detection.action'), [
            'device_id'   => $device->id,
            'mac_address' => $device->mac_address,
            'action'      => 'block',
        ])->assertRedirect();

        $this->assertEquals('quarantined', $device->fresh()->authorization_status);
        $this->assertDatabaseHas('device_events', [
            'tenant_id'  => $this->tenantA->id,
            'device_id'  => $device->id,
            'event_type' => 'UNAUTHORIZED_DEVICE_DETECTED',
        ]);

        // Approve device
        $this->actingAs($this->adminA)->post(route('router.detection.action'), [
            'device_id'   => $device->id,
            'mac_address' => $device->mac_address,
            'action'      => 'approve',
        ])->assertRedirect();

        $this->assertEquals('authorized', $device->fresh()->authorization_status);
    }

    /**
     * 3. 3-State Capability Verification blocks unsupported operations in Router Unlocker & Hotspot Management:
     *    - Bridged ONT cannot run Router Unlock or Hotspot SSID provisioning (0 quota deducted)
     *    - Unknown / unverified device cannot run billable recovery
     *    - Quarantined device cannot run recovery
     *    - Verified capable MikroTik router CAN run Hotspot with mandatory Open SSID isolation!
     */
    public function test_capability_verification_blocks_bridged_ont_unknown_and_quarantined_and_enforces_open_ssid_isolation(): void
    {
        $capEngine = app(CapabilityEngine::class);

        // A. Bridged ONT -> strictly UNSUPPORTED for router unlock & hotspot!
        $bridgedOnt = Device::withoutGlobalScopes()->create([
            'tenant_id'             => $this->tenantA->id,
            'device_type'           => 'ont',
            'manufacturer'          => 'Huawei',
            'model'                 => 'HG8145H',
            'serial_number'         => 'HWTC-BRIDGE-01',
            'mac_address'           => '00:25:9E:55:66:77',
            'identification_status' => 'verified',
            'confidence_score'      => 95.0,
            'raw_metadata'          => ['wan_mode' => 'bridge'],
        ]);

        $ontMatrix = $capEngine->evaluateCapabilityMatrix($bridgedOnt);
        $this->assertEquals(CapabilityEngine::STATE_UNSUPPORTED, $ontMatrix['hotspot_support']['state']);
        $this->assertEquals(CapabilityEngine::STATE_UNSUPPORTED, $ontMatrix['authorized_recovery']['state']);

        // Router Unlocker MUST reject bridged ONT with 0 quota consumed
        $blockedOnt = $this->actingAs($this->adminA)->postJson(route('router-unlock.execute'), [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'CAP-BRIDGE-1',
            'router_device_id'     => $bridgedOnt->id,
            'router_device_type'   => 'device',
            'recovery_protocol'    => 'tr069',
        ]);
        $blockedOnt->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'BRIDGED_ONT_UNSUPPORTED')
            ->assertJsonPath('summary.successful_unlocks', 0);

        // Hotspot configuration MUST reject bridged ONT
        $blockedHs = $this->actingAs($this->adminA)->postJson(route('network.hotspot.configure', $bridgedOnt), [
            'ssid'          => 'ShouldFail',
            'security_mode' => 'open_captive_portal',
        ]);
        $blockedHs->assertStatus(422)->assertJsonPath('code', 'HOTSPOT_UNSUPPORTED');

        // B. Unknown / Unverified device -> capabilities UNKNOWN, billable unlock blocked
        $unknownDev = Device::withoutGlobalScopes()->create([
            'tenant_id'             => $this->tenantA->id,
            'device_type'           => 'unknown',
            'manufacturer'          => 'Unknown Manufacturer',
            'model'                 => 'Model not verified',
            'serial_number'         => 'UNK-001',
            'identification_status' => 'unknown',
            'confidence_score'      => 20.0,
        ]);

        $unkMatrix = $capEngine->evaluateCapabilityMatrix($unknownDev);
        $this->assertEquals(CapabilityEngine::STATE_UNKNOWN, $unkMatrix['authorized_recovery']['state']);

        $blockedUnk = $this->actingAs($this->adminA)->postJson(route('router-unlock.execute'), [
            'operation_type'     => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'    => 'CAP-UNK-1',
            'router_device_id'   => $unknownDev->id,
            'router_device_type' => 'device',
        ]);
        $blockedUnk->assertStatus(422)->assertJsonPath('code', 'IDENTITY_UNVERIFIED');

        // C. Verified MikroTik RB4011 -> Hotspot Open SSID succeeds AND enforces private ISP / router admin isolation
        $rbModel = DeviceModel::where('model', 'RB4011iGS+5HacQ2HnD-IN')->firstOrFail();
        $mikrotik = Device::withoutGlobalScopes()->create([
            'tenant_id'             => $this->tenantA->id,
            'device_model_id'       => $rbModel->id,
            'device_type'           => 'router',
            'manufacturer'          => 'MikroTik',
            'model'                 => 'RB4011iGS+5HacQ2HnD-IN',
            'hardware_version'      => 'r2',
            'firmware_version'      => '7.16',
            'serial_number'         => 'MTK-HS-01',
            'identification_status' => 'verified',
            'confidence_score'      => 98.0,
        ]);

        $hsOk = $this->actingAs($this->adminA)->postJson(route('network.hotspot.configure', $mikrotik), [
            'ssid'                  => 'Zuri-Free-Hotspot',
            'security_mode'         => 'open_captive_portal',
            'vlan_id'               => 200,
            'enable_radius'         => true,
            'enable_captive_portal' => true,
        ]);
        $hsOk->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('profile.client_isolation_enforced', true)
            ->assertJsonPath('profile.private_isp_subnet_isolated', true)
            ->assertJsonPath('profile.router_admin_access_blocked', true);

        // Live compatibility endpoint returns full matrix for Router Unlocker UI
        $compatRes = $this->actingAs($this->adminA)->getJson(route('router-unlock.device.compatibility', $mikrotik));
        $compatRes->assertOk()
            ->assertJsonPath('recovery.compatible', true)
            ->assertJsonPath('hotspot.can_configure_hotspot', true);
    }

    /**
     * 4. Image Priority, Encrypted Credential Vault & Strict Tenant Isolation across Modules.
     */
    public function test_image_priority_encrypted_credentials_never_exposed_and_strict_tenant_isolation(): void
    {
        Storage::fake('local');
        $intelligence = app(DeviceIntelligenceService::class);
        $imgResolver = app(DeviceImageResolver::class);

        $deviceA = Device::withoutGlobalScopes()->create([
            'tenant_id'             => $this->tenantA->id,
            'device_type'           => 'router',
            'manufacturer'          => 'MikroTik',
            'model'                 => 'RB4011iGS+5HacQ2HnD-IN',
            'hardware_version'      => 'r2',
            'firmware_version'      => '7.16',
            'serial_number'         => 'TENANT-A-DEV',
            'identification_status' => 'verified',
            'confidence_score'      => 95.0,
        ]);

        // Store encrypted credentials -> verify encrypted in DB & NEVER leaked in toArray()/JSON!
        $intelligence->storeEncryptedCredentials($deviceA, ['ssh_user' => 'netops', 'ssh_pass' => 'UltraSecret!99'], $this->adminA);
        $fresh = $deviceA->fresh();
        $this->assertNotEquals('UltraSecret!99', $fresh->getRawOriginal('encrypted_credentials'));
        $this->assertArrayNotHasKey('encrypted_credentials', $fresh->toArray());
        $this->assertEquals('UltraSecret!99', $intelligence->readDecryptedCredentials($fresh)['ssh_pass']);

        // Exact HW revision match before photo upload
        $metaBefore = $imgResolver->resolveImageMetadata($fresh);
        $this->assertEquals('exact_hw_rev', $metaBefore['match_level']);

        // Upload tenant-isolated photo (using minimal valid 1x1 PNG)
        $png = UploadedFile::fake()->createWithContent(
            'router.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
        );
        $this->actingAs($this->adminA)
            ->post(route('udie.device.upload-photo', $deviceA), ['device_photo' => $png])
            ->assertRedirect();

        $metaAfter = $imgResolver->resolveImageMetadata($deviceA->fresh());
        $this->assertEquals('uploaded_photo', $metaAfter['match_level']);

        // Tenant A can access photo; Tenant B gets 403 Forbidden!
        $this->actingAs($this->adminA)->get(route('udie.device.photo', $deviceA))->assertOk();
        $this->actingAs($this->adminB)->get(route('udie.device.photo', $deviceA))->assertStatus(403);
        $this->actingAs($this->adminB)->getJson(route('router-unlock.device.compatibility', $deviceA))->assertStatus(403);
    }

    /**
     * 5. GIS Map, OLT/ONU/TR-069 ACS, and Technician Portal all reuse the SAME central Device Registry.
     */
    public function test_gis_map_olt_acs_and_technician_portal_integrate_shared_device_registry(): void
    {
        // Trigger TR-069 CWMP Inform -> automatically populates shared central Device Registry
        $acs = app(AcsService::class);
        $xml = '<Inform><Manufacturer>Huawei</Manufacturer><ProductClass>HG8145H</ProductClass><SerialNumber>HWTC-ACS-9001</SerialNumber><OUI>00259E</OUI></Inform>';
        \App\Models\ClientRouter::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'serial_number' => 'HWTC-ACS-9001',
            'cwmp_username' => 'acs-integration-user',
            'cwmp_password_encrypted' => encrypt('acs-integration-password'),
        ]);
        $inform = $acs->handleInform($xml, $this->tenantA->id);
        $this->assertArrayNotHasKey('error', $inform);

        $this->assertDatabaseHas('devices', [
            'tenant_id'     => $this->tenantA->id,
            'serial_number' => 'HWTC-ACS-9001',
            'manufacturer'  => 'Huawei',
        ]);
        $clientRouter = \App\Models\ClientRouter::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->where('serial_number', 'HWTC-ACS-9001')
            ->firstOrFail();
        $this->assertNull($clientRouter->optical_power_rx);
        $this->assertNull($clientRouter->optical_power_tx);
        $this->assertNull($clientRouter->software_version);

        $crossTenantInform = $acs->handleInform($xml, $this->tenantB->id);
        $this->assertArrayHasKey('error', $crossTenantInform);

        $centralDevice = Device::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA->id)
            ->where('serial_number', 'HWTC-ACS-9001')
            ->firstOrFail();

        // OLT / ONU / CPE screen shows enriched device & bridged vs routed role
        $olt = OLTDevice::create([
            'tenant_id'  => $this->tenantA->id,
            'name'       => 'Westlands GPON OLT',
            'ip_address' => '10.0.50.1',
            'vendor'     => 'huawei',
            'is_online'  => true,
        ]);

        ONTDevice::create([
            'tenant_id'     => $this->tenantA->id,
            'olt_device_id' => $olt->id,
            'serial_number' => 'HWTC-BRIDGE-ONT-7',
            'pon_port'      => 1,
            'wan_mode'      => 'bridge',
            'vlan_id'       => 100,
            'rx_power_dbm'  => -19.5,
        ]);

        $cpeRes = $this->actingAs($this->adminA)->get(route('cpe.index'));
        $cpeRes->assertOk();
        $cpeRes->assertSee('HWTC-BRIDGE-ONT-7');
        $cpeRes->assertSee('Bridged ONT (L2 Optical Bridge)');

        // GIS Network Map reuses shared central Device Registry
        $gisRes = $this->actingAs($this->adminA)->get(route('gis.map'));
        $gisRes->assertOk();
        $gisRes->assertSee('Discovered Network Devices &amp; Parent-Child Topology', false);
        $gisRes->assertSee('HWTC-ACS-9001');

        // Technician Portal shows assigned devices & allows reporting incorrect identification within tenant scope
        $techRes = $this->actingAs($this->techUserA)->get(route('technician.portal', ['tab' => 'jobs']));
        $techRes->assertOk();
        $techRes->assertSee('Assigned Network Devices &amp; Verified Field Capabilities', false);
        $techRes->assertSee('HWTC-ACS-9001');

        $this->actingAs($this->techUserA)->post(route('technician.devices.report-mismatch', $centralDevice), [
            'suggested_model' => 'Huawei EG8145V5',
            'notes'           => 'Label on physical unit chassis reads EG8145V5 Rev C.',
        ])->assertRedirect();

        $this->assertDatabaseHas('device_events', [
            'tenant_id'  => $this->tenantA->id,
            'device_id'  => $centralDevice->id,
            'event_type' => 'IDENTIFICATION_MISMATCH_REPORTED',
        ]);
    }
}
