<?php

namespace App\Services\Payments\Adapters;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Services\Payments\Contracts\PaymentProviderAdapterInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PesapalAdapter implements PaymentProviderAdapterInterface
{
    public function getProviderIdentifier(): string
    {
        return 'pesapal';
    }

    public function verifyWebhookSignature(Request $request, ?PaymentGateway $gateway = null): bool
    {
        $trackingId = (string) $request->input('OrderTrackingId', '');
        $merchantReference = trim((string) $request->input('OrderMerchantReference', ''));
        if (!$gateway || $trackingId === '' || $merchantReference === '') {
            return false;
        }

        $status = $this->queryTransactionStatus($trackingId, $gateway);
        if (($status['verification_status'] ?? null) !== 'verified') {
            return false;
        }

        $callbackAmount = $request->input('amount');
        $callbackCurrency = $request->input('currency');

        return hash_equals($merchantReference, (string) ($status['merchant_reference'] ?? ''))
            && ($callbackAmount === null || (is_numeric($callbackAmount) && abs((float) $callbackAmount - (float) ($status['amount'] ?? 0)) < 0.01))
            && ($callbackCurrency === null || strtoupper((string) $callbackCurrency) === strtoupper((string) ($status['currency'] ?? '')));
    }

    public function parseWebhookPayload(array $payload, ?PaymentGateway $gateway = null): array
    {
        $trackingId = $payload['OrderTrackingId'] ?? null;
        $merchantRef = $payload['OrderMerchantReference'] ?? null;
        $status = strtoupper((string) ($payload['payment_status_description'] ?? $payload['status'] ?? ''));

        $verifiedStatus = match ($status) {
            'COMPLETED', 'PAID' => 'verified',
            'REVERSED', 'REFUNDED' => 'reversed',
            'FAILED', 'INVALID' => 'failed',
            default => 'pending_verification',
        };

        return [
            'event_id'                => $trackingId,
            'external_transaction_id' => $payload['confirmation_code'] ?? $trackingId,
            'checkout_request_id'     => $trackingId,
            'internal_reference'      => $merchantRef,
            'account_reference'       => $payload['account_reference'] ?? $merchantRef,
            'amount'                  => (float) ($payload['amount'] ?? 0),
            'currency'                => $payload['currency'] ?? 'KES',
            'phone_number'            => $payload['phone_number'] ?? null,
            'payer_name'              => $payload['payer_name'] ?? 'Pesapal Customer',
            'status'                  => $verifiedStatus,
            // Note: Pesapal settles to the ISP's linked bank/mobile money on T+1 settlement schedule, so callback != settled
            'settlement_status'       => $verifiedStatus === 'verified' ? 'pending_provider_settlement' : 'failed',
            'shortcode'               => $gateway?->shortcode,
            'payment_method'          => 'pesapal',
            'source_channel'          => 'api_webhook',
            'result_desc'             => "Pesapal IPN v3 ({$status})",
        ];
    }

    public function initiatePayment(Client $client, float $amount, ?Invoice $invoice, PaymentGateway $gateway): array
    {
        return [
            'success' => false,
            'message' => 'Pesapal checkout initiation is unavailable until the provider order and IPN configuration is validated.',
        ];
    }

    public function queryTransactionStatus(string $reference, PaymentGateway $gateway): array
    {
        if (!preg_match('/^[A-Za-z0-9-]{1,128}$/', $reference)) {
            return $this->pendingStatus($reference, 'Pesapal transaction identifier is invalid.');
        }

        $credentials = $gateway->credentials;
        $consumerKey = trim((string) ($credentials['consumer_key'] ?? ''));
        $consumerSecret = trim((string) ($credentials['consumer_secret'] ?? ''));
        if ($consumerKey === '' || $consumerSecret === '') {
            return $this->pendingStatus($reference, 'Pesapal API credentials are incomplete.');
        }

        try {
            $baseUrl = $this->baseUrl($gateway);
            $tokenResponse = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(8)
                ->withOptions(['verify' => true, 'allow_redirects' => false])
                ->post($baseUrl . '/api/Auth/RequestToken', [
                    'consumer_key' => $consumerKey,
                    'consumer_secret' => $consumerSecret,
                ]);
            $token = $tokenResponse->json('token');
            if (!$tokenResponse->successful() || !is_string($token) || $token === '') {
                return $this->pendingStatus($reference, 'Pesapal authentication did not return an access token.');
            }

            $response = Http::acceptJson()
                ->withToken($token)
                ->connectTimeout(3)
                ->timeout(8)
                ->withOptions(['verify' => true, 'allow_redirects' => false])
                ->get($baseUrl . '/api/Transactions/GetTransactionStatus', [
                    'orderTrackingId' => $reference,
                ]);
            $result = $response->json();
            $statusDescription = strtoupper(trim((string) ($result['payment_status_description'] ?? '')));
            $merchantReference = trim((string) ($result['merchant_reference'] ?? ''));
            $amount = $result['amount'] ?? null;
            $currency = $result['currency'] ?? null;
            $verified = $response->successful()
                && (int) ($result['status_code'] ?? 0) === 1
                && in_array($statusDescription, ['COMPLETED', 'PAID'], true)
                && is_numeric($amount)
                && (float) $amount > 0
                && is_string($currency)
                && $currency !== ''
                && $merchantReference !== '';

            return [
                'success' => $verified,
                'reference' => $reference,
                'verification_status' => $verified ? 'verified' : 'pending_verification',
                'settlement_status' => $verified ? 'pending_provider_settlement' : 'pending_settlement',
                'merchant_reference' => $merchantReference ?: null,
                'amount' => is_numeric($amount) ? (float) $amount : null,
                'currency' => is_string($currency) ? strtoupper($currency) : null,
                'external_transaction_id' => $result['confirmation_code'] ?? null,
                'provider_message' => $verified
                    ? 'Pesapal confirmed the transaction status.'
                    : 'Pesapal has not returned authoritative completed transaction details.',
            ];
        } catch (ConnectionException|RuntimeException) {
            return $this->pendingStatus($reference, 'Pesapal status verification is temporarily unavailable.');
        }
    }

    private function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->is_sandbox
            ? 'https://cybqa.pesapal.com/pesapalv3'
            : 'https://pay.pesapal.com/v3';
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
            'provider'               => 'Pesapal API v3.0 (Mobile Money & Visa/Mastercard)',
            'non_custodial'          => true,
            'direct_settlement'      => 'Payments are collected into the ISP’s own Pesapal merchant account. Smartoh does not touch or hold funds.',
            'realtime_api_available' => true,
            'limitations'            => 'While Pesapal IPN callbacks are real-time for instant subscriber activation, Pesapal settles funds to the ISP’s bank account on a T+1 / provider settlement cycle. Smartoh marks callbacks as "Pending Provider Settlement" until settlement confirmation.',
        ];
    }
}
