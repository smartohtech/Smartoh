<?php

namespace App\Services\Payments;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Services\Payments\Adapters\MpesaDarajaAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MpesaDarajaService
{
    public function __construct(
        protected PaymentOrchestratorService $orchestrator
    ) {}

    /**
     * Initiate M-Pesa STK Push (Lipa na M-Pesa Online) directly using the ISP's own authorized shortcode.
     * Displays 'Payment pending verification' until provider callback or status query confirms it.
     */
    public function initiateStkPush(Client $client, float $amount, ?Invoice $invoice = null, ?PaymentGateway $gateway = null): array
    {
        if (!$gateway) {
            $gateway = PaymentGateway::withoutGlobalScopes()
                ->where('tenant_id', $client->tenant_id)
                ->whereIn('provider', ['mpesa_daraja', 'mpesa_c2b', 'mpesa_till'])
                ->where('is_active', true)
                ->first();
        }

        if (!app()->environment(['local', 'testing'])) {
            if (!$gateway) {
                return ['success' => false, 'message' => 'No active M-Pesa Daraja gateway is configured for this ISP tenant.'];
            }

            $providerResult = app(MpesaDarajaAdapter::class)->initiatePayment($client, $amount, $invoice, $gateway);
            if (!$providerResult['success']) {
                return $providerResult;
            }

            $checkoutRequestId = $providerResult['checkout_request_id'];
            $payment = Payment::withoutGlobalScopes()->create([
                'tenant_id' => $client->tenant_id,
                'site_id' => $client->site_id,
                'client_id' => $client->id,
                'invoice_id' => $invoice?->id,
                'payment_gateway_id' => $gateway->id,
                'transaction_reference' => $providerResult['transaction_reference'],
                'external_transaction_id' => $checkoutRequestId,
                'payment_method' => 'mpesa_stk',
                'source_channel' => 'stk_callback',
                'amount' => $amount,
                'allocated_amount' => 0,
                'unallocated_amount' => $amount,
                'currency' => 'KES',
                'phone_number' => $providerResult['phone'],
                'account_reference' => $providerResult['transaction_reference'],
                'payer_name' => $client->name,
                'status' => 'pending',
                'verification_status' => 'pending_verification',
                'reconciliation_status' => 'unreconciled',
                'settlement_status' => 'pending_settlement',
                'activation_status' => 'not_started',
                'idempotency_key' => $checkoutRequestId,
                'raw_payload' => json_encode([
                    'CheckoutRequestID' => $checkoutRequestId,
                    'MerchantRequestID' => $providerResult['merchant_request_id'],
                    'Amount' => $amount,
                    'Shortcode' => $providerResult['shortcode'],
                ]),
            ]);

            return [
                'success' => true,
                'message' => $providerResult['message'],
                'checkout_request_id' => $checkoutRequestId,
                'reference' => $providerResult['transaction_reference'],
                'payment_id' => $payment->id,
            ];
        }

        $phone = preg_replace('/\D+/', '', (string) $client->phone);
        if (str_starts_with($phone, '0')) {
            $phone = '254' . substr($phone, 1);
        } elseif (str_starts_with($phone, '+254')) {
            $phone = substr($phone, 1);
        }
        $reference = 'SIM-' . strtoupper(Str::random(8));
        $checkoutRequestId = 'SIM-' . Str::uuid();

        $payment = Payment::withoutGlobalScopes()->create([
            'tenant_id'               => $client->tenant_id,
            'site_id'                 => $client->site_id,
            'client_id'               => $client->id,
            'invoice_id'              => $invoice?->id,
            'payment_gateway_id'      => $gateway?->id,
            'transaction_reference'   => $reference,
            'external_transaction_id' => $checkoutRequestId,
            'payment_method'          => 'mpesa_stk',
            'source_channel'          => 'stk_callback',
            'amount'                  => $amount,
            'allocated_amount'        => 0,
            'unallocated_amount'      => $amount,
            'currency'                => 'KES',
            'phone_number'            => $phone,
            'account_reference'       => $invoice?->invoice_number ?? $client->account_number,
            'payer_name'              => $client->name,
            'status'                  => 'pending',
            'verification_status'     => 'pending_verification',
            'reconciliation_status'   => 'unreconciled',
            'settlement_status'       => 'pending_settlement',
            'activation_status'       => 'not_started',
            'idempotency_key'         => $checkoutRequestId,
            'raw_payload'             => json_encode([
                'CheckoutRequestID' => $checkoutRequestId,
                'Amount'            => $amount,
                'Phone'             => $phone,
                'Shortcode'         => $gateway?->shortcode,
                'simulation_only'   => true,
            ]),
        ]);

        Log::info('M-Pesa STK simulation created; no provider request was made.', [
            'tenant_id' => $client->tenant_id,
            'client_id' => $client->id,
            'payment_id' => $payment->id,
        ]);

        return [
            'success'             => true,
            'message'             => "SIMULATION ONLY: no M-Pesa prompt was sent. Payment remains pending verification.",
            'checkout_request_id' => $checkoutRequestId,
            'reference'           => $reference,
            'payment_id'          => $payment->id,
        ];
    }

    /**
     * Reconcile callback with idempotency locking, multi-invoice allocation, and immediate network activation.
     */
    public function processCallback(array $callbackData): array
    {
        if (!app()->environment(['local', 'testing'])) {
            return ['success' => false, 'message' => 'Direct callback simulation is disabled outside local and test environments.'];
        }

        return DB::transaction(function () use ($callbackData) {
            $checkoutRequestId = $callbackData['Body']['stkCallback']['CheckoutRequestID'] ?? null;
            $resultCode = $callbackData['Body']['stkCallback']['ResultCode'] ?? 1;
            $resultDesc = $callbackData['Body']['stkCallback']['ResultDesc'] ?? 'Failed';

            if (!$checkoutRequestId) {
                return ['success' => false, 'message' => 'Missing CheckoutRequestID'];
            }

            $payment = Payment::withoutGlobalScopes()
                ->where(function ($q) use ($checkoutRequestId) {
                    $q->where('external_transaction_id', $checkoutRequestId)
                      ->orWhere('idempotency_key', $checkoutRequestId);
                })
                ->lockForUpdate()
                ->first();

            if (!$payment) {
                return ['success' => false, 'message' => 'Payment transaction not found'];
            }

            if ($payment->status === 'completed' && $payment->verification_status === 'verified') {
                return [
                    'success'      => true,
                    'is_duplicate' => true,
                    'message'      => 'Payment was already reconciled',
                    'receipt'      => $payment->external_transaction_id,
                    'payment_id'   => $payment->id,
                ];
            }

            if ($resultCode == 0) {
                $items = $callbackData['Body']['stkCallback']['CallbackMetadata']['Item'] ?? [];
                $receiptNumber = 'QGH' . rand(1000000, 9999999);
                $amount = (float) $payment->amount;
                $phone = $payment->phone_number;

                foreach ($items as $item) {
                    if (($item['Name'] ?? '') === 'MpesaReceiptNumber') {
                        $receiptNumber = (string) $item['Value'];
                    }
                    if (($item['Name'] ?? '') === 'Amount' && !empty($item['Value'])) {
                        $amount = (float) $item['Value'];
                    }
                    if (($item['Name'] ?? '') === 'PhoneNumber' && !empty($item['Value'])) {
                        $phone = (string) $item['Value'];
                    }
                }

                $reconciled = $this->orchestrator->recordAndReconcileVerifiedPayment(
                    $payment->tenant_id,
                    [
                        'event_id'                => $receiptNumber,
                        'external_transaction_id' => $receiptNumber,
                        'checkout_request_id'     => $checkoutRequestId,
                        'internal_reference'      => $payment->transaction_reference,
                        'account_reference'       => $payment->account_reference,
                        'amount'                  => $amount,
                        'currency'                => $payment->currency ?: 'KES',
                        'phone_number'            => $phone,
                        'payer_name'              => $payment->payer_name,
                        'status'                  => 'verified',
                        'settlement_status'       => 'direct_to_isp_merchant',
                        'payment_method'          => 'mpesa_stk',
                        'source_channel'          => 'stk_callback',
                    ],
                    $callbackData
                );

                return [
                    'success'      => true,
                    'receipt'      => $receiptNumber,
                    'payment_id'   => $reconciled->id,
                    'activation'   => $reconciled->activation_status,
                    'human_status' => $reconciled->human_lifecycle_status,
                ];
            } else {
                $payment->update([
                    'status'              => 'failed',
                    'verification_status' => 'rejected',
                    'raw_payload'         => json_encode($callbackData),
                ]);
                return ['success' => false, 'message' => $resultDesc];
            }
        });
    }
}
