<?php

declare(strict_types=1);

use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\WhatsApp\Application\Providers;
use App\Modules\WhatsApp\Application\Sender;
use App\Modules\WhatsApp\Application\WhatsAppWebhooks;
use App\Modules\WhatsApp\Domain\WaAccount;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Notifications\WhatsAppNotification;
use App\Modules\WhatsApp\Providers\SimulatedWhatsAppProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->s = waSetup($this);
});

function conversationOf(array $s): array
{
    return test()->getJson("{$s['base']}/conversations/".WaConversation::query()->where('workspace_id', $s['ws']->id)->latest()->value('id'))->assertOk()->json('data');
}

it('is hidden while its feature flag is off, webhooks included', function (): void {
    config(['features.whatsapp' => false]);
    $this->getJson($this->s['base'])->assertNotFound();
    $this->postJson('/api/v1/whatsapp/webhooks/simulated', [])->assertNotFound();
});

it('connects a Meta number only after the Graph API confirms it, keeping the token encrypted', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['display_phone_number' => '+44 7700 900000', 'verified_name' => 'Northwind', 'quality_rating' => 'GREEN', 'messaging_limit_tier' => 'TIER_1K'])]);
    $number = $this->postJson("{$this->s['base']}/numbers", ['provider' => 'meta', 'name' => 'Northwind UK', 'waba_id' => '1029384756', 'phone_number_id' => '5566778899', 'access_token' => 'EAAG-test-token'])
        ->assertCreated()->json('data');

    expect($number)->toMatchArray(['display_number' => '+44 7700 900000', 'messaging_tier' => 'TIER_1K', 'daily_limit' => 1000]);
    $account = WaAccount::query()->where('waba_id', '1029384756')->sole();
    expect($account->encrypted_token)->not->toContain('EAAG')->and(app(SecretVault::class)->decrypt((string) $account->encrypted_token))->toBe('EAAG-test-token');
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), '/v21.0/5566778899') && $r->hasHeader('Authorization', 'Bearer EAAG-test-token'));

    $this->postJson("{$this->s['base']}/numbers", ['provider' => 'meta', 'name' => 'Again', 'waba_id' => '1029384756', 'phone_number_id' => '5566778899', 'access_token' => 'x'])->assertStatus(409);
    $this->postJson("{$this->s['base']}/numbers", ['provider' => 'meta', 'name' => 'Missing'])->assertStatus(422);
});

it('records consent as evidence and never infers it', function (): void {
    $id = $this->postJson("{$this->s['base']}/contacts", ['wa_id' => '+44 7700 900123', 'name' => 'Priya'])->assertCreated()->json('data');
    expect($id['wa_id'])->toBe('447700900123')->and((array) $id['consent'])->toBe([]);
    $this->postJson("{$this->s['base']}/contacts", ['wa_id' => '12'])->assertStatus(422);

    $this->postJson("{$this->s['base']}/contacts/{$id['id']}/consent", ['purpose' => 'marketing', 'status' => 'granted', 'method' => 'web_form'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['evidence']]]]);
    $contact = $this->postJson("{$this->s['base']}/contacts/{$id['id']}/consent", ['purpose' => 'marketing', 'status' => 'granted', 'method' => 'web_form', 'notice_version' => 'v3', 'evidence' => 'form-881'])->assertCreated()->json('data');

    expect($contact['consent'])->toBe(['marketing' => 'granted'])
        ->and($contact['consent_history'][0])->toMatchArray(['purpose' => 'marketing', 'status' => 'granted', 'method' => 'web_form', 'notice_version' => 'v3', 'evidence' => 'form-881']);
});

it('receives messages once, however often the webhook is delivered', function (): void {
    $number = WaNumber::query()->with('account')->findOrFail($this->s['number']);
    $payload = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => $number->account->waba_id, 'changes' => [['field' => 'messages', 'value' => [
        'metadata' => ['phone_number_id' => $number->phone_number_id],
        'contacts' => [['profile' => ['name' => 'Priya'], 'wa_id' => '447700900123']],
        'messages' => [['from' => '447700900123', 'id' => 'wamid.ONE', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Hello, are you open today?']]],
    ]]]]]]);
    $headers = ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.SimulatedWhatsAppProvider::sign($payload), 'CONTENT_TYPE' => 'application/json'];

    $this->call('POST', '/api/v1/whatsapp/webhooks/simulated', [], [], [], $headers, $payload)->assertOk()->assertJsonPath('applied', 1);
    $this->call('POST', '/api/v1/whatsapp/webhooks/simulated', [], [], [], $headers, $payload)->assertOk()->assertJsonPath('duplicate', 1);
    $this->call('POST', '/api/v1/whatsapp/webhooks/simulated', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=forged'] + $headers, $payload)->assertStatus(400);

    $conversation = conversationOf($this->s);
    expect($conversation['messages'])->toHaveCount(1)
        ->and($conversation['messages'][0])->toMatchArray(['direction' => 'in', 'body' => 'Hello, are you open today?'])
        ->and($conversation['window_open_until'])->not->toBeNull()
        ->and($conversation['contact']['name'])->toBe('Priya');
});

it('verifies Meta webhooks with the app secret and answers the subscription check', function (): void {
    config(['whatsapp.meta.app_secret' => 'app-secret', 'whatsapp.meta.verify_token' => 'verify-me']);
    $this->get('/api/v1/whatsapp/webhooks/meta?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=12345')->assertOk()->assertSee('12345');
    $this->get('/api/v1/whatsapp/webhooks/meta?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=1')->assertForbidden();

    $payload = '{"object":"whatsapp_business_account","entry":[]}';
    $this->call('POST', '/api/v1/whatsapp/webhooks/meta', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'app-secret'), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
    $this->call('POST', '/api/v1/whatsapp/webhooks/meta', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'other'), 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
});

it('replies freely only inside the customer-service window, and reconciles delivery', function (): void {
    waInbound($this->s, 'Do you deliver?');
    $id = conversationOf($this->s)['id'];
    $this->postJson("{$this->s['base']}/conversations/{$id}/messages", ['kind' => 'text', 'body' => 'Yes, every weekday.'])->assertCreated();

    $message = WaMessage::query()->where('direction', 'out')->sole();
    expect($message->status)->toBe('delivered')->and($message->provider_message_id)->toStartWith('wamid.SIM');

    // A late "sent" never moves a delivered message backwards.
    app(Sender::class)->applyStatus($message, 'sent', null, now());
    expect($message->refresh()->status)->toBe('delivered');

    $this->travel(25)->hours();
    $this->postJson("{$this->s['base']}/conversations/{$id}/messages", ['kind' => 'text', 'body' => 'Following up'])
        ->assertStatus(422)->assertJsonPath('error.code', 'whatsapp.window_closed');
});

it('sends templates only when approved and consented', function (): void {
    $contact = waContactWithConsent($this, $this->s, purpose: 'utility');
    $conversation = $this->postJson("{$this->s['base']}/conversations", ['contact_id' => $contact, 'phone_number_id' => $this->s['number']])->assertCreated()->json('data.id');
    $marketing = waApprovedTemplate($this, $this->s);
    $send = fn (string $template) => $this->postJson("{$this->s['base']}/conversations/{$conversation}/messages", ['kind' => 'template', 'template_id' => $template, 'variables' => ['Priya']]);

    $send($marketing)->assertStatus(422)->assertJsonPath('error.code', 'whatsapp.no_consent');
    $utility = waApprovedTemplate($this, $this->s, 'utility', 'order_update');
    $send($utility)->assertCreated();
    expect(WaMessage::query()->where('template_id', $utility)->sole())->toMatchArray(['status' => 'delivered', 'category' => 'utility', 'body' => 'Hi Priya, cold brew is back this week.']);

    $draft = $this->postJson("{$this->s['base']}/templates", ['account_id' => WaNumber::query()->findOrFail($this->s['number'])->account_id, 'name' => 'not_yet', 'language' => 'en', 'category' => 'utility', 'body' => 'Plain update'])->json('data.id');
    $send($draft)->assertStatus(422)->assertJsonPath('error.code', 'whatsapp.template_not_approved');

    config(['whatsapp.tier_limits.TIER_1K' => 1]);
    $send($utility)->assertStatus(422)->assertJsonPath('error.code', 'whatsapp.limit_reached');
});

it('honours STOP at once, confirms it, and needs a fresh opt-in to message again', function (): void {
    $contact = waContactWithConsent($this, $this->s);
    $template = waApprovedTemplate($this, $this->s);
    waInbound($this->s, 'STOP');

    $c = conversationOf($this->s);
    expect($c['contact']['suppressed'])->toBeTrue()
        ->and((array) $c['contact']['consent'])->toEqual(['marketing' => 'withdrawn', 'utility' => 'withdrawn', 'authentication' => 'withdrawn'])
        ->and(collect($c['messages'])->last()['body'])->toContain('Reply START to opt back in');
    $this->postJson("{$this->s['base']}/conversations/{$c['id']}/messages", ['kind' => 'template', 'template_id' => $template, 'variables' => ['Priya']])
        ->assertStatus(422)->assertJsonPath('error.code', 'whatsapp.suppressed');
    $this->postJson("{$this->s['base']}/contacts/{$contact}/suppression", ['suppressed' => false])->assertStatus(409);

    waInbound($this->s, 'START');
    $c = conversationOf($this->s);
    expect($c['contact']['suppressed'])->toBeFalse()->and($c['contact']['consent']['marketing'])->toBe('granted');
});

it('sends possible opt-outs in other words to a person instead of guessing', function (): void {
    waInbound($this->s, 'please don\'t message me again');
    $c = conversationOf($this->s);
    expect($c['review_reason'])->toContain('may be a request to stop')->and($c['control'])->toBe('human')->and($c['contact']['suppressed'])->toBeFalse();
    $this->patchJson("{$this->s['base']}/conversations/{$c['id']}", ['control' => 'automation'])->assertStatus(409);
});

it('reviews templates and versions edits to approved ones', function (): void {
    $account = WaNumber::query()->findOrFail($this->s['number'])->account_id;
    $this->postJson("{$this->s['base']}/templates", ['account_id' => $account, 'name' => 'Bad Name', 'language' => 'en', 'category' => 'marketing', 'body' => 'Hi {{1}} and {{3}}', 'example' => ['a']])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['name', 'body', 'example']]]]);

    $rejected = $this->postJson("{$this->s['base']}/templates", ['account_id' => $account, 'name' => 'please_reject', 'language' => 'en', 'category' => 'marketing', 'body' => 'Hi'])->json('data.id');
    $this->postJson("{$this->s['base']}/templates/{$rejected}/submit")->assertOk();
    $this->getJson("{$this->s['base']}/templates/{$rejected}")->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'INVALID_FORMAT');

    $id = waApprovedTemplate($this, $this->s);
    $edited = $this->patchJson("{$this->s['base']}/templates/{$id}", ['body' => 'Hi {{1}}, new beans are here.'])->assertOk()->json('data');
    expect($edited)->toMatchArray(['status' => 'draft', 'version' => 2])
        ->and(collect($edited['versions'])->pluck('status', 'version')->all())->toBe([2 => 'draft', 1 => 'approved']);
});

it('runs keyword flows while automation is in control, then hands off to a person', function (): void {
    $flow = $this->postJson("{$this->s['base']}/flows", ['phone_number_id' => $this->s['number'], 'name' => 'Orders', 'keywords' => ['order'], 'steps' => [
        ['type' => 'message', 'text' => 'Happy to help with your order.'],
        ['type' => 'question', 'text' => 'What is your order number?', 'field' => 'order number'],
        ['type' => 'handoff', 'text' => 'Thanks! A teammate will take it from here.'],
    ]])->assertCreated()->json('data.id');
    $this->postJson("{$this->s['base']}/flows/{$flow}/status", ['status' => 'active'])->assertOk();

    waInbound($this->s, 'Hi, where is my order?');
    $c = conversationOf($this->s);
    expect($c['control'])->toBe('automation')
        ->and(collect($c['messages'])->where('direction', 'out')->pluck('body')->all())->toBe(['Automated assistant: Happy to help with your order.', 'What is your order number?']);

    waInbound($this->s, 'NW-1042');
    $c = conversationOf($this->s);
    expect($c['control'])->toBe('human')->and($c['flow'])->toMatchArray(['status' => 'handed_off'])->and((array) $c['flow']['answers'])->toBe(['order_number' => 'NW-1042'])
        ->and(collect($c['messages'])->last()['body'])->toBe('Thanks! A teammate will take it from here.');
    Notification::assertSentTo($this->s['owner'], WhatsAppNotification::class);

    // While a person is in control, automation stays quiet.
    waInbound($this->s, 'another order question');
    expect(collect(conversationOf($this->s)['messages'])->where('direction', 'out'))->toHaveCount(3);
});

it('previews a campaign audience and sends only to eligible contacts, at most once a week', function (): void {
    $template = waApprovedTemplate($this, $this->s);
    waContactWithConsent($this, $this->s, '447700900001', tags: ['vip']);
    waContactWithConsent($this, $this->s, '447700900002', tags: ['vip']);
    $this->postJson("{$this->s['base']}/contacts", ['wa_id' => '+447700900003', 'tags' => ['vip']])->assertCreated();
    $suppressed = waContactWithConsent($this, $this->s, '447700900004', tags: ['vip']);
    $this->postJson("{$this->s['base']}/contacts/{$suppressed}/suppression", ['suppressed' => true, 'note' => 'Asked by phone'])->assertOk();
    waContactWithConsent($this, $this->s, '447700900005', tags: ['other']);

    $campaign = $this->postJson("{$this->s['base']}/campaigns", ['name' => 'VIP spring', 'phone_number_id' => $this->s['number'], 'template_id' => $template, 'audience_tags' => ['vip'], 'variables' => ['friend']])
        ->assertCreated()->json('data');
    expect($campaign['preview'])->toMatchArray(['eligible' => 2, 'no_consent' => 1, 'suppressed' => 1, 'recently_messaged' => 0, 'invalid' => 0]);

    $this->postJson("{$this->s['base']}/campaigns/{$campaign['id']}/launch")->assertOk()->assertJsonPath('data.status', 'sent')->assertJsonPath('data.delivery.delivered', 2);
    $this->postJson("{$this->s['base']}/campaigns/{$campaign['id']}/launch")->assertStatus(409);

    $again = $this->postJson("{$this->s['base']}/campaigns", ['name' => 'Too soon', 'phone_number_id' => $this->s['number'], 'template_id' => $template, 'audience_tags' => ['vip'], 'variables' => ['friend']])->json('data');
    expect($again['preview'])->toMatchArray(['eligible' => 0, 'recently_messaged' => 2]);
});

it('sends through the Cloud API with the documented payload', function (): void {
    config(['whatsapp.meta.app_secret' => 'app-secret']);
    Http::fake([
        'graph.facebook.com/v21.0/5566778899/messages' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.REAL1']]]),
        'graph.facebook.com/v21.0/5566778899*' => Http::response(['display_phone_number' => '+44 7700 900000', 'quality_rating' => 'GREEN', 'messaging_limit_tier' => 'TIER_1K']),
    ]);
    $number = $this->postJson("{$this->s['base']}/numbers", ['provider' => 'meta', 'name' => 'UK', 'waba_id' => '1029384756', 'phone_number_id' => '5566778899', 'access_token' => 'EAAG-token'])->json('data.id');
    $n = WaNumber::query()->with('account')->findOrFail($number);
    $payload = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1029384756', 'changes' => [['field' => 'messages', 'value' => [
        'metadata' => ['phone_number_id' => '5566778899'], 'messages' => [['from' => '447700900123', 'id' => 'wamid.IN1', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Hi']]],
    ]]]]]]);
    app(WhatsAppWebhooks::class)->handle('meta', $payload, ['x-hub-signature-256' => 'sha256='.hash_hmac('sha256', $payload, 'app-secret')]);
    $conversation = WaConversation::query()->where('phone_number_id', $n->id)->sole();

    $this->postJson("{$this->s['base']}/conversations/{$conversation->id}/messages", ['kind' => 'text', 'body' => 'Hello from the team'])->assertCreated();
    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/5566778899/messages')
        && $r['messaging_product'] === 'whatsapp' && $r['to'] === '447700900123' && $r['type'] === 'text' && $r['text']['body'] === 'Hello from the team');
    expect(WaMessage::query()->where('direction', 'out')->sole())->toMatchArray(['status' => 'accepted', 'provider_message_id' => 'wamid.REAL1']);
    expect(app(Providers::class))->toBeInstanceOf(Providers::class);
});

it('keeps WhatsApp work to people allowed to do it', function (): void {
    $viewer = addMember($this->s['ws'], ['viewer']);
    $this->actingAs($viewer)->getJson("{$this->s['base']}/conversations")->assertForbidden();
    $contributor = addMember($this->s['ws'], ['contributor']);
    $this->actingAs($contributor)->postJson("{$this->s['base']}/templates", [])->assertForbidden();
});
