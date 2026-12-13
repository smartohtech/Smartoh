<?php

namespace App\Services\MikroTik;

use App\Models\MikroTikDevice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

class RouterOsRestClient
{
    private const MAX_RESPONSE_BYTES = 2_097_152;

    private const MAX_RECORDS = 1000;

    private const MENUS = [
        'system/identity' => ['name'],
        'system/resource' => [
            'board-name', 'cpu-load', 'free-memory', 'total-memory', 'uptime', 'version',
        ],
        'interface' => [
            'name', 'type', 'running', 'disabled', 'mac-address',
            'rx-byte', 'tx-byte', 'rx-packet', 'tx-packet',
            'rx-error', 'tx-error', 'rx-drop', 'tx-drop',
        ],
        'ip/neighbor' => [
            'address', 'mac-address', 'interface', 'identity', 'platform', 'version', 'status',
        ],
        'ip/arp' => ['address', 'mac-address', 'interface', 'complete'],
        'ip/dhcp-server/lease' => [
            'address', 'mac-address', 'host-name', 'interface', 'expires-after', 'status',
        ],
        'interface/bridge/host' => ['mac-address', 'on-interface', 'bridge', 'vid', 'local'],
        'ppp/active' => ['name', 'address', 'caller-id', 'service', 'uptime'],
        'ip/hotspot/active' => ['user', 'address', 'mac-address', 'server', 'uptime'],
    ];

    /**
     * Read a documented RouterOS menu using HTTPS REST and an enrolled router's credentials.
     *
     * @return array<int, array<string, mixed>>
     */
    public function read(MikroTikDevice $device, string $menu): array
    {
        $properties = self::MENUS[$menu] ?? null;
        if ($properties === null) {
            throw new InvalidArgumentException('Unsupported RouterOS read menu.');
        }

        $username = trim((string) $device->api_username);
        $password = $device->password;
        if ($username === '' || $password === '') {
            throw new RuntimeException('RouterOS read-only credentials are not configured.');
        }

        $url = $this->url($device, $menu);
        try {
            $response = Http::acceptJson()
                ->withBasicAuth($username, $password)
                ->connectTimeout(3)
                ->timeout(8)
                ->withOptions([
                    'verify' => true,
                    'allow_redirects' => false,
                    'proxy' => '',
                    'stream' => true,
                ])
                ->get($url, ['.proplist' => implode(',', $properties)]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('RouterOS HTTPS REST connection failed.', previous: $exception);
        }

        if (!$response->successful()) {
            throw new RuntimeException("RouterOS HTTPS REST returned HTTP {$response->status()}.");
        }

        $stream = $response->toPsrResponse()->getBody();
        $body = '';
        while (!$stream->eof()) {
            $chunk = $stream->read(min(8192, self::MAX_RESPONSE_BYTES + 1 - strlen($body)));
            if ($chunk === '') {
                throw new RuntimeException('RouterOS response stream ended unexpectedly.');
            }
            $body .= $chunk;
            if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                throw new RuntimeException('RouterOS response exceeded the configured size limit.');
            }
        }

        try {
            $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('RouterOS returned an invalid JSON response.', previous: $exception);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('RouterOS returned an unexpected response shape.');
        }

        $records = array_is_list($decoded) ? $decoded : [$decoded];
        if (count($records) > self::MAX_RECORDS) {
            throw new RuntimeException('RouterOS response exceeded the configured record limit.');
        }

        foreach ($records as $record) {
            if (!is_array($record)) {
                throw new RuntimeException('RouterOS returned a malformed record.');
            }
        }

        return $records;
    }

    private function url(MikroTikDevice $device, string $menu): string
    {
        if (!$device->use_ssl) {
            throw new RuntimeException('RouterOS management requires HTTPS; plaintext transport is disabled.');
        }

        $ip = filter_var($device->ip_address, FILTER_VALIDATE_IP);
        if ($ip === false || !$this->isAuthorizedManagementAddress($ip)) {
            throw new RuntimeException('RouterOS destination is not in an authorized private management range.');
        }

        $port = filter_var($device->api_port, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        $allowedPorts = array_map('intval', config('services.mikrotik.allowed_api_ports', [443]));
        if ($port === false || !in_array((int) $port, $allowedPorts, true)) {
            throw new RuntimeException('RouterOS HTTPS port is not approved.');
        }

        $host = str_contains($ip, ':') ? "[{$ip}]" : $ip;

        return "https://{$host}:{$port}/rest/{$menu}";
    }

    private function isAuthorizedManagementAddress(string $ip): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 16) {
            return (ord($packed[0]) & 0xfe) === 0xfc;
        }

        return $this->matchesCidr($packed, '10.0.0.0', 8)
            || $this->matchesCidr($packed, '172.16.0.0', 12)
            || $this->matchesCidr($packed, '192.168.0.0', 16);
    }

    private function matchesCidr(string $packedIp, string $network, int $prefixLength): bool
    {
        $packedNetwork = inet_pton($network);
        if ($packedNetwork === false) {
            return false;
        }

        $wholeBytes = intdiv($prefixLength, 8);
        if (substr($packedIp, 0, $wholeBytes) !== substr($packedNetwork, 0, $wholeBytes)) {
            return false;
        }

        $remainingBits = $prefixLength % 8;
        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xff << (8 - $remainingBits)) & 0xff;

        return (ord($packedIp[$wholeBytes]) & $mask) === (ord($packedNetwork[$wholeBytes]) & $mask);
    }
}
