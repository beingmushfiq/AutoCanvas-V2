<?php

declare(strict_types=1);

use App\Modules\Billing\Application\BillingService;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Invoice;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\Billing\Notifications\BillingNotification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Cache::flush();
    Notification::fake();
    [$this->owner, $this->ws] = orgOwner(name: 'Stage 17 Org');
    $this->actingAs($this->owner);
});

it('exposes BDT prices, honest gateway availability, and Advertising entitlements across all plans', function (): void {
    config([
        'billing.bkash.app_key' => null,
        'billing.nagad.merchant_id' => null,
    ]);

    $data = $this->getJson("/api/v1/workspaces/{$this->ws->id}/billing/plans")->assertOk()->json('data');
    expect($data['currencies'])->toBe(['USD', 'BDT']);

    $gateways = collect($data['gateways'])->keyBy('key');
    expect($gateways['bkash']['enabled'])->toBeFalse()
        ->and($gateways['bkash']['recurring'])->toBeFalse()
        ->and($gateways['nagad']['enabled'])->toBeFalse()
        ->and($gateways['nagad']['recurring'])->toBeFalse();

    $plans = collect($data['plans'])->keyBy('key');
    expect($plans['free']['prices_bdt']['month'])->toBe(0)
        ->and($plans['free']['entitlements']['ad_accounts'])->toBe(0)
        ->and($plans['free']['entitlements']['ad_ai_optimization'])->toBeFalse()
        ->and($plans['creator']['prices_bdt']['month'])->toBe(190000)
        ->and($plans['creator']['entitlements']['ad_accounts'])->toBe(1)
        ->and($plans['creator']['entitlements']['active_ad_campaigns'])->toBe(5)
        ->and($plans['creator']['entitlements']['ad_automation_rules'])->toBe(2)
        ->and($plans['creator']['entitlements']['ad_history_days'])->toBe(90)
        ->and($plans['pro']['prices_bdt']['month'])->toBe(490000)
        ->and($plans['pro']['entitlements']['ad_accounts'])->toBe(4)
        ->and($plans['pro']['entitlements']['ad_ai_optimization'])->toBeTrue()
        ->and($plans['agency']['prices_bdt']['month'])->toBe(1490000)
        ->and($plans['agency']['entitlements']['ad_accounts'])->toBe(15)
        ->and($plans['agency']['entitlements']['active_ad_campaigns'])->toBe(100)
        ->and($plans['agency']['entitlements']['ad_history_days'])->toBe(730);

    // Unconfigured bKash refuses honestly with 503.
    $this->postJson("/api/v1/workspaces/{$this->ws->id}/billing/checkout", [
        'plan' => 'pro', 'interval' => 'month', 'currency' => 'BDT', 'gateway' => 'bkash',
    ])->assertStatus(503)->assertJsonPath('error.code', 'billing.not_configured');
});

it('completes bKash tokenized checkout strictly server-to-server, handles timeout query fallback, rejects amount mismatch, and is idempotent', function (): void {
    config([
        'billing.bkash.api_base' => 'https://bkash.test/v1',
        'billing.bkash.app_key' => 'bk_key',
        'billing.bkash.app_secret' => 'bk_secret',
        'billing.bkash.username' => 'bk_user',
        'billing.bkash.password' => 'bk_pass',
    ]);

    Http::fake([
        'bkash.test/v1/tokenized/checkout/token/grant' => Http::response(['id_token' => 'tok_123']),
        'bkash.test/v1/tokenized/checkout/create' => Http::response(['paymentID' => 'PAY_BK_1', 'bkashURL' => 'https://bkash.test/pay/PAY_BK_1']),
    ]);

    $checkout = $this->postJson("/api/v1/workspaces/{$this->ws->id}/billing/checkout", [
        'plan' => 'pro', 'interval' => 'month', 'currency' => 'BDT', 'gateway' => 'bkash',
    ])->assertOk()->json('data');

    expect($checkout['gateway'])->toBe('bkash')
        ->and($checkout['currency'])->toBe('BDT')
        ->and($checkout['url'])->toBe('https://bkash.test/pay/PAY_BK_1');

    $session = CheckoutSession::query()->findOrFail($checkout['session_id']);
    expect($session->amount)->toBe(490000);

    // Tampered amount must NOT activate subscription.
    Http::fake([
        'bkash.test/v1/tokenized/checkout/execute' => Http::response([
            'paymentID' => 'PAY_BK_1', 'trxID' => 'TRX_BAD', 'transactionStatus' => 'Completed',
            'amount' => '10.00', 'currency' => 'BDT', 'merchantInvoiceNumber' => $session->id,
        ]),
    ]);
    $this->get('/api/v1/billing/callbacks/bkash?paymentID=PAY_BK_1&status=success')
        ->assertRedirect(rtrim((string) config('app.web_url'), '/').'/billing?checkout=failed');
    expect(Subscription::query()->where('workspace_id', $this->ws->id)->exists())->toBeFalse();

    // Valid execute after connection timeout falls back to status query.
    $attempts = 0;
    Http::fake(function ($req) use (&$attempts, $session) {
        if (str_contains($req->url(), '/execute')) {
            $attempts++;
            throw new ConnectionException('Simulated timeout');
        }
        if (str_contains($req->url(), '/payment/status')) {
            return Http::response([
                'paymentID' => 'PAY_BK_1', 'trxID' => 'TRX_GOOD_1', 'transactionStatus' => 'Completed',
                'amount' => '4900.00', 'currency' => 'BDT', 'merchantInvoiceNumber' => $session->id,
            ]);
        }

        return Http::response(['id_token' => 'tok_123']);
    });

    $this->get('/api/v1/billing/callbacks/bkash?paymentID=PAY_BK_1&status=success')
        ->assertRedirect(rtrim((string) config('app.web_url'), '/').'/billing?checkout=done');
    expect($attempts)->toBe(1);

    $sub = Subscription::query()->where('workspace_id', $this->ws->id)->firstOrFail();
    expect($sub->plan_key)->toBe('pro')
        ->and($sub->gateway)->toBe('bkash')
        ->and($sub->currency)->toBe('BDT')
        ->and($sub->auto_renew)->toBeFalse()
        ->and(Invoice::query()->where('workspace_id', $this->ws->id)->where('currency', 'BDT')->where('amount_paid', 490000)->count())->toBe(1);

    // Replay is idempotent: no duplicate invoice.
    $this->get('/api/v1/billing/callbacks/bkash?paymentID=PAY_BK_1&status=success')
        ->assertRedirect(rtrim((string) config('app.web_url'), '/').'/billing?checkout=done');
    expect(Invoice::query()->where('workspace_id', $this->ws->id)->count())->toBe(1);
});

it('completes Nagad RSA checkout and server-side verification, then sends prepaid renewal reminders on tick', function (): void {
    $opensslArgs = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    if (file_exists('C:\\tools\\php85\\extras\\ssl\\openssl.cnf')) {
        $opensslArgs['config'] = 'C:\\tools\\php85\\extras\\ssl\\openssl.cnf';
    }
    $keyPair = openssl_pkey_new($opensslArgs);
    if ($keyPair === false) {
        $this->markTestSkipped('OpenSSL RSA key generation unavailable.');
    }
    $privateKey = '';
    openssl_pkey_export($keyPair, $privateKey, null, $opensslArgs);
    $details = openssl_pkey_get_details($keyPair);
    $publicKey = (string) ($details['key'] ?? '');

    config([
        'billing.nagad.api_base' => 'https://nagad.test/api/dfs',
        'billing.nagad.merchant_id' => 'M12345',
        'billing.nagad.public_key' => $publicKey,
        'billing.nagad.private_key' => $privateKey,
    ]);

    $initCount = 0;
    $orderRef = '';
    Http::fake(function ($req) use (&$initCount, &$orderRef, $publicKey) {
        if (str_contains($req->url(), '/check-out/initialize/')) {
            $initCount++;
            $ref = "NG_REF_{$initCount}";
            $payload = json_encode(['paymentReferenceId' => $ref, 'challenge' => "CHAL_{$initCount}"], JSON_THROW_ON_ERROR);
            $encrypted = '';
            openssl_public_encrypt($payload, $encrypted, $publicKey);

            return Http::response(['sensitiveData' => base64_encode($encrypted)]);
        }
        if (str_contains($req->url(), '/check-out/complete/NG_REF_')) {
            $ref = basename($req->url());

            return Http::response(['callBackUrl' => "https://nagad.test/pay/{$ref}"]);
        }
        if (str_contains($req->url(), '/verify/payment/NG_REF_1')) {
            return Http::response([
                'status' => 'Success', 'orderId' => $orderRef,
                'amount' => '1900.00', 'currencyCode' => '050', 'issuerPaymentRefNo' => 'NG_ISS_1',
            ]);
        }

        return Http::response([], 404);
    });

    $checkout = $this->postJson("/api/v1/workspaces/{$this->ws->id}/billing/checkout", [
        'plan' => 'creator', 'interval' => 'month', 'currency' => 'BDT', 'gateway' => 'nagad',
    ])->assertOk()->json('data');

    $session = CheckoutSession::query()->findOrFail($checkout['session_id']);
    $orderRef = (string) $session->gateway_reference;
    expect($checkout['gateway'])->toBe('nagad')
        ->and($orderRef)->not->toBe('');

    $this->get('/api/v1/billing/callbacks/nagad?payment_ref_id=NG_REF_1&status=Success')
        ->assertRedirect(rtrim((string) config('app.web_url'), '/').'/billing?checkout=done');

    $sub = Subscription::query()->where('workspace_id', $this->ws->id)->firstOrFail();
    expect($sub->plan_key)->toBe('creator')
        ->and($sub->gateway)->toBe('nagad')
        ->and($sub->auto_renew)->toBeFalse()
        ->and(app(Entitlements::class)->limit($this->ws, 'ad_accounts'))->toBe(1);

    // Move expiry inside reminder window and run tick.
    $sub->forceFill(['current_period_end' => now()->addDays(2)])->save();
    app(BillingService::class)->tick();
    Notification::assertSentTo($this->owner, BillingNotification::class);
    expect($sub->refresh()->renewal_reminded_at)->not->toBeNull();

    // Start prepaid renewal checkout (returns NG_REF_2).
    $this->postJson("/api/v1/workspaces/{$this->ws->id}/billing/subscription/renew", ['gateway' => 'nagad'])
        ->assertOk()->assertJsonPath('data.gateway', 'nagad');
});
