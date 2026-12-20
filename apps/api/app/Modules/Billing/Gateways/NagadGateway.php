<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Subscription;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

/**
 * Official Nagad PGW Merchant API gateway (BDT, prepaid per period, RSA signed & encrypted).
 * Redirect callbacks are never trusted: verifyPayment() checks status, orderId, amount & currency
 * directly with Nagad's verification endpoint.
 */
final class NagadGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'nagad';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function isConfigured(): bool
    {
        $cfg = (array) config('billing.nagad');

        return is_string($cfg['merchant_id'] ?? null) && $cfg['merchant_id'] !== ''
            && is_string($cfg['public_key'] ?? null) && $cfg['public_key'] !== ''
            && is_string($cfg['private_key'] ?? null) && $cfg['private_key'] !== '';
    }

    public function createCheckout(CheckoutSession $session, CheckoutDetails $details): CheckoutResult
    {
        $this->assertConfigured();
        if (strtoupper($details->currency) !== 'BDT') {
            throw new ApiException('billing.currency_mismatch', 'Nagad supports BDT payments only.', 422);
        }

        $merchantId = (string) config('billing.nagad.merchant_id');
        $orderId = 'AC'.strtoupper(substr(str_replace('-', '', $session->id), 0, 18));
        $datetime = now('Asia/Dhaka')->format('YmdHis');
        $challenge = bin2hex(random_bytes(20));

        $sensitive = json_encode([
            'merchantId' => $merchantId,
            'datetime' => $datetime,
            'orderId' => $orderId,
            'challenge' => $challenge,
        ], JSON_THROW_ON_ERROR);

        $initRes = Http::timeout(20)->withHeaders([
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => '127.0.0.1',
            'X-KM-Client-Type' => 'PC_WEB',
            'Accept' => 'application/json',
        ])->post("{$this->baseUrl()}/check-out/initialize/{$merchantId}/{$orderId}", [
            'dateTime' => $datetime,
            'sensitiveData' => $this->encryptWithPublicKey($sensitive),
            'signature' => $this->signWithPrivateKey($sensitive),
        ]);

        if (! $initRes->successful()) {
            throw new ApiException('billing.provider_error', 'Nagad could not initialize checkout right now.', 502);
        }
        $encryptedInit = (string) ($initRes->json('sensitiveData') ?? '');
        /** @var array<string, mixed> $initData */
        $initData = (array) json_decode($this->decryptWithPrivateKey($encryptedInit), true);
        $paymentRefId = (string) ($initData['paymentReferenceId'] ?? '');
        $serverChallenge = (string) ($initData['challenge'] ?? '');
        if ($paymentRefId === '' || $serverChallenge === '') {
            throw new ApiException('billing.provider_error', 'Invalid initialization response from Nagad.', 502);
        }

        $amountDecimal = number_format($details->amount / 100, 2, '.', '');
        $completeSensitive = json_encode([
            'merchantId' => $merchantId,
            'orderId' => $orderId,
            'currencyCode' => '050',
            'amount' => $amountDecimal,
            'challenge' => $serverChallenge,
        ], JSON_THROW_ON_ERROR);

        $callback = rtrim((string) config('app.url'), '/').'/api/v1/billing/callbacks/nagad';
        $completeRes = Http::timeout(20)->withHeaders([
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => '127.0.0.1',
            'X-KM-Client-Type' => 'PC_WEB',
            'Accept' => 'application/json',
        ])->post("{$this->baseUrl()}/check-out/complete/{$paymentRefId}", [
            'sensitiveData' => $this->encryptWithPublicKey($completeSensitive),
            'signature' => $this->signWithPrivateKey($completeSensitive),
            'merchantCallbackURL' => $callback,
            'additionalMerchantInfo' => ['session_id' => $session->id],
        ]);

        if (! $completeRes->successful()) {
            throw new ApiException('billing.provider_error', 'Nagad could not complete checkout setup.', 502);
        }
        $url = (string) ($completeRes->json('callBackUrl') ?? '');
        if ($url === '') {
            throw new ApiException('billing.provider_error', 'Nagad did not return a checkout URL.', 502);
        }

        $session->forceFill(['gateway_reference' => $orderId])->save();

        return new CheckoutResult($paymentRefId, $url, now()->toImmutable()->addMinutes(30));
    }

    /**
     * Server-to-server verification of a Nagad payment reference.
     *
     * @return array{paid: bool, transaction_id: string, amount: int, currency: string, order_id: string, raw: array<string, mixed>}
     */
    public function verifyPayment(string $paymentRefId): array
    {
        $this->assertConfigured();
        $res = Http::timeout(20)->withHeaders(['Accept' => 'application/json'])
            ->get("{$this->baseUrl()}/verify/payment/{$paymentRefId}");

        /** @var array<string, mixed> $body */
        $body = (array) $res->json();
        $status = (string) ($body['status'] ?? '');
        $code = (string) ($body['currencyCode'] ?? '');
        $currency = $code === '050' ? 'BDT' : strtoupper($code);
        $amountRaw = (string) ($body['amount'] ?? '0');
        $amountMinor = is_numeric($amountRaw) ? (int) round(((float) $amountRaw) * 100) : 0;

        return [
            'paid' => $res->successful() && $status === 'Success',
            'transaction_id' => (string) ($body['issuerPaymentRefNo'] ?? $paymentRefId),
            'amount' => $amountMinor,
            'currency' => $currency,
            'order_id' => (string) ($body['orderId'] ?? ''),
            'raw' => $body,
        ];
    }

    public function changePlan(Subscription $subscription, string $planKey, string $interval): void
    {
        throw new ApiException('billing.prepaid_plan', 'Nagad subscriptions are prepaid per period. Start a renewal checkout to change plan.', 409);
    }

    public function cancel(Subscription $subscription): void
    {
        $subscription->forceFill(['cancel_at_period_end' => true, 'auto_renew' => false])->save();
    }

    public function resume(Subscription $subscription): void
    {
        throw new ApiException('billing.prepaid_plan', 'Nagad does not support automatic recurring charges. Start a renewal checkout instead.', 409);
    }

    public function portalUrl(Subscription $subscription, string $returnUrl): ?string
    {
        return null;
    }

    public function parseWebhook(string $payload, array $headers): GatewayEvent
    {
        $secret = (string) config('billing.nagad.webhook_secret', '');
        if ($secret === '') {
            throw new WebhookRejected('Nagad webhook secret is not configured.');
        }
        $signature = $headers['x-nagad-signature'] ?? '';
        $expected = hash_hmac('sha256', $payload, $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new WebhookRejected('Invalid Nagad webhook signature.');
        }
        $data = json_decode($payload, true);
        if (! is_array($data)) {
            throw new WebhookRejected('Invalid JSON payload.');
        }
        $ref = (string) ($data['paymentRefId'] ?? '');
        $eventId = (string) ($data['issuerPaymentRefNo'] ?? $ref);
        if ($eventId === '') {
            throw new WebhookRejected('Missing Nagad event identifier.');
        }

        return new GatewayEvent(
            $eventId,
            (($data['status'] ?? '') === 'Success') ? 'checkout.completed' : 'ignored',
            CarbonImmutable::now(),
            [
                'session_id' => $ref,
                'paid' => ($data['status'] ?? '') === 'Success',
                'amount' => is_numeric($data['amount'] ?? null) ? (int) round(((float) $data['amount']) * 100) : 0,
                'currency' => ((string) ($data['currencyCode'] ?? '')) === '050' ? 'BDT' : strtoupper((string) ($data['currencyCode'] ?? '')),
            ],
        );
    }

    private function encryptWithPublicKey(string $data): string
    {
        $key = $this->normalizePem((string) config('billing.nagad.public_key'), 'PUBLIC KEY');
        $encrypted = '';
        if (! openssl_public_encrypt($data, $encrypted, $key)) {
            throw new ApiException('billing.provider_error', 'Failed to encrypt Nagad payload.', 502);
        }

        return base64_encode($encrypted);
    }

    private function decryptWithPrivateKey(string $encoded): string
    {
        $key = $this->normalizePem((string) config('billing.nagad.private_key'), 'PRIVATE KEY');
        $raw = base64_decode($encoded, true);
        $decrypted = '';
        if ($raw === false || ! openssl_private_decrypt($raw, $decrypted, $key)) {
            throw new ApiException('billing.provider_error', 'Failed to decrypt Nagad response.', 502);
        }

        return $decrypted;
    }

    private function signWithPrivateKey(string $data): string
    {
        $key = $this->normalizePem((string) config('billing.nagad.private_key'), 'PRIVATE KEY');
        $signature = '';
        if (! openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new ApiException('billing.provider_error', 'Failed to sign Nagad request.', 502);
        }

        return base64_encode($signature);
    }

    private function normalizePem(string $value, string $type): string
    {
        $trimmed = trim($value);
        if (str_contains($trimmed, 'BEGIN')) {
            return $trimmed;
        }

        return "-----BEGIN {$type}-----\n".chunk_split($trimmed, 64, "\n")."-----END {$type}-----";
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('billing.nagad.api_base'), '/');
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new ApiException('billing.not_configured', 'Nagad checkout is not configured on this deployment.', 503);
        }
    }
}
