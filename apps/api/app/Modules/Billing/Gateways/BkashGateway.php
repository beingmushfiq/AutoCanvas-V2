<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Subscription;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Official bKash Tokenized Checkout gateway (BDT, prepaid per period).
 * Redirect query parameters are never trusted: callbacks always call execute (or query on timeout)
 * server-to-server and validate amount, currency and merchantInvoiceNumber.
 */
final class BkashGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'bkash';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function isConfigured(): bool
    {
        $cfg = (array) config('billing.bkash');

        return is_string($cfg['app_key'] ?? null) && $cfg['app_key'] !== ''
            && is_string($cfg['app_secret'] ?? null) && $cfg['app_secret'] !== ''
            && is_string($cfg['username'] ?? null) && $cfg['username'] !== ''
            && is_string($cfg['password'] ?? null) && $cfg['password'] !== '';
    }

    public function createCheckout(CheckoutSession $session, CheckoutDetails $details): CheckoutResult
    {
        $this->assertConfigured();
        if (strtoupper($details->currency) !== 'BDT') {
            throw new ApiException('billing.currency_mismatch', 'bKash supports BDT payments only.', 422);
        }
        $token = $this->grantToken();
        $callback = rtrim((string) config('app.url'), '/').'/api/v1/billing/callbacks/bkash';
        $amountDecimal = number_format($details->amount / 100, 2, '.', '');

        $res = Http::timeout(20)->withHeaders([
            'Authorization' => $token,
            'X-APP-Key' => (string) config('billing.bkash.app_key'),
            'Accept' => 'application/json',
        ])->post($this->baseUrl().'/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => $session->workspace_id,
            'callbackURL' => $callback,
            'amount' => $amountDecimal,
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $session->id,
        ]);

        if (! $res->successful()) {
            throw new ApiException('billing.provider_error', 'bKash could not start checkout right now.', 502);
        }
        /** @var array<string, mixed> $body */
        $body = (array) $res->json();
        $paymentId = is_string($body['paymentID'] ?? null) ? $body['paymentID'] : '';
        $url = is_string($body['bkashURL'] ?? null) ? $body['bkashURL'] : '';
        if ($paymentId === '' || $url === '') {
            $reason = is_string($body['statusMessage'] ?? null) ? $body['statusMessage'] : 'Invalid response from bKash.';
            throw new ApiException('billing.provider_error', $reason, 502);
        }

        return new CheckoutResult($paymentId, $url, now()->toImmutable()->addMinutes(30));
    }

    /**
     * Executes (or queries after timeout) a bKash payment server-to-server.
     *
     * @return array{paid: bool, transaction_id: string, amount: int, currency: string, invoice_number: string, raw: array<string, mixed>}
     */
    public function verifyPayment(string $paymentId): array
    {
        $this->assertConfigured();
        $token = $this->grantToken();
        $headers = [
            'Authorization' => $token,
            'X-APP-Key' => (string) config('billing.bkash.app_key'),
            'Accept' => 'application/json',
        ];

        try {
            $res = Http::timeout(20)->withHeaders($headers)->post($this->baseUrl().'/tokenized/checkout/execute', [
                'paymentID' => $paymentId,
            ]);
            /** @var array<string, mixed> $body */
            $body = (array) $res->json();
        } catch (ConnectionException) {
            // Reconcile ambiguous network outcome via query API — never blindly re-charge.
            $res = Http::timeout(20)->withHeaders($headers)->post($this->baseUrl().'/tokenized/checkout/payment/status', [
                'paymentID' => $paymentId,
            ]);
            /** @var array<string, mixed> $body */
            $body = (array) $res->json();
        }

        $status = (string) ($body['transactionStatus'] ?? '');
        $currency = strtoupper((string) ($body['currency'] ?? ''));
        $amountRaw = (string) ($body['amount'] ?? '0');
        $amountMinor = is_numeric($amountRaw) ? (int) round(((float) $amountRaw) * 100) : 0;

        return [
            'paid' => $res->successful() && $status === 'Completed',
            'transaction_id' => (string) ($body['trxID'] ?? $paymentId),
            'amount' => $amountMinor,
            'currency' => $currency,
            'invoice_number' => (string) ($body['merchantInvoiceNumber'] ?? ''),
            'raw' => $body,
        ];
    }

    public function changePlan(Subscription $subscription, string $planKey, string $interval): void
    {
        throw new ApiException('billing.prepaid_plan', 'bKash subscriptions are prepaid per period. Start a renewal checkout to change plan.', 409);
    }

    public function cancel(Subscription $subscription): void
    {
        // Prepaid subscriptions simply do not auto-renew; access lasts until current_period_end.
        $subscription->forceFill(['cancel_at_period_end' => true, 'auto_renew' => false])->save();
    }

    public function resume(Subscription $subscription): void
    {
        throw new ApiException('billing.prepaid_plan', 'bKash does not auto-renew without a recurring agreement. Start a renewal checkout instead.', 409);
    }

    public function portalUrl(Subscription $subscription, string $returnUrl): ?string
    {
        return null;
    }

    public function parseWebhook(string $payload, array $headers): GatewayEvent
    {
        $secret = (string) config('billing.bkash.webhook_secret', '');
        if ($secret === '') {
            throw new WebhookRejected('bKash webhook secret is not configured.');
        }
        $signature = $headers['x-bkash-signature'] ?? '';
        $expected = hash_hmac('sha256', $payload, $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new WebhookRejected('Invalid bKash webhook signature.');
        }
        $data = json_decode($payload, true);
        if (! is_array($data)) {
            throw new WebhookRejected('Invalid JSON payload.');
        }
        $paymentId = (string) ($data['paymentID'] ?? '');
        $eventId = (string) ($data['trxID'] ?? $paymentId);
        if ($eventId === '') {
            throw new WebhookRejected('Missing bKash event identifier.');
        }

        return new GatewayEvent(
            $eventId,
            (($data['transactionStatus'] ?? '') === 'Completed') ? 'checkout.completed' : 'ignored',
            CarbonImmutable::now(),
            [
                'session_id' => $paymentId,
                'paid' => ($data['transactionStatus'] ?? '') === 'Completed',
                'amount' => is_numeric($data['amount'] ?? null) ? (int) round(((float) $data['amount']) * 100) : 0,
                'currency' => strtoupper((string) ($data['currency'] ?? '')),
            ],
        );
    }

    private function grantToken(): string
    {
        $cacheKey = 'billing:bkash:id_token';
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $res = Http::timeout(20)->withHeaders([
            'username' => (string) config('billing.bkash.username'),
            'password' => (string) config('billing.bkash.password'),
            'Accept' => 'application/json',
        ])->post($this->baseUrl().'/tokenized/checkout/token/grant', [
            'app_key' => (string) config('billing.bkash.app_key'),
            'app_secret' => (string) config('billing.bkash.app_secret'),
        ]);
        if (! $res->successful()) {
            throw new ApiException('billing.provider_error', 'Could not authenticate with bKash.', 502);
        }
        $token = (string) ($res->json('id_token') ?? '');
        if ($token === '') {
            throw new ApiException('billing.provider_error', 'bKash did not return an authorization token.', 502);
        }
        Cache::put($cacheKey, $token, now()->addMinutes(50));

        return $token;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('billing.bkash.api_base'), '/');
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new ApiException('billing.not_configured', 'bKash checkout is not configured on this deployment.', 503);
        }
    }
}
