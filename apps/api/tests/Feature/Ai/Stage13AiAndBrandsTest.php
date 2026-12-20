<?php

declare(strict_types=1);

use App\Modules\Ai\Application\OutputChecker;
use App\Modules\Ai\Application\PromptBuilder;
use App\Modules\Ai\Domain\AiImageJob;
use App\Modules\Ai\Providers\ImageRequest;
use App\Modules\Ai\Providers\OpenAiImageProvider;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Billing\Notifications\LowCreditsNotification;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('saves and validates brand colors, fonts and location in the profile draft', function (): void {
    [$user, $ws] = orgOwner();
    $brand = $this->actingAs($user)->postJson("/api/v1/workspaces/{$ws->id}/brands", [
        'name' => 'Kora Coffee',
    ])->assertCreated()->json('data.id');

    $rev = $this->actingAs($user)->putJson("/api/v1/workspaces/{$ws->id}/brands/{$brand}/profile/draft", [
        'revision' => 1,
        'profile' => [
            'positioning' => 'Small-batch coffee roasters',
            'colors' => ['primary' => '#112233', 'secondary' => '#445566', 'accent' => '#AA3322'],
            'fonts' => ['heading' => 'Fraunces', 'body' => 'Inter'],
            'location' => ['country' => 'Bangladesh', 'region' => 'Dhaka', 'city' => 'Dhaka'],
        ],
    ])->assertOk()
        ->assertJsonPath('data.profile.colors.primary', '#112233')
        ->assertJsonPath('data.profile.fonts.heading', 'Fraunces')
        ->assertJsonPath('data.profile.location.city', 'Dhaka')
        ->json('data.revision');

    $this->actingAs($user)->putJson("/api/v1/workspaces/{$ws->id}/brands/{$brand}/profile/draft", [
        'revision' => $rev,
        'profile' => [
            'colors' => ['primary' => 'not-a-hex'],
        ],
    ])->assertStatus(422);
});

it('builds grounded prompts for research, strategy and Bangla/Banglish translation', function (): void {
    [$user, $ws] = orgOwner();
    $brandId = approvedBrand($this->actingAs($user), $ws, 'Prompt Brand');
    $brand = Brand::query()->findOrFail($brandId);
    $profile = BrandProfileVersion::query()->findOrFail($brand->approved_profile_version_id);
    $builder = new PromptBuilder;

    $research = $builder->build('research', $brand, $profile, ['instructions' => 'Summarize sources', 'variants' => 1], []);
    expect($research['system'])->toContain('sourced research brief');

    $strategy = $builder->build('strategy', $brand, $profile, ['instructions' => 'Q1 launch plan', 'variants' => 1], []);
    expect($strategy['system'])->toContain('campaign strategy outline');

    $translation = $builder->build('translation', $brand, $profile, [
        'instructions' => 'Keep tone warm',
        'draft' => 'Fresh beans roasted daily.',
        'target_language' => 'Banglish',
        'variants' => 2,
    ], []);
    expect($translation['system'])->toContain('Banglish')
        ->and($translation['user'])->toContain('<target_language>Banglish</target_language>');
});

it('runs research, strategy and translation through the AI studio API', function (string $task, ?string $draft, ?string $lang): void {
    [$user, $ws] = orgOwner();
    $brandId = approvedBrand($this->actingAs($user), $ws, 'Studio Brand');

    $res = $this->actingAs($user)->postJson("/api/v1/workspaces/{$ws->id}/ai/generations", [
        'task_type' => $task,
        'brand_id' => $brandId,
        'instructions' => 'Create concise output for our launch',
        'draft' => $draft,
        'target_language' => $lang,
        'variants' => 1,
        'provider' => 'simulated',
        'billing_mode' => 'auto',
    ])->assertStatus(202)->json('data');

    expect($res['task_type'])->toBe($task)
        ->and($res['outputs'][0]['moderation_status'])->toBe('clean');
})->with([
    'research' => ['research', null, null],
    'strategy' => ['strategy', null, null],
    'translation' => ['translation', 'Hello Dhaka!', 'Bangla'],
]);

it('evaluates outputs for moderation, prohibited rules, avoided terms and testimonials', function (): void {
    $checker = new OutputChecker;
    $profile = [
        'voice' => ['avoided_terms' => ['cheap']],
        'rules' => [
            ['type' => 'prohibited_claim', 'text' => 'fda approved', 'severity' => 'block'],
            ['type' => 'prohibited_topic', 'text' => 'politics', 'severity' => 'warn'],
        ],
    ];

    $flagged = $checker->check(
        'Our cheap tea is FDA approved and cures cancer. Visit https://evil.example/x. I lost 10kg!',
        1,
        $profile,
        30,
        ['https://trusted.example/source'],
        false,
    );
    $codes = array_column($flagged[0]['issues'], 'code');
    expect($codes)->toContain('too_long', 'avoided_term', 'prohibited_rule', 'unverified_link', 'testimonial_claim', 'moderation_flagged')
        ->and(OutputChecker::moderationStatus($flagged[0]['issues']))->toBe('blocked');

    $clean = $checker->check('Freshly roasted coffee from Dhaka.', 1, $profile, 200, [], false);
    expect(OutputChecker::moderationStatus($clean[0]['issues']))->toBe('clean');
});

it('sends a low-credit alert at most once per calendar month when crossing threshold', function (): void {
    Notification::fake();
    [$user, $ws] = orgOwner();
    $this->actingAs($user)->putJson("/api/v1/workspaces/{$ws->id}/ai/credits/alert", [
        'low_credit_threshold' => 2400,
    ])->assertOk()->assertJsonPath('data.low_credit_threshold', 2400);

    $ledger = app(CreditLedger::class);
    $ledger->ensureMonthlyAllowance($ws);
    $ledger->reserve($ws, 150, 'res-1');
    $ledger->settle($ws, 'job-1', 150, 150);

    Notification::assertSentTo($user, LowCreditsNotification::class);

    // Second charge in the same month must not spam another alert.
    $ledger->reserve($ws, 50, 'res-2');
    $ledger->settle($ws, 'job-2', 50, 50);
    Notification::assertSentToTimes($user, LowCreditsNotification::class, 1);
});

it('generates a labelled simulated AI image into the media library and settles credits', function (): void {
    [$user, $ws] = orgOwner();
    $brandId = approvedBrand($this->actingAs($user), $ws, 'Visual Brand');

    $providers = $this->actingAs($user)->getJson("/api/v1/workspaces/{$ws->id}/ai/image-providers")
        ->assertOk()->json('data');
    expect(array_column($providers, 'key'))->toContain('simulated', 'openai');

    $job = $this->actingAs($user)->postJson("/api/v1/workspaces/{$ws->id}/ai/images", [
        'brand_id' => $brandId,
        'prompt' => 'Warm minimalist coffee cup on wooden desk',
        'size' => '1024x1024',
        'provider' => 'simulated',
        'billing_mode' => 'auto',
    ])->assertStatus(202)->json('data');

    $fetched = $this->actingAs($user)->getJson("/api/v1/workspaces/{$ws->id}/ai/images/{$job['id']}")
        ->assertOk()->json('data');
    expect($fetched['status'])->toBe('completed')
        ->and($fetched['is_simulated'])->toBeTrue()
        ->and($fetched['media_asset_id'])->not->toBeNull()
        ->and($fetched['charged_credits'])->toBe(40);

    $asset = MediaAsset::query()->findOrFail($fetched['media_asset_id']);
    expect($asset->content_class)->toBe('synthetic')
        ->and($asset->mime_type)->toBe('image/png')
        ->and($asset->origin)->toBe('library');
});

it('rejects non-raster bytes from an image provider and releases held credits', function (): void {
    $storage = app(MediaStorage::class);
    $beforeCount = MediaAsset::query()->count();

    Http::fake([
        'https://api.openai.com/v1/images/generations' => Http::response([
            'data' => [['b64_json' => base64_encode('<svg onload="alert(1)"></svg>')]],
        ], 200),
    ]);
    config([
        'ai.image_providers.openai.model' => 'gpt-image-1',
        'ai.image_providers.openai.managed_key' => 'sk-test-12345678',
        'ai.image_providers.openai.price' => [
            'usd_per_image_micros' => 40000,
            'source' => 'test',
            'verified_at' => now()->toDateString(),
        ],
    ]);

    [$user, $ws] = orgOwner();
    $brandId = approvedBrand($this->actingAs($user), $ws, 'Safe Brand');
    app(CreditLedger::class)->ensureMonthlyAllowance($ws);
    $startBalance = app(CreditLedger::class)->balance($ws);

    $job = $this->actingAs($user)->postJson("/api/v1/workspaces/{$ws->id}/ai/images", [
        'brand_id' => $brandId,
        'prompt' => 'Test unsafe svg rejection',
        'size' => '1024x1024',
        'provider' => 'openai',
        'billing_mode' => 'managed',
    ])->assertStatus(202)->json('data');

    $row = AiImageJob::query()->findOrFail($job['id']);
    expect($row->status)->toBe(AiImageJob::FAILED)
        ->and($row->media_asset_id)->toBeNull()
        ->and(MediaAsset::query()->count())->toBe($beforeCount)
        ->and(app(CreditLedger::class)->balance($ws))->toBe($startBalance);
    expect($storage)->not->toBeNull();
});

it('recovers stuck AI image jobs via ai:recover-stuck and releases credits', function (): void {
    [$user, $ws] = orgOwner();
    $brandId = approvedBrand($this->actingAs($user), $ws, 'Stuck Brand');
    $ledger = app(CreditLedger::class);
    $ledger->ensureMonthlyAllowance($ws);
    $startBalance = $ledger->balance($ws);

    $job = AiImageJob::query()->create([
        'workspace_id' => $ws->id,
        'brand_id' => $brandId,
        'user_id' => $user->id,
        'provider_key' => 'simulated',
        'model' => 'simulated-image-v1',
        'billing_route' => 'managed',
        'prompt' => 'Stuck job test',
        'size' => '1024x1024',
        'status' => AiImageJob::RUNNING,
        'reserved_credits' => 40,
        'idempotency_key' => 'stuck-img-1',
        'started_at' => now()->subMinutes(20),
    ]);
    $ledger->reserve($ws, 40, "reserve:img:{$job->id}");

    $this->artisan('ai:recover-stuck')->assertExitCode(0);

    expect($job->refresh()->status)->toBe(AiImageJob::FAILED)
        ->and($ledger->balance($ws))->toBe($startBalance);
});

it('parses OpenAI image responses via contract test', function (): void {
    $img = imagecreatetruecolor(16, 16);
    ob_start();
    imagepng($img);
    $png = (string) ob_get_clean();
    unset($img);

    Http::fake([
        'https://api.openai.com/v1/images/generations' => Http::response([
            'data' => [['b64_json' => base64_encode($png)]],
        ], 200),
    ]);

    $provider = new OpenAiImageProvider;
    $res = $provider->generate(new ImageRequest('gpt-image-1', 'Minimalist logo', '1024x1024'), 'sk-test-key');
    expect($res->bytes)->toBe($png)->and($res->model)->toBe('gpt-image-1');
});
