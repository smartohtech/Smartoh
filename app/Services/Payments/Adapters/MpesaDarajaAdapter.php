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

class MpesaDarajaAdapter implements PaymentProviderAdapterInterface
{
    public function getProviderIdentifier(): string
    {
        return 'mpesa_daraja';
    }

    public function verifyWebhookSignature(Request $request, ?PaymentGateway $gateway = null): bool
    {
        $callback = $request->input('Body.stkCallback');
        if (!$gateway || !is_array($callback) || (int) ($callback['ResultCode'] ?? -1) !== 0) {
            return false;
        }

        $shortcode = (string) ($gateway->shortcode ?? '');
        $callbackShortcode = (string) ($request->input('BusinessShortCode')
            ?? $request->input('Body.stkCallback.BusinessShortCode')
            ?? $shortcode);
        $checkoutRequestId = (string) ($callback['CheckoutRequestID'] ?? '');
        if ($shortcode === '' || !hash_equals($shortcode, $callbackShortcode) || $checkoutRequestId === '') {
            return false;
        }

        $query = $this->queryTransactionStatus($checkoutRequestId, $gateway);

        $callbackDetails = $this->stkCallbackDetails($callback['CallbackMetadata']['Item'] ?? []);

        return ($query['verification_status'] ?? null) === 'verified'
            && ($query['checkout_request_id'] ?? null) === $checkoutRequestId
            && isset($callbackDetails['amount'], $callbackDetails['phone_number'])
            && (float) $callbackDetails['amount'] === (float) ($query['amount'] ?? -1)
            && hash_equals((string) $callbackDetails['phone_number'], (string) ($query['phone_number'] ?? ''))
            && hash_equals((string) ($query['account_reference'] ?? ''), (string) ($callback['AccountReference'] ?? ''));
    }

    public function parseWebhookPayload(array $payload, ?PaymentGateway $gateway = null): array
    {
        // 1. Daraja STK Push Callback
        if (isset($payload['Body']['stkCallback'])) {
            $stk = $payload['Body']['stkCallback'];
            $resultCode = (int) ($stk['ResultCode'] ?? 1);
            $checkoutId = $stk['CheckoutRequestID'] ?? null;
            $items = $stk['CallbackMetadata']['Item'] ?? [];

            $amount = 0.0;
            $receipt = null;
            $phone = null;
            foreach ($items as $item) {
                $name = $item['Name'] ?? '';
                if ($name === 'Amount') $amount = (float) ($item['Value'] ?? 0);
                if ($name === 'MpesaReceiptNumber') $receipt = (string) ($item['Value'] ?? '');
                if ($name === 'PhoneNumber') $phone = (string) ($item['Value'] ?? '');
            }

            return [
                'event_id'                => $receipt ?: $checkoutId,
                'external_transaction_id' => $receipt ?: $checkoutId,
                'checkout_request_id'     => $checkoutId,
                'internal_reference'      => $checkoutId,
                'account_reference'       => $stk['AccountReference'] ?? null,
                'amount'                  => $amount,
                'currency'                => 'KES',
                'phone_number'            => $phone,
                'payer_name'              => null,
                'status'                  => $resultCode === 0 ? 'verified' : 'failed',
                'settlement_status'       => $resultCode === 0 ? 'direct_to_isp_merchant' : 'failed',
                'shortcode'               => $gateway?->shortcode ?? ($stk['BusinessShortCode'] ?? null),
                'payment_method'          => 'mpesa_stk',
                'source_channel'          => 'stk_callback',
                'result_desc'             => $stk['ResultDesc'] ?? '',
            ];
        }

        // 2. Daraja C2B Paybill / Till / Authorized Pochi B2B Feed
        if (isset($payload['TransID'])) {
            $transType = strtolower($payload['TransactionType'] ?? 'paybill');
            $method = str_contains($transType, 'buy goods') || str_contains($transType, 'till')
                ? 'mpesa_till'
                : 'mpesa_paybill';

            $fullName = trim(($payload['FirstName'] ?? '') . ' ' . ($payload['MiddleName'] ?? '') . ' ' . ($payload['LastName'] ?? ''));

            return [
                'event_id'                => $payload['TransID'],
                'external_transaction_id' => $payload['TransID'],
                'checkout_request_id'     => null,
                'internal_reference'      => $payload['TransID'],
                'account_reference'       => trim((string) ($payload['BillRefNumber'] ?? '')),
                'amount'                  => (float) ($payload['TransAmount'] ?? 0),
                'currency'                => 'KES',
                'phone_number'            => (string) ($payload['MSISDN'] ?? ''),
                'payer_name'              => $fullName ?: 'M-Pesa Subscriber',
                'status'                  => 'verified',
                'settlement_status'       => 'direct_to_isp_merchant',
                'shortcode'               => (string) ($payload['BusinessShortCode'] ?? $gateway?->shortcode ?? ''),
                'payment_method'          => $method,
                'source_channel'          => 'api_webhook',
                'result_desc'             => 'Confirmed C2B Payment',
            ];
        }

        // 3. Daraja Reversal Notification
        if (isset($payload['Result']['TransactionID']) && isset($payload['Result']['ResultCode'])) {
            $res = $payload['Result'];
            $originatorId = $res['OriginatorConversationID'] ?? $res['TransactionID'];
            return [
                'event_id'                => 'REV-' . $res['TransactionID'],
                'external_transaction_id' => $res['OriginalTransactionID'] ?? $res['TransactionID'],
                'checkout_request_id'     => null,
                'internal_reference'      => $originatorId,
                'account_reference'       => null,
                'amount'                  => (float) ($res['Amount'] ?? 0),
                'currency'                => 'KES',
                'phone_number'            => null,
                'payer_name'              => null,
                'status'                  => 'reversed',
                'settlement_status'       => 'reversed',
                'shortcode'               => $gateway?->shortcode,
                'payment_method'          => 'mpesa_c2b',
                'source_channel'          => 'api_webhook',
                'result_desc'             => $res['ResultDesc'] ?? 'Transaction Reversed by M-Pesa',
            ];
        }

        return [
            'event_id' => null,
            'status'   => 'invalid',
        ];
    }

    public function initiatePayment(Client $client, float $amount, ?Invoice $invoice, PaymentGateway $gateway): array
    {
        $credentials = $gateway->credentials;
        $shortcode = trim((string) ($gateway->shortcode ?? $credentials['shortcode'] ?? ''));
        $passkey = trim((string) ($credentials['passkey'] ?? ''));
        $accountReference = (string) ($invoice?->invoice_number ?? $client->account_number ?? '');
        $phone = preg_replace('/\D+/', '', (string) $client->phone);
        if (str_starts_with($phone, '0')) {
            $phone = '254' . substr($phone, 1);
        } elseif (str_starts_with($phone, '+254')) {
            $phone = substr($phone, 1);
        }
        if (
            $shortcode === ''
            || $passkey === ''
            || !preg_match('/^254[17]\d{8}$/', $phone)
            || !preg_match('/^[A-Za-z0-9_-]{1,12}$/', $accountReference)
            || $amount < 1
            || floor($amount) !== $amount
        ) {
            return ['success' => false, 'message' => 'Daraja STK requires a valid Kenyan phone, whole-KES amount, shortcode, passkey, and 1-12 character account reference.'];
        }

        $callbackUrl = url("/api/webhooks/payments/{$gateway->provider}/{$gateway->tenant_id}");
        if (!str_starts_with($callbackUrl, 'https://')) {
            return ['success' => false, 'message' => 'Daraja callbacks require the application public URL to use HTTPS.'];
        }

        try {
            $token = $this->accessToken($gateway);
            if ($token === null) {
                return ['success' => false, 'message' => 'Daraja authentication failed; check the configured provider credentials.'];
            }

            $timestamp = now('Africa/Nairobi')->format('YmdHis');
            $password = base64_encode($shortcode . $passkey . $timestamp);
            $transactionType = $gateway->provider === 'mpesa_till'
                ? 'CustomerBuyGoodsOnline'
                : 'CustomerPayBillOnline';
            $response = Http::acceptJson()
                ->withToken($token)
                ->connectTimeout(3)
                ->timeout(10)
                ->withOptions(['verify' => true, 'allow_redirects' => false])
                ->post($this->baseUrl($gateway) . '/mpesa/stkpush/v1/processrequest', [
                    'BusinessShortCode' => $shortcode,
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'TransactionType' => $transactionType,
                    'Amount' => (int) $amount,
                    'PartyA' => $phone,
                    'PartyB' => $shortcode,
                    'PhoneNumber' => $phone,
                    'CallBackURL' => $callbackUrl,
                    'AccountReference' => $accountReference,
                    'TransactionDesc' => 'Smartoh subscriber payment',
                ]);
            $result = $response->json();
            $checkoutRequestId = $result['CheckoutRequestID'] ?? null;
            $merchantRequestId = $result['MerchantRequestID'] ?? null;
            if (
                !$response->successful()
                || (string) ($result['ResponseCode'] ?? '') !== '0'
                || !is_string($checkoutRequestId)
                || $checkoutRequestId === ''
                || !is_string($merchantRequestId)
                || $merchantRequestId === ''
            ) {
                return ['success' => false, 'message' => 'Daraja did not accept the STK request. No payment was recorded as verified.'];
            }

            return [
                'success' => true,
                'checkout_request_id' => $checkoutRequestId,
                'merchant_request_id' => $merchantRequestId,
                'transaction_reference' => $accountReference,
                'phone' => $phone,
                'shortcode' => $shortcode,
                'settlement_mode' => 'direct_merchant',
                'message' => 'Daraja accepted the STK request. Payment remains pending provider verification.',
            ];
        } catch (ConnectionException|RuntimeException) {
            return ['success' => false, 'message' => 'Daraja STK request failed; no payment was recorded as verified.'];
        }
    }

    public function queryTransactionStatus(string $reference, PaymentGateway $gateway): array
    {
        if (!preg_match('/^ws_CO_[A-Za-z0-9_-]+$/', $reference)) {
            return [
                'success' => false,
                'reference' => $reference,
                'verification_status' => 'pending_verification',
                'provider_message' => 'Only authenticated Daraja STK checkout identifiers can be queried synchronously.',
            ];
        }

        $credentials = $gateway->credentials;
        $shortcode = trim((string) ($gateway->shortcode ?? $credentials['shortcode'] ?? ''));
        $passkey = trim((string) ($credentials['passkey'] ?? ''));
        if ($shortcode === '' || $passkey === '') {
            return [
                'success' => false,
                'reference' => $reference,
                'verification_status' => 'pending_verification',
                'provider_message' => 'Daraja transaction verification credentials are incomplete.',
            ];
        }

        try {
            $token = $this->accessToken($gateway);
            if ($token === null) {
                throw new \RuntimeException('Daraja authentication failed.');
            }

            $timestamp = now('Africa/Nairobi')->format('YmdHis');
            $response = Http::acceptJson()
                ->withToken($token)
                ->connectTimeout(3)
                ->timeout(10)
                ->withOptions(['verify' => true, 'allow_redirects' => false])
                ->post($this->baseUrl($gateway) . '/mpesa/stkpushquery/v1/query', [
                    'BusinessShortCode' => $shortcode,
                    'Password' => base64_encode($shortcode . $passkey . $timestamp),
                    'Timestamp' => $timestamp,
                    'CheckoutRequestID' => $reference,
                ]);
            $result = $response->json();
            $queryDetails = $this->stkCallbackDetails($result['CallbackMetadata']['Item'] ?? []);
            $responseShortcode = (string) ($result['BusinessShortCode'] ?? $result['ShortCode'] ?? '');
            $expectedShortcode = trim((string) $gateway->shortcode);
            $accountReference = (string) ($result['AccountReference'] ?? '');
            $verified = $response->successful()
                && (string) ($result['ResponseCode'] ?? '') === '0'
                && (string) ($result['ResultCode'] ?? '') === '0'
                && hash_equals($reference, (string) ($result['CheckoutRequestID'] ?? ''))
                && hash_equals($shortcode, $responseShortcode)
                && $expectedShortcode !== ''
                && hash_equals($expectedShortcode, $responseShortcode)
                && $shortcode !== ''
                && $accountReference !== ''
                && isset($queryDetails['amount'], $queryDetails['phone_number']);

            return [
                'success' => $verified,
                'reference' => $reference,
                'checkout_request_id' => $result['CheckoutRequestID'] ?? null,
                'shortcode' => $responseShortcode ?: null,
                'account_reference' => $accountReference ?: null,
                'amount' => $queryDetails['amount'] ?? null,
                'phone_number' => $queryDetails['phone_number'] ?? null,
                'verification_status' => $verified ? 'verified' : 'pending_verification',
                'settlement_status' => $verified ? 'direct_to_isp_merchant' : 'pending_settlement',
                'provider_message' => $verified
                    ? 'Daraja confirmed the STK transaction.'
                    : 'Daraja has not returned authoritative successful transaction status.',
            ];
        } catch (ConnectionException|RuntimeException) {
            return [
                'success' => false,
                'reference' => $reference,
                'verification_status' => 'pending_verification',
                'provider_message' => 'Daraja status verification is temporarily unavailable.',
            ];
        }
    }

    private function accessToken(PaymentGateway $gateway): ?string
    {
        $credentials = $gateway->credentials;
        $key = trim((string) ($credentials['consumer_key'] ?? ''));
        $secret = trim((string) ($credentials['consumer_secret'] ?? ''));
        if ($key === '' || $secret === '') {
            return null;
        }

        $response = Http::acceptJson()
            ->withBasicAuth($key, $secret)
            ->connectTimeout(3)
            ->timeout(8)
            ->withOptions(['verify' => true, 'allow_redirects' => false])
            ->get($this->baseUrl($gateway) . '/oauth/v1/generate?grant_type=client_credentials');

        $token = $response->json('access_token');

        return $response->successful() && is_string($token) && $token !== '' ? $token : null;
    }

    private function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->is_sandbox
            ? 'https://sandbox.safaricom.co.ke'
            : 'https://api.safaricom.co.ke';
    }

    private function stkCallbackDetails(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $details = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['Name'])) {
                continue;
            }

            $key = match ($item['Name']) {
                'Amount' => 'amount',
                'PhoneNumber' => 'phone_number',
                default => null,
            };
            if ($key !== null) {
                $details[$key] = $item['Value'] ?? null;
            }
        }

        return $details;
    }

    public function getProviderCapabilitiesAndLimitations(): array
    {
        return [
            'provider'               => 'Safaricom M-Pesa Daraja (Paybill / Buy Goods Till / Pochi la Biashara)',
            'non_custodial'          => true,
            'direct_settlement'      => 'Instant settlement directly into the ISP’s Safaricom M-Pesa Paybill or Buy Goods Till merchant utility account. Smartoh never holds or pools funds.',
            'realtime_api_available' => true,
            'limitations'            => 'Standard personal Pochi la Biashara accounts without Daraja C2B/Business Till registration do not expose public real-time webhooks; such accounts must either upgrade to an authorized Daraja Shortcode/Till or use verified M-Pesa CSV/XLSX statement import.',
        ];
    }
}
