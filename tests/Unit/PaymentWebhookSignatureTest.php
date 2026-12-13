<?php

namespace Tests\Unit;

use App\Models\PaymentGateway;
use App\Services\Payments\Adapters\BankStatementAndManualAdapter;
use App\Services\Payments\Adapters\MpesaDarajaAdapter;
use App\Services\Payments\Adapters\PaypalAdapter;
use App\Services\Payments\Adapters\PesapalAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentWebhookSignatureTest extends TestCase
{
    public function test_all_payment_adapters_reject_missing_secrets_and_payload_only_callbacks(): void
    {
        $body = json_encode([
            'TransID' => 'TEST-TRANSACTION',
            'OrderTrackingId' => 'TEST-TRACKING',
            'OrderMerchantReference' => 'TEST-REFERENCE',
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => ['id' => 'TEST-CAPTURE'],
        ], JSON_THROW_ON_ERROR);
        $request = Request::create('/callback', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $gateway = new PaymentGateway;

        foreach ($this->adapters() as $adapter) {
            $this->assertFalse($adapter->verifyWebhookSignature($request), $adapter->getProviderIdentifier());
            $this->assertFalse($adapter->verifyWebhookSignature($request, $gateway), $adapter->getProviderIdentifier());
        }
    }

    public function test_provider_native_callbacks_do_not_accept_a_generic_hmac_signature(): void
    {
        $body = json_encode(['event' => 'payment.completed'], JSON_THROW_ON_ERROR);
        $secret = 'test-only-webhook-secret';
        $gateway = new PaymentGateway(['webhook_secret' => $secret]);
        $signature = hash_hmac('sha256', $body, $secret);

        foreach ([new MpesaDarajaAdapter, new PaypalAdapter, new PesapalAdapter] as $adapter) {
            $request = Request::create('/callback', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
            $request->headers->set('X-Webhook-Signature', $signature);
            $this->assertFalse($adapter->verifyWebhookSignature($request, $gateway), $adapter->getProviderIdentifier());
        }

        $bankRequest = Request::create('/callback', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $bankRequest->headers->set('X-Webhook-Signature', $signature);
        $this->assertTrue((new BankStatementAndManualAdapter)->verifyWebhookSignature($bankRequest, $gateway));
    }

    public function test_daraja_stk_callback_requires_matching_provider_status_details(): void
    {
        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/v1/generate*' => Http::response(['access_token' => 'daraja-token']),
            'https://sandbox.safaricom.co.ke/mpesa/stkpushquery/v1/query' => Http::response([
                'ResponseCode' => '0',
                'ResultCode' => '0',
                'CheckoutRequestID' => 'ws_CO_123',
                'BusinessShortCode' => '409112',
                'AccountReference' => 'INV123',
                'CallbackMetadata' => ['Item' => [
                    ['Name' => 'Amount', 'Value' => 3000],
                    ['Name' => 'PhoneNumber', 'Value' => 254712345678],
                ]],
            ]),
        ]);
        $gateway = new PaymentGateway([
            'shortcode' => '409112',
            'is_sandbox' => true,
        ]);
        $gateway->credentials = [
            'consumer_key' => 'test-key',
            'consumer_secret' => 'test-secret',
            'passkey' => 'test-passkey',
        ];
        $body = json_encode(['Body' => ['stkCallback' => [
            'CheckoutRequestID' => 'ws_CO_123',
            'ResultCode' => 0,
            'AccountReference' => 'INV123',
            'CallbackMetadata' => ['Item' => [
                ['Name' => 'Amount', 'Value' => 3000],
                ['Name' => 'PhoneNumber', 'Value' => 254712345678],
            ]],
        ]]], JSON_THROW_ON_ERROR);
        $request = Request::create('/callback', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);

        $this->assertTrue((new MpesaDarajaAdapter)->verifyWebhookSignature($request, $gateway));
        Http::assertSentCount(2);
    }

    public function test_pesapal_callback_is_verified_by_provider_transaction_status(): void
    {
        Http::fake([
            'https://cybqa.pesapal.com/pesapalv3/api/Auth/RequestToken' => Http::response(['token' => 'pesapal-token']),
            'https://cybqa.pesapal.com/pesapalv3/api/Transactions/GetTransactionStatus*' => Http::response([
                'status_code' => 1,
                'payment_status_description' => 'Completed',
                'merchant_reference' => 'INV-123',
                'amount' => 3000,
                'currency' => 'KES',
                'confirmation_code' => 'PES-REF-01',
            ]),
        ]);
        $gateway = new PaymentGateway(['is_sandbox' => true]);
        $gateway->credentials = ['consumer_key' => 'pesapal-key', 'consumer_secret' => 'pesapal-secret'];
        $body = json_encode([
            'OrderTrackingId' => 'TRACK-123',
            'OrderMerchantReference' => 'INV-123',
            'amount' => 3000,
            'currency' => 'KES',
        ], JSON_THROW_ON_ERROR);
        $request = Request::create('/callback', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);

        $this->assertTrue((new PesapalAdapter)->verifyWebhookSignature($request, $gateway));
        Http::assertSentCount(2);
    }

    public function test_paypal_callback_requires_paypal_webhook_signature_verification(): void
    {
        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'paypal-token']),
            'https://api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => Http::response([
                'verification_status' => 'SUCCESS',
            ]),
        ]);
        $gateway = new PaymentGateway(['is_sandbox' => true]);
        $gateway->credentials = [
            'consumer_key' => 'paypal-client',
            'consumer_secret' => 'paypal-secret',
            'webhook_id' => 'WH-123',
        ];
        $body = json_encode(['id' => 'EVT-123', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['id' => 'CAP-123']], JSON_THROW_ON_ERROR);
        $request = Request::create('/callback', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $request->headers->set('PAYPAL-AUTH-ALGO', 'SHA256withRSA');
        $request->headers->set('PAYPAL-CERT-URL', 'https://api-m.sandbox.paypal.com/cert');
        $request->headers->set('PAYPAL-TRANSMISSION-ID', 'TRANSMISSION-123');
        $request->headers->set('PAYPAL-TRANSMISSION-SIG', 'provider-signature');
        $request->headers->set('PAYPAL-TRANSMISSION-TIME', '2026-03-01T10:00:00Z');

        $this->assertTrue((new PaypalAdapter)->verifyWebhookSignature($request, $gateway));
        Http::assertSentCount(2);
    }

    private function adapters(): array
    {
        return [
            new BankStatementAndManualAdapter,
            new MpesaDarajaAdapter,
            new PaypalAdapter,
            new PesapalAdapter,
        ];
    }
}
