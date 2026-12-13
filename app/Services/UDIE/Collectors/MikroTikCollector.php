<?php

namespace App\Services\UDIE\Collectors;

use App\Models\MikroTikDevice;
use App\Services\UDIE\Data\DeviceEvidenceData;
use App\Services\UDIE\DiscoveryCoordinator;

class MikroTikCollector
{
    public function __construct(
        protected DiscoveryCoordinator $coordinator
    ) {}

    /**
     * Harvest evidence from a MikroTik RouterOS device
     */
    public function collectFromRouter(MikroTikDevice $router, array $systemInfo = []): array
    {
        $tenantId = $router->tenant_id;

        // 1. Ingest the MikroTik router itself
        $routerEvidence = new DeviceEvidenceData($tenantId, 'mikrotik_api', [
            'manufacturer' => 'MikroTik',
            'model' => $systemInfo['resource'][0]['board-name'] ?? $systemInfo['model'] ?? $router->model,
            'serialNumber' => $systemInfo['serial'] ?? null,
            'firmwareVersion' => $systemInfo['resource'][0]['version'] ?? $systemInfo['version'] ?? $router->routeros_version,
            'ipAddress' => $router->ip_address,
            'hostname' => $router->name,
            'deviceType' => 'router',
            'siteId' => $router->site_id,
            'confidenceContribution' => 45.0,
            'rawMetadata' => [
                'cpu_load' => $router->cpu_load,
                'api_port' => $router->api_port,
                'router_id' => $router->id,
                'router_identity' => $systemInfo['identity'][0]['name'] ?? $router->identity,
            ],
        ]);

        $routerDevice = $this->coordinator->ingestEvidence($routerEvidence);

        // 2. Merge duplicate observations from DHCP, ARP, neighbors, and bridge tables.
        $downstreamCount = 0;
        $observations = [];
        foreach ([
            'leases' => $systemInfo['leases'] ?? [],
            'arp' => $systemInfo['arp'] ?? [],
            'neighbors' => $systemInfo['neighbors'] ?? [],
            'bridge_hosts' => $systemInfo['bridge_hosts'] ?? [],
        ] as $source => $records) {
            foreach ($records as $record) {
                $mac = strtolower((string) ($record['mac-address'] ?? ''));
                $ip = (string) ($record['address'] ?? '');
                $key = $mac !== '' ? "mac:{$mac}" : ($ip !== '' ? "ip:{$ip}" : null);
                if ($key === null) {
                    continue;
                }

                $observations[$key] ??= [
                    'mac-address' => $record['mac-address'] ?? null,
                    'address' => $record['address'] ?? null,
                    'host-name' => $record['host-name'] ?? $record['identity'] ?? null,
                    'interface' => $record['interface'] ?? $record['on-interface'] ?? null,
                    'source' => $source,
                    'sources' => [],
                ];
                $observations[$key]['sources'][] = $source;
                foreach (['mac-address', 'address', 'host-name', 'interface'] as $field) {
                    if (empty($observations[$key][$field]) && !empty($record[$field])) {
                        $observations[$key][$field] = $record[$field];
                    }
                }
            }
        }

        foreach ($observations as $observation) {
            $clientEvidence = new DeviceEvidenceData($tenantId, 'dhcp', [
                'macAddress' => $observation['mac-address'],
                'ipAddress' => $observation['address'],
                'hostname' => $observation['host-name'],
                'siteId' => $router->site_id,
                'interface' => $observation['interface'],
                'deviceType' => in_array('leases', $observation['sources'], true) ? 'cpe' : 'unknown',
                'confidenceContribution' => 15.0,
                'rawMetadata' => [
                    'upstream_router_id' => $routerDevice->id,
                    'lease_time' => $observation['expires-after'] ?? null,
                    'observed_via' => array_values(array_unique($observation['sources'])),
                ],
            ]);

            $this->coordinator->ingestEvidence($clientEvidence);
            $downstreamCount++;
        }

        return [
            'router_device_id' => $routerDevice->id,
            'downstream_discovered' => $downstreamCount,
        ];
    }
}
