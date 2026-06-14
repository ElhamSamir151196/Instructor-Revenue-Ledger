<?php

namespace App\Services\PaymentProvider;

use App\Contracts\PaymentProviderInterface;
use App\Exceptions\PaymentFailedException;
use App\Exceptions\PaymentTimeoutException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymobProvider implements PaymentProviderInterface
{
    private string $apiKey;
    private string $integrationId;
    private string $iframeId;
    private string $baseUrl = 'https://accept.paymob.com/api';

    public function __construct()
    {
        $this->apiKey        = config('revenue.paymob_api_key');
        $this->integrationId = config('revenue.paymob_integration_id');
        $this->iframeId      = config('revenue.paymob_iframe_id');
    }

    public function pay(
        string $idempotencyKey,
        int $amountCents,
        string $recipientAccount
    ): PaymentResponse {
        try {
            // Step 1: Auth token
            $authToken = $this->getAuthToken();

            // Step 2: Register order
            $orderId = $this->registerOrder($authToken, $amountCents, $idempotencyKey);

            // Step 3: Payment token
            $paymentToken = $this->getPaymentToken(
                $authToken,
                $orderId,
                $amountCents,
                $recipientAccount
            );

            // Step 4: Pay via API (wallet/bank transfer)
            $response = Http::timeout(25)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post("{$this->baseUrl}/acceptance/payments/pay", [
                    'source' => [
                        'identifier' => $recipientAccount,
                        'subtype'    => 'WALLET',
                    ],
                    'payment_token' => $paymentToken,
                ]);

            if ($response->successful() && $response->json('success')) {
                return new PaymentResponse(
                    success: true,
                    ref: (string) $response->json('id'),
                );
            }

            throw new PaymentFailedException(
                $response->json('detail') ?? 'Paymob payment failed'
            );

        } catch (PaymentFailedException $e) {
            throw $e;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new PaymentTimeoutException('Paymob connection timed out: ' . $e->getMessage());
        } catch (\Exception $e) {
            Log::error('PaymobProvider::pay unexpected error', [
                'idempotency_key' => $idempotencyKey,
                'error'           => $e->getMessage(),
            ]);
            throw new PaymentFailedException('Unexpected error: ' . $e->getMessage());
        }
    }

    public function checkStatus(string $idempotencyKey): PaymentStatusResponse
    {
        try {
            $authToken = $this->getAuthToken();

            $response = Http::timeout(15)
                ->get("{$this->baseUrl}/acceptance/transactions", [
                    'auth_token'      => $authToken,
                    'merchant_ref_id' => $idempotencyKey,
                ]);

            if ($response->successful()) {
                $results = $response->json('results', []);
                if (!empty($results)) {
                    $transaction = $results[0];
                    return new PaymentStatusResponse(
                        $transaction['success'] ? 'paid' : 'failed'
                    );
                }
            }

            return new PaymentStatusResponse('pending');

        } catch (\Exception $e) {
            Log::warning('PaymobProvider::checkStatus failed', [
                'idempotency_key' => $idempotencyKey,
                'error'           => $e->getMessage(),
            ]);
            return new PaymentStatusResponse('pending');
        }
    }

    // ─── Private helpers ────────────────────────────────────────────

    private function getAuthToken(): string
    {
        $response = Http::timeout(15)
            ->post("{$this->baseUrl}/auth/tokens", [
                'api_key' => $this->apiKey,
            ]);

        if (!$response->successful()) {
            throw new PaymentFailedException('Paymob auth failed');
        }

        return $response->json('token');
    }

    private function registerOrder(
        string $authToken,
        int $amountCents,
        string $merchantRef
    ): int {
        $response = Http::timeout(15)
            ->post("{$this->baseUrl}/ecommerce/orders", [
                'auth_token'     => $authToken,
                'delivery_needed' => false,
                'amount_cents'   => $amountCents,
                'currency'       => 'EGP',
                'merchant_order_id' => $merchantRef,
                'items'          => [],
            ]);

        if (!$response->successful()) {
            throw new PaymentFailedException('Paymob order registration failed');
        }

        return $response->json('id');
    }

    private function getPaymentToken(
        string $authToken,
        int $orderId,
        int $amountCents,
        string $recipientAccount
    ): string {
        $response = Http::timeout(15)
            ->post("{$this->baseUrl}/acceptance/payment_keys", [
                'auth_token'     => $authToken,
                'amount_cents'   => $amountCents,
                'expiration'     => 3600,
                'order_id'       => $orderId,
                'currency'       => 'EGP',
                'integration_id' => $this->integrationId,
                'billing_data'   => [
                    'first_name'      => 'Instructor',
                    'last_name'       => 'Payout',
                    'email'           => 'payout@platform.com',
                    'phone_number'    => $recipientAccount,
                    'apartment'       => 'NA',
                    'floor'           => 'NA',
                    'street'          => 'NA',
                    'building'        => 'NA',
                    'shipping_method' => 'NA',
                    'postal_code'     => 'NA',
                    'city'            => 'NA',
                    'country'         => 'EG',
                    'state'           => 'NA',
                ],
            ]);

        if (!$response->successful()) {
            throw new PaymentFailedException('Paymob payment key failed');
        }

        return $response->json('token');
    }
}