<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Providers;

use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\WhatsApp\Domain\WaAccount;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaTemplate;
use Illuminate\Support\Facades\Http;

/**
 * Meta WhatsApp Cloud API over the Graph API. Webhooks carry X-Hub-Signature-256: an HMAC-SHA256
 * of the raw body with the app secret. Endpoint shapes follow Meta's Cloud API and Business
 * Management API documentation; revalidate the Graph version before launch.
 */
final class MetaCloudProvider implements WhatsAppProvider
{
    public function __construct(private readonly SecretVault $vault) {}

    public function key(): string
    {
        return 'meta';
    }

    public function describeNumber(WaAccount $account, string $phoneNumberId, string $token): array
    {
        $data = $this->call('get', $phoneNumberId, ['fields' => 'display_phone_number,verified_name,quality_rating,messaging_limit_tier'], $token);

        return [
            'display_number' => (string) ($data['display_phone_number'] ?? $phoneNumberId),
            'verified_name' => is_string($data['verified_name'] ?? null) ? $data['verified_name'] : null,
            'quality_rating' => strtoupper((string) ($data['quality_rating'] ?? 'UNKNOWN')),
            'messaging_tier' => (string) ($data['messaging_limit_tier'] ?? 'TIER_250'),
        ];
    }

    public function sendText(WaNumber $number, string $to, string $body): string
    {
        return $this->send($number, ['to' => $to, 'type' => 'text', 'text' => ['body' => $body, 'preview_url' => false]]);
    }

    public function sendTemplate(WaNumber $number, string $to, WaTemplate $template, array $variables): string
    {
        $components = $variables === [] ? [] : [[
            'type' => 'body',
            'parameters' => array_map(fn (string $v): array => ['type' => 'text', 'text' => $v], $variables),
        ]];

        return $this->send($number, ['to' => $to, 'type' => 'template', 'template' => [
            'name' => $template->name, 'language' => ['code' => $template->language], 'components' => $components,
        ]]);
    }

    public function afterAccepted(WaNumber $number, string $to, string $messageId): void
    {
        // Meta reports sent, delivered and read itself, by webhook.
    }

    public function submitTemplate(WaTemplate $template): array
    {
        $account = $template->account;
        $body = ['type' => 'BODY', 'text' => $template->body];
        if ($template->example !== []) {
            $body['example'] = ['body_text' => [$template->example]];
        }
        $data = $this->call('post', "{$account->waba_id}/message_templates", [
            'name' => $template->name, 'language' => $template->language, 'category' => strtoupper($template->category), 'components' => [$body],
        ], $this->token($account));

        return ['id' => (string) ($data['id'] ?? ''), 'status' => strtolower((string) ($data['status'] ?? 'PENDING'))];
    }

    public function verifyWebhook(string $payload, array $headers): array
    {
        $secret = (string) config('whatsapp.meta.app_secret');
        $given = $headers['x-hub-signature-256'] ?? '';
        if ($secret === '' || ! str_starts_with($given, 'sha256=') || ! hash_equals(hash_hmac('sha256', $payload, $secret), substr($given, 7))) {
            throw new WebhookRejected('Signature does not match.');
        }
        $data = json_decode($payload, true);
        if (! is_array($data) || ($data['object'] ?? null) !== 'whatsapp_business_account') {
            throw new WebhookRejected('Not a WhatsApp Business Account event.');
        }

        return $data;
    }

    /** @param array<string, mixed> $message */
    private function send(WaNumber $number, array $message): string
    {
        $data = $this->call('post', "{$number->phone_number_id}/messages", ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual'] + $message, $this->token($number->account));
        $id = $data['messages'][0]['id'] ?? null;
        if (! is_string($id)) {
            throw new ProviderFailure('The provider did not return a message id.', 'no_message_id', true);
        }

        return $id;
    }

    private function token(WaAccount $account): string
    {
        if ($account->encrypted_token === null) {
            throw new ProviderFailure('This WhatsApp account has no access token. Reconnect it.', 'no_token');
        }

        return $this->vault->decrypt($account->encrypted_token);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $params, string $token): array
    {
        $url = rtrim((string) config('whatsapp.meta.graph_base'), '/').'/'.config('whatsapp.meta.graph_version').'/'.$path;
        $request = Http::withToken($token)->acceptJson()->timeout(20);
        $response = $method === 'get' ? $request->get($url, $params) : $request->asJson()->post($url, $params);
        $json = $response->json();
        if ($response->failed() || ! is_array($json)) {
            $error = is_array($json) && is_array($json['error'] ?? null) ? $json['error'] : [];
            throw new ProviderFailure(
                'WhatsApp returned an error: '.(is_string($error['message'] ?? null) ? $error['message'] : 'request failed'),
                (string) ($error['code'] ?? $response->status()),
                $response->status() >= 500 || $response->status() === 429,
            );
        }

        return $json;
    }
}
