<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Brands\Domain\Brand;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\WhatsApp\Domain\WaAccount;
use App\Modules\WhatsApp\Domain\WaFlow;
use App\Modules\WhatsApp\Domain\WaFlowVersion;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaTemplate;
use App\Modules\WhatsApp\Domain\WaTemplateVersion;
use App\Modules\WhatsApp\Providers\ProviderFailure;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Connecting numbers, and managing templates and flows. */
final class WhatsAppAdmin
{
    public function __construct(
        private readonly Providers $providers,
        private readonly SecretVault $vault,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Meta: a WhatsApp Business Account id, phone number id and a system-user access token, checked
     * against the Graph API before saving. Simulated: a stand-in number for local use.
     *
     * @param  array{provider: string, name: string, waba_id?: string|null, phone_number_id?: string|null, access_token?: string|null, brand_id?: string|null}  $data
     */
    public function connect(WorkspaceContext $ctx, array $data): WaNumber
    {
        $simulated = $data['provider'] === 'simulated';
        if ($simulated && config('whatsapp.provider') !== 'simulated') {
            throw new ApiException('whatsapp.simulated_off', 'The simulated provider is turned off on this server.', 422);
        }
        $wabaId = $simulated ? 'sim_waba_'.Str::lower(Str::random(10)) : trim((string) ($data['waba_id'] ?? ''));
        $phoneId = $simulated ? 'sim_pn_'.Str::lower(Str::random(10)) : trim((string) ($data['phone_number_id'] ?? ''));
        $token = (string) ($data['access_token'] ?? '');
        if (! $simulated && ($wabaId === '' || $phoneId === '' || $token === '')) {
            throw new ApiException('validation_failed', 'Enter the account id, phone number id and access token.', 422, ['fields' => array_filter([
                'waba_id' => $wabaId === '' ? ['Required.'] : null, 'phone_number_id' => $phoneId === '' ? ['Required.'] : null, 'access_token' => $token === '' ? ['Required.'] : null,
            ])]);
        }
        if (WaNumber::query()->where('phone_number_id', $phoneId)->exists()) {
            throw new ApiException('whatsapp.number_taken', 'This number is already connected to a workspace.', 409);
        }
        $brandId = $this->brand($ctx, $data['brand_id'] ?? null);
        $account = WaAccount::query()->firstOrNew(['provider' => $data['provider'], 'waba_id' => $wabaId]);
        if ($account->exists && $account->workspace_id !== $ctx->workspace->id) {
            throw new ApiException('whatsapp.number_taken', 'This WhatsApp account is connected to another workspace.', 409);
        }
        $account->forceFill([
            'workspace_id' => $ctx->workspace->id, 'name' => $data['name'], 'status' => 'connected', 'connected_by' => $ctx->user->id, 'last_error' => null,
            'encrypted_token' => $token !== '' ? $this->vault->encrypt($token) : $account->encrypted_token, 'token_key_version' => $token !== '' ? $this->vault->keyVersion() : $account->token_key_version,
        ]);
        try {
            $details = $this->providers->for($data['provider'])->describeNumber($account, $phoneId, $token);
        } catch (ProviderFailure $e) {
            throw new ApiException('whatsapp.connect_failed', $e->getMessage(), 422);
        }

        return DB::transaction(function () use ($ctx, $account, $phoneId, $details, $brandId): WaNumber {
            $account->save();
            $number = WaNumber::query()->create([
                'workspace_id' => $ctx->workspace->id, 'account_id' => $account->id, 'brand_id' => $brandId, 'phone_number_id' => $phoneId,
                'display_number' => $details['display_number'], 'verified_name' => $details['verified_name'], 'quality_rating' => $details['quality_rating'],
                'messaging_tier' => $details['messaging_tier'],
            ]);
            $this->audit->record('whatsapp.number_connected', $ctx->workspace, $number, ['provider' => $account->provider, 'number' => $number->display_number], $ctx->user);

            return $number;
        });
    }

    public function disconnect(WorkspaceContext $ctx, WaNumber $number): void
    {
        $number->forceFill(['status' => 'disconnected'])->save();
        $this->audit->record('whatsapp.number_disconnected', $ctx->workspace, $number, ['number' => $number->display_number], $ctx->user);
    }

    // --- Templates ---

    /** @param array{account_id?: string, name?: string, language?: string, category?: string, body?: string, example?: list<string>} $data */
    public function saveTemplate(WorkspaceContext $ctx, ?WaTemplate $template, array $data): WaTemplate
    {
        $template ??= new WaTemplate(['workspace_id' => $ctx->workspace->id, 'created_by' => $ctx->user->id, 'example' => []]);
        if ($template->exists && in_array($template->status, ['pending'], true)) {
            throw new ApiException('whatsapp.template_in_review', 'This template is being reviewed. Wait for the result before changing it.', 409);
        }
        if (isset($data['account_id']) && ! $template->exists) {
            $template->account_id = WaAccount::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['account_id'])->value('id')
                ?? throw new ApiException('validation_failed', 'Choose a connected account.', 422, ['fields' => ['account_id' => ['Choose a connected account.']]]);
        }
        $template->fill(array_intersect_key($data, array_flip(['name', 'language', 'category', 'body', 'example'])));
        $errors = [];
        if (preg_match('/^[a-z0-9_]{1,100}$/', (string) $template->name) !== 1) {
            $errors['name'][] = 'Use lowercase letters, numbers and underscores.';
        }
        if (! array_key_exists((string) $template->category, (array) config('whatsapp.categories'))) {
            $errors['category'][] = 'Choose marketing, utility or authentication.';
        }
        preg_match_all('/\{\{(\d+)\}\}/', (string) $template->body, $m);
        $vars = array_map('intval', $m[1]);
        $count = $vars === [] ? 0 : max($vars);
        $unique = array_values(array_unique($vars));
        sort($unique);
        if ($vars !== [] && $unique !== range(1, $count)) {
            $errors['body'][] = 'Number the variables {{1}}, {{2}}… without gaps.';
        }
        if (count(array_filter($template->example, fn (string $e): bool => trim($e) !== '')) < $count) {
            $errors['example'][] = "Give an example value for each of the {$count} variables.";
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The template has problems to fix.', 422, ['fields' => $errors]);
        }
        $changed = $template->exists && $template->isDirty(['body', 'category', 'language']);
        $template->variable_count = $count;
        if ($changed) {
            // Editing an approved template makes a new version that has to be reviewed again.
            $template->version++;
            $template->status = 'draft';
            $template->rejection_reason = null;
        }
        $new = ! $template->exists;
        $template->save();
        WaTemplateVersion::query()->updateOrCreate(['template_id' => $template->id, 'version' => $template->version], [
            'category' => $template->category, 'body' => $template->body, 'status' => $template->status, 'created_by' => $ctx->user->id, 'created_at' => now(),
        ]);
        $this->audit->record($new ? 'whatsapp.template_created' : 'whatsapp.template_updated', $ctx->workspace, $template, ['version' => $template->version], $ctx->user);

        return $template;
    }

    public function submitTemplate(WorkspaceContext $ctx, WaTemplate $template): WaTemplate
    {
        if (! in_array($template->status, ['draft', 'rejected'], true)) {
            throw new ApiException('whatsapp.template_not_draft', 'Only drafts and rejected templates can be submitted.', 409);
        }
        $template->forceFill(['status' => 'pending', 'submitted_at' => now(), 'rejection_reason' => null])->save();
        WaTemplateVersion::query()->where('template_id', $template->id)->where('version', $template->version)->update(['status' => 'pending']);
        $this->audit->record('whatsapp.template_submitted', $ctx->workspace, $template, ['version' => $template->version], $ctx->user);
        try {
            $result = $this->providers->for($template->account->provider)->submitTemplate($template);
        } catch (ProviderFailure $e) {
            $template->forceFill(['status' => 'draft'])->save();
            throw new ApiException('whatsapp.submit_failed', $e->getMessage(), 422);
        }
        $template->refresh();
        if ($template->provider_template_id === null) {
            $template->forceFill(['provider_template_id' => $result['id']])->save();
        }

        return $template;
    }

    // --- Flows ---

    /** @param array{phone_number_id?: string, name?: string, keywords?: list<string>, steps?: list<array<string, mixed>>} $data */
    public function saveFlow(WorkspaceContext $ctx, ?WaFlow $flow, array $data): WaFlow
    {
        $flow ??= new WaFlow(['workspace_id' => $ctx->workspace->id, 'created_by' => $ctx->user->id, 'keywords' => [], 'steps' => []]);
        if (isset($data['phone_number_id'])) {
            $flow->phone_number_id = WaNumber::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['phone_number_id'])->value('id')
                ?? throw new ApiException('validation_failed', 'Choose a connected number.', 422, ['fields' => ['phone_number_id' => ['Choose a connected number.']]]);
        }
        if (isset($data['name'])) {
            $flow->name = $data['name'];
        }
        if (isset($data['keywords'])) {
            $flow->keywords = array_values(array_filter(array_map(fn ($k) => mb_strtolower(trim((string) $k)), $data['keywords'])));
        }
        if (isset($data['steps'])) {
            $steps = [];
            foreach ($data['steps'] as $i => $s) {
                $type = (string) ($s['type'] ?? '');
                $text = trim((string) ($s['text'] ?? ''));
                if (! in_array($type, ['message', 'question', 'handoff'], true) || ($type !== 'handoff' && $text === '')) {
                    throw new ApiException('validation_failed', 'Each step needs a type and, except hand-offs, a message.', 422, ['fields' => ["steps.{$i}" => ['Add the message for this step.']]]);
                }
                $steps[] = ['type' => $type, 'text' => $text, 'field' => $type === 'question' ? (Str::snake(trim((string) ($s['field'] ?? ''))) ?: "answer_{$i}") : null];
            }
            $flow->steps = $steps;
        }
        if ($flow->keywords === [] || $flow->steps === []) {
            throw new ApiException('validation_failed', 'A flow needs at least one keyword and one step.', 422, ['fields' => array_filter(['keywords' => $flow->keywords === [] ? ['Add a keyword.'] : null, 'steps' => $flow->steps === [] ? ['Add a step.'] : null])]);
        }
        $changed = $flow->exists && $flow->isDirty(['keywords', 'steps']);
        if ($changed) {
            $flow->version++;
            $flow->status = $flow->status === 'active' ? 'paused' : $flow->status; // re-activate to use the new version
        }
        $new = ! $flow->exists;
        $flow->save();
        WaFlowVersion::query()->updateOrCreate(['flow_id' => $flow->id, 'version' => $flow->version], ['keywords' => $flow->keywords, 'steps' => $flow->steps, 'created_at' => now()]);
        $this->audit->record($new ? 'whatsapp.flow_created' : 'whatsapp.flow_updated', $ctx->workspace, $flow, ['version' => $flow->version], $ctx->user);

        return $flow;
    }

    public function setFlowStatus(WorkspaceContext $ctx, WaFlow $flow, string $status): WaFlow
    {
        $flow->forceFill(['status' => $status])->save();
        $this->audit->record('whatsapp.flow_'.$status, $ctx->workspace, $flow, ['version' => $flow->version], $ctx->user);

        return $flow;
    }

    private function brand(WorkspaceContext $ctx, ?string $brandId): ?string
    {
        if ($brandId === null) {
            return null;
        }

        return Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($brandId)->value('id')
            ?? throw new ApiException('validation_failed', 'Choose a brand from this workspace.', 422, ['fields' => ['brand_id' => ['Choose a brand.']]]);
    }
}
