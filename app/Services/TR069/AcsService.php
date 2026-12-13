<?php

namespace App\Services\TR069;

use App\Models\ClientRouter;
use App\Services\UDIE\Data\DeviceEvidenceData;
use App\Services\UDIE\DiscoveryCoordinator;
use Illuminate\Support\Facades\Log;

class AcsService
{
    /**
     * Process TR-069 CWMP SOAP XML Inform from CPE Router
     */
    public function handleInform(string $xmlContent, ?int $tenantId = null): array
    {
        $serial = $this->extractXmlValue($xmlContent, 'SerialNumber');
        if (!$serial) {
            return $this->informError('The CWMP Inform did not include a device serial number.');
        }

        $router = ClientRouter::withoutGlobalScopes()
            ->where('serial_number', $serial)
            ->first();

        if (!$router) {
            return $this->informError('The CWMP device is not pre-enrolled.');
        }

        $oui = $this->extractXmlValue($xmlContent, 'OUI');
        $manufacturer = $this->extractXmlValue($xmlContent, 'Manufacturer');
        $model = $this->extractXmlValue($xmlContent, 'ProductClass');
        $softwareVersion = $this->extractParameterValue($xmlContent, 'SoftwareVersion');

        if (!$tenantId) {
            $tenantId = (int) $router->tenant_id;
        } elseif ((int) $router->tenant_id !== $tenantId) {
            return $this->informError('The CWMP device is registered to a different tenant.');
        }

        $updates = [
            'status' => 'online',
            'last_inform_at' => now(),
        ];
        if ($manufacturer) {
            $updates['manufacturer'] = $manufacturer;
        }
        if ($model) {
            $updates['model'] = $model;
        }
        if ($softwareVersion) {
            $updates['software_version'] = $softwareVersion;
        }
        $router->update($updates);

        // Feed verified TR-069 CWMP Inform evidence into the shared central Device Registry
        try {
            app(DiscoveryCoordinator::class)->ingestEvidence(new DeviceEvidenceData(
                tenantId: (int) ($router->tenant_id ?: ($tenantId ?: 1)),
                source: 'tr069',
                timestamp: now()->toIso8601String(),
                ipAddress: $router->ip_address,
                macAddress: $router->mac_address,
                serialNumber: $router->serial_number,
                manufacturer: $router->manufacturer,
                model: $router->model,
                productClass: $router->model,
                firmwareVersion: $router->software_version,
                deviceType: 'router',
                customerId: $router->client_id,
                siteId: $router->site_id,
                confidenceContribution: 92.0,
                rawMetadata: array_filter(['oui' => $oui, 'client_router_id' => $router->id], static fn ($value) => $value !== null)
            ));
        } catch (\Throwable $e) {
            Log::warning("TR-069 UDIE sync skipped: {$e->getMessage()}");
        }

        $soapResponse = <<<XML
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:cwmp="urn:dslforum-org:cwmp-1-0">
    <soapenv:Header>
        <cwmp:ID soapenv:mustUnderstand="1">1</cwmp:ID>
    </soapenv:Header>
    <soapenv:Body>
        <cwmp:InformResponse>
            <MaxEnvelopes>1</MaxEnvelopes>
        </cwmp:InformResponse>
    </soapenv:Body>
</soapenv:Envelope>
XML;

        return [
            'router' => $router,
            'soap_response' => $soapResponse,
        ];
    }

    private function extractXmlValue(string $xml, string $tag): ?string
    {
        $tagPattern = preg_quote($tag, '/');
        if (!preg_match('/<(?:[\w.-]+:)?' . $tagPattern . '\b[^>]*>(.*?)<\/(?:[\w.-]+:)?' . $tagPattern . '\s*>/is', $xml, $matches)) {
            return null;
        }

        $value = trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));

        return $value !== '' ? $value : null;
    }

    private function extractParameterValue(string $xml, string $parameter): ?string
    {
        $parameterPattern = preg_quote($parameter, '/');
        if (!preg_match('/<(?:[\w.-]+:)?Name\b[^>]*>[^<]*' . $parameterPattern . '<\/(?:[\w.-]+:)?Name>\s*<(?:[\w.-]+:)?Value\b[^>]*>(.*?)<\/(?:[\w.-]+:)?Value>/is', $xml, $matches)) {
            return null;
        }

        $value = trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));

        return $value !== '' ? $value : null;
    }

    private function informError(string $message): array
    {
        Log::warning("TR-069 ACS rejected Inform: {$message}");

        $soapResponse = <<<XML
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
    <soapenv:Body>
        <soapenv:Fault>
            <faultcode>Client</faultcode>
            <faultstring>{$message}</faultstring>
        </soapenv:Fault>
    </soapenv:Body>
</soapenv:Envelope>
XML;

        return ['router' => null, 'error' => $message, 'soap_response' => $soapResponse];
    }

    /**
     * Generate SOAP SetParameterValues for remote Wi-Fi and WAN provisioning
     */
    public function generateSetParameterValues(array $params): string
    {
        $parameterList = '';
        foreach ($params as $name => $value) {
            $parameterList .= <<<XML
                <ParameterValueStruct>
                    <Name>{$name}</Name>
                    <Value xsi:type="xsd:string">{$value}</Value>
                </ParameterValueStruct>
XML;
        }

        return <<<XML
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:cwmp="urn:dslforum-org:cwmp-1-0" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <soapenv:Header><cwmp:ID soapenv:mustUnderstand="1">2</cwmp:ID></soapenv:Header>
    <soapenv:Body>
        <cwmp:SetParameterValues>
            <ParameterList soapenc:arrayType="cwmp:ParameterValueStruct[" . count($params) . "]">
                {$parameterList}
            </ParameterList>
            <ParameterKey>SmartohConfigJob</ParameterKey>
        </cwmp:SetParameterValues>
    </soapenv:Body>
</soapenv:Envelope>
XML;
    }
}
