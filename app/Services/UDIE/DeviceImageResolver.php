<?php

namespace App\Services\UDIE;

use App\Models\Device;
use App\Models\DeviceModel;
use App\Models\TenantDeviceModel;

class DeviceImageResolver
{
    /**
     * Resolve image URL according to strict anti-misrepresentation priority:
     * 0. Tenant-uploaded device photograph (served via tenant-isolated route)
     * 1. Exact manufacturer + model + hardware revision match (tenant override -> global)
     * 2. Exact manufacturer + model match (tenant override -> global)
     * 3. Manufacturer + same device-category match (NEVER returns an unrelated model's image!)
     * 4. Generic device-category icon
     */
    public function resolveImage(Device $device, string $size = 'full'): string
    {
        return $this->resolveImageMetadata($device, $size)['url'];
    }

    public function resolveImageMetadata(Device $device, string $size = 'full'): array
    {
        $tenantId = $device->tenant_id;
        $deviceModel = $device->deviceModel;
        $tenantModel = $device->tenantDeviceModel;
        $deviceType = strtolower(trim($device->device_type ?? 'router'));
        $manufacturer = strtolower(trim($device->manufacturer ?? ''));
        $model = strtolower(trim($device->model ?? ''));
        $hwRev = strtolower(trim($device->hardware_version ?? ''));

        // 0. Tenant-uploaded device photograph (strictly tenant-isolated route)
        if (!empty($device->custom_image_path)) {
            $url = route('udie.device.photo', ['device' => $device->id]);
            return [
                'url'           => $url,
                'thumbnail_url' => $url,
                'match_level'   => 'uploaded_photo',
                'match_label'   => 'Tenant Uploaded Photo',
                'is_fallback'   => false,
            ];
        }

        // 1. Exact manufacturer + model + hardware revision match (global catalog with matching hardware_revision)
        if ($manufacturer !== '' && $model !== '' && $model !== 'model not verified' && $hwRev !== '') {
            $revMatch = DeviceModel::whereRaw('LOWER(manufacturer) = ?', [$manufacturer])
                ->whereRaw('LOWER(model) = ?', [$model])
                ->whereRaw('LOWER(hardware_revision) = ?', [$hwRev])
                ->whereNotNull('image_url')
                ->first();

            if ($revMatch) {
                $url = ($size === 'thumbnail') ? ($revMatch->thumbnail_url ?: $revMatch->image_url) : $revMatch->image_url;
                return [
                    'url'           => $url,
                    'thumbnail_url' => $revMatch->thumbnail_url ?: $revMatch->image_url,
                    'match_level'   => 'exact_hw_rev',
                    'match_label'   => 'Exact Model & Hardware Revision',
                    'is_fallback'   => false,
                ];
            }
        }

        // 2a. Tenant-specific exact-model image override
        if ($tenantModel) {
            $url = ($size === 'thumbnail') ? ($tenantModel->custom_thumbnail_url ?: $tenantModel->custom_image_url) : $tenantModel->custom_image_url;
            if ($url) {
                return [
                    'url'           => $url,
                    'thumbnail_url' => $tenantModel->custom_thumbnail_url ?: $tenantModel->custom_image_url,
                    'match_level'   => 'exact_model_tenant',
                    'match_label'   => 'Tenant Catalog Model Image',
                    'is_fallback'   => false,
                ];
            }
        }

        // 2b. Global exact-model image
        if ($deviceModel) {
            $url = ($size === 'thumbnail') ? ($deviceModel->thumbnail_url ?: $deviceModel->image_url) : $deviceModel->image_url;
            if ($url) {
                return [
                    'url'           => $url,
                    'thumbnail_url' => $deviceModel->thumbnail_url ?: $deviceModel->image_url,
                    'match_level'   => 'exact_model',
                    'match_label'   => 'Exact Manufacturer & Model Match',
                    'is_fallback'   => false,
                ];
            }
        }

        // 3. Manufacturer + device-category match ONLY (never show an unrelated model's image if device is unknown!)
        if ($manufacturer !== '' && $manufacturer !== 'unknown manufacturer' && $deviceType !== 'unknown') {
            $tenantMfgCat = TenantDeviceModel::where('tenant_id', $tenantId)
                ->whereHas('globalModel', fn ($q) => $q
                    ->whereRaw('LOWER(manufacturer) = ?', [$manufacturer])
                    ->where('device_type', $deviceType)
                )
                ->whereNotNull('custom_image_url')
                ->first();

            if ($tenantMfgCat && $tenantMfgCat->custom_image_url) {
                return [
                    'url'           => $tenantMfgCat->custom_image_url,
                    'thumbnail_url' => $tenantMfgCat->custom_thumbnail_url ?: $tenantMfgCat->custom_image_url,
                    'match_level'   => 'manufacturer_category',
                    'match_label'   => 'Manufacturer Category Fallback',
                    'is_fallback'   => true,
                ];
            }

            $globalMfgCat = DeviceModel::whereRaw('LOWER(manufacturer) = ?', [$manufacturer])
                ->where('device_type', $deviceType)
                ->whereNotNull('image_url')
                ->first();

            if ($globalMfgCat && $globalMfgCat->image_url) {
                return [
                    'url'           => $globalMfgCat->image_url,
                    'thumbnail_url' => $globalMfgCat->thumbnail_url ?: $globalMfgCat->image_url,
                    'match_level'   => 'manufacturer_category',
                    'match_label'   => 'Manufacturer Category Fallback',
                    'is_fallback'   => true,
                ];
            }
        }

        // 4. Generic device-category icon (never displays an unrelated model's image!)
        $generic = $this->getGenericIcon($deviceType);

        return [
            'url'           => $generic,
            'thumbnail_url' => $generic,
            'match_level'   => 'generic_category',
            'match_label'   => 'Generic Category Icon',
            'is_fallback'   => true,
        ];
    }

    /**
     * Get clean SVG fallback asset for generic device categories.
     */
    public function getGenericIcon(string $deviceType): string
    {
        return match (strtolower($deviceType)) {
            'ont', 'onu'           => '/images/devices/generic_ont.svg',
            'olt'                  => '/images/devices/generic_olt.svg',
            'switch'               => '/images/devices/generic_switch.svg',
            'access_point', 'ap'   => '/images/devices/generic_ap.svg',
            'cpe', 'wireless_cpe'  => '/images/devices/generic_cpe.svg',
            default                => '/images/devices/generic_router.svg',
        };
    }
}
