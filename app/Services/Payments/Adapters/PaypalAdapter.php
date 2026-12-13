<?php

namespace App\Services\Payments\Adapters;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\PaymentProviderAdapterInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PaypalAdapter implements PaymentProviderAdapterInterface
{
    public function getProviderIdentifier(): string
    {
        return 'paypal';
    }

    public function verifyWebhookSignature(Request $request, ?PaymentGateway $gateway = null): bool
    {
        if (!$gateway) {
            return false;
        }

        $credentials = $gateway->credentials;
        $webhookId = trim((string) ($credentials['webhook_id'] ?? ''));
        if ($webhookId === '') {
            return false;
        }

        $event = $request->json()->all();
        $verificationRequest = [
            'auth_algo' => $request->header('PAYPAL-AUTH-ALGO'),
            'cert_url' => $request->header('PAYPAL-CERT-URL'),
            'transmission_id' => $request->header('PAYPAL-TRANSMISSION-ID'),
            'transmission_sig' => $request->header('PAYPAL-TRANSMISSION-SIG'),
            'transmission_time' => $request->header('PAYPAL-TRANSMISSION-TIME'),
            'webhook_id' => $webhookId,
            'webhook_event' => $event,
        ];
        foreach (['auth_algo', 'cert_url', 'transmission_id', 'transmission_sig', 'transmission_time'] as $required) {
            if (!is_string($verificationRequest[$required]) || $verificationRequest[$required] === '') {
                return false;
            }
        }

        try {
            $token = $this->accessToken($gateway);
            if ($token === null) {
                return false;
            }

            $response = Http::acceptJson()
                ->withToken($token)
                ->connectTimeout(3)
                ->timeout(8)
                ->withOptions(['verify' => true, 'allow_redirects' => false])
                ->post($this->baseUrl($gateway) . '/v1/notifications/verify-webhook-signature', $verificationRequest);

            return $response->successful()
                && strtoupper((string) $response->json('verification_status')) === 'SUCCESS';
        } catch (ConnectionException|RuntimeException) {
            return false;
        }
    }

    public function parseWebhookPayload(array $payload, ?PaymentGateway $gateway = null): array
    {
        $eventType = strtoupper((string) ($payload['event_type'] ?? ''));
        $resource = $payload['resource'] ?? [];
        $captureId = $resource['id'] ?? ($payload['id'] ?? null);
        $orderId = $resource['supplementary_data']['related_ids']['order_id'] ?? $captureId;
        $customId = $resource['custom_id'] ?? $resource['invoice_id'] ?? null;
        $amountVal = (float) ($resource['amount']['value'] ?? $payload['amount'] ?? 0);
        $currency = $resource['amount']['currency_code'] ?? $payload['currency'] ?? 'USD';

        $status = match (true) {
            str_contains($eventType, 'COMPLETED') => 'verified',
            str_contains($eventType, 'REVERSED') || str_contains($eventType, 'REFUNDED') || str_contains($eventType, 'DISPUTE') => 'reversed',
            str_contains($eventType, 'DENIED') || str_contains($eventType, 'FAILED') => 'failed',
            default => 'pending_verification',
        };

        return [
            'event_id'                => $payload['id'] ?? $captureId,
            'external_transaction_id' => $captureId,
            'checkout_request_id'     => $orderId,
            'internal_reference'      => $customId,
            'account_reference'       => $customId,
            'amount'                  => $amountVal,
            'currency'                => $currency,
            'phone_number'            => null,
            'payer_name'              => $resource['payer']['name']['given_name'] ?? 'PayPal Subscriber',
            'status'                  => $status,
            'settlement_status'       => $status === 'verified' ? 'direct_to_isp_merchant' : ($status === 'reversed' ? 'reversed' : 'held_by_provider'),
            'shortcode'               => $gateway?->shortcode,
            'payment_method'          => 'paypal',
            'source_channel'          => 'api_webhook',
            'result_desc'             => "PayPal Event {$eventType}",
        ];
    }

    public function initiatePayment(Client $client, float $amount, ?Invoice $invoice, PaymentGateway $gateway): array
    {
        return [
            'success' => false,
            'message' => 'PayPal checkout initiation is unavailable until an ISP merchant order-creation flow is configured.',
        ];
    }

    public function queryTransactionStatus(string $reference, PaymentGateway $gateway): array
    {
        if (!preg_match('/^[A-Za-z0-9-]{1,128}$/', $reference)) {
            return $this->pendingStatus($reference, 'PayPal order identifier is invalid.');
        }

        $credentials = $gateway->credentials;
        $merchantId = trim((string) ($credentials['merchant_id'] ?? ''));
        if ($merchantId === '') {
            return $this->pendingStatus($reference, 'PayPal merchant ID is not configured for verification.');
        }

        try {
            $token = $this->accessToken($gateway);
            if ($token === null) {
                return $this->pendingStatus($reference, 'PayPal authentication did not return an access token.');
            }

            $response = Http::acceptJson()
                ->withToken($token)
                ->connectTimeout(3)
                ->timeout(8)
                ->withOptions(['verify' => true, 'allow_redirects' => false])
                ->get($this->baseUrl($gateway) . '/v2/checkout/orders/' . rawurlencode($reference));
            $result = $response->json();
            $purchaseUnit = $result['purchase_units'][0] ?? [];
            $capture = $purchaseUnit['payments']['captures'][0] ?? [];
            $amount = $capture['amount']['value'] ?? null;
            $currency = $capture['amount']['currency_code'] ?? null;
            $payeeId = $purchaseUnit['payee']['merchant_id'] ?? null;
            $merchantReference = $purchaseUnit['custom_id'] ?? $purchaseUnit['invoice_id'] ?? null;
            $verified = $response->successful()
                && strtoupper((string) ($result['status'] ?? '')) === 'COMPLETED'
                && strtoupper((string) ($capture['status'] ?? '')) === 'COMPLETED'
                && is_numeric($amount)
                && (float) $amount > 0
                && is_string($currency)
                && $currency !== ''
                && is_string($payeeId)
                && hash_equals($merchantId, $payeeId)
                && is_string($merchantReference)
                && $merchantReference !== '';

            return [
                'success' => $verified,
                'reference' => $reference,
                'verification_status' => $verified ? 'verified' : 'pending_verification',
                'settlement_status' => $verified ? 'direct_to_isp_merchant' : 'held_by_provider',
                'merchant_id' => is_string($payeeId) ? $payeeId : null,
                'merchant_reference' => is_string($merchantReference) ? $merchantReference : null,
                'amount' => is_numeric($amount) ? (float) $amount : null,
                'currency' => is_string($currency) ? strtoupper($currency) : null,
                'external_transaction_id' => $capture['id'] ?? null,
                'provider_message' => $verified
                    ? 'PayPal confirmed the order, completed capture, amount, and merchant.'
                    : 'PayPal has not returned authoritative completed order details for the configured merchant.',
            ];
        } catch (ConnectionException|RuntimeException) {
            return $this->pendingStatus($reference, 'PayPal status verification is temporarily unavailable.');
        }
    }

    private function accessToken(PaymentGateway $gateway): ?string
    {
        $credentials = $gateway->credentials;
        $clientId = trim((string) ($credentials['consumer_key'] ?? ''));
        $clientSecret = trim((string) ($credentials['consumer_secret'] ?? ''));
        if ($clientId === '' || $clientSecret === '') {
            return null;
        }

        $response = Http::acceptJson()
            ->asForm()
            ->withBasicAuth($clientId, $clientSecret)
            ->connectTimeout(3)
            ->timeout(8)
            ->withOptions(['verify' => true, 'allow_redirects' => false])
            ->post($this->baseUrl($gateway) . '/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        $token = $response->json('access_token');

        return $response->successful() && is_string($token) && $token !== '' ? $token : null;
    }

    private function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->is_sandbox
            ? 'https://api-m.sandbox.paypal.com'
            : 'https://api-m.paypal.com';
    }

    private function pendingStatus(string $reference, string $message): array
    {
        return [
            'success' => false,
            'reference' => $reference,
            'verification_status' => 'pending_verification',
            'provider_message' => $message,
        ];
    }

    public function getProviderCapabilitiesAndLimitations(): array
    {
        return [
            'provider'               => 'PayPal Commerce / Orders v2 REST API',
            'non_custodial'          => true,
            'direct_settlement'      => 'Settles directly into the ISP’s own PayPal Business account.',
            'realtime_api_available' => true,
            'limitations'            => 'PayPal may place temporary reserve holds on new merchant accounts or high-risk international card payments. Smartoh reflects provider reserve holds accurately.',
        ];
    }
}
