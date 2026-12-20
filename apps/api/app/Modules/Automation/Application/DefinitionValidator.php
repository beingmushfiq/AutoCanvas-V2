<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

use App\Modules\Brands\Domain\Brand;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;

/**
 * Validates a workflow definition and returns its normalized form (E11-01). Unknown types, wrong
 * order, impossible combinations, foreign ids and out-of-range limits are rejected. Steps are a
 * list, so there are no cycles; nothing user-supplied is ever executed as code.
 */
final class DefinitionValidator
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function validate(Workspace $ws, array $input): array
    {
        $errors = [];
        $trigger = is_array($input['trigger'] ?? null) ? $input['trigger'] : [];
        $type = (string) ($trigger['type'] ?? '');
        if (! isset(Catalog::TRIGGERS[$type])) {
            $errors['trigger.type'][] = 'Choose a trigger.';
        }
        $triggerConfig = $this->triggerConfig($type, is_array($trigger['config'] ?? null) ? $trigger['config'] : [], $errors);

        $conditions = [];
        foreach (array_values(is_array($input['conditions'] ?? null) ? $input['conditions'] : []) as $i => $c) {
            $ctype = (string) ($c['type'] ?? '');
            if (! isset(Catalog::CONDITIONS[$ctype])) {
                $errors["conditions.{$i}.type"][] = 'Unknown condition.';

                continue;
            }
            $config = is_array($c['config'] ?? null) ? $c['config'] : [];
            if ($ctype === 'account_in') {
                $ids = $this->accountIds($ws, $config['account_ids'] ?? [], "conditions.{$i}.account_ids", $errors);
                $conditions[] = ['type' => $ctype, 'config' => ['account_ids' => $ids]];
            } else {
                $values = $this->words($config['values'] ?? [], "conditions.{$i}.values", $errors);
                $conditions[] = ['type' => $ctype, 'config' => ['values' => $values]];
            }
        }

        $actions = [];
        $raw = array_values(is_array($input['actions'] ?? null) ? $input['actions'] : []);
        if ($raw === [] || count($raw) > Catalog::MAX_ACTIONS) {
            $errors['actions'][] = 'Add between 1 and '.Catalog::MAX_ACTIONS.' actions.';
        }
        $hasDraftReply = false;
        foreach ($raw as $i => $a) {
            $atype = (string) ($a['type'] ?? '');
            $def = Catalog::ACTIONS[$atype] ?? null;
            if ($def === null) {
                $errors["actions.{$i}.type"][] = 'Unknown action.';

                continue;
            }
            if ($def['conversation'] && ! (Catalog::TRIGGERS[$type]['conversation'] ?? false)) {
                $errors["actions.{$i}.type"][] = 'This action needs a comment to work on; use the "New comment" trigger.';
            }
            if ($atype === 'send_reply' && ! $hasDraftReply) {
                $errors["actions.{$i}.type"][] = 'Add "Draft a reply with AI" before sending a reply.';
            }
            $hasDraftReply = $hasDraftReply || $atype === 'draft_reply';
            $actions[] = ['type' => $atype, 'config' => $this->actionConfig($ws, $atype, is_array($a['config'] ?? null) ? $a['config'] : [], "actions.{$i}", $errors)];
        }

        $g = is_array($input['guardrails'] ?? null) ? $input['guardrails'] : [];
        $guardrails = [
            'daily_cap' => $this->int($g['daily_cap'] ?? 20, 1, 500, 'guardrails.daily_cap', $errors),
            'weekly_cap' => $this->int($g['weekly_cap'] ?? 100, 1, 2000, 'guardrails.weekly_cap', $errors),
            'cooldown_minutes' => $this->int($g['cooldown_minutes'] ?? 60, 0, 10080, 'guardrails.cooldown_minutes', $errors),
            'max_credits_per_day' => $this->int($g['max_credits_per_day'] ?? 200, 0, 100000, 'guardrails.max_credits_per_day', $errors),
            'quiet_hours' => $this->quietHours($g['quiet_hours'] ?? null, $errors),
        ];

        $scope = ['account_ids' => $this->accountIds($ws, $input['scope']['account_ids'] ?? [], 'scope.account_ids', $errors)];
        $allow = array_values(array_unique(array_filter(is_array($input['autopilot_allowlist'] ?? null) ? $input['autopilot_allowlist'] : [], 'is_string')));
        foreach ($allow as $key) {
            if (! (Catalog::ACTIONS[$key]['external'] ?? false)) {
                $errors['autopilot_allowlist'][] = "Only actions that reach outside AutoCanvas can be allowlisted ({$key} isn't one).";
            }
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The workflow has problems to fix.', 422, ['fields' => $errors]);
        }

        return ['trigger' => ['type' => $type, 'config' => $triggerConfig], 'conditions' => $conditions, 'actions' => $actions, 'guardrails' => $guardrails, 'scope' => $scope, 'autopilot_allowlist' => $allow];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>
     */
    private function triggerConfig(string $type, array $config, array &$errors): array
    {
        if ($type === 'schedule') {
            $time = (string) ($config['time'] ?? '');
            $tz = (string) ($config['timezone'] ?? 'UTC');
            $days = array_values(array_unique(array_map('intval', is_array($config['weekdays'] ?? null) ? $config['weekdays'] : [])));
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                $errors['trigger.config.time'][] = 'Use a time like 09:00.';
            }
            if (! in_array($tz, timezone_identifiers_list(), true)) {
                $errors['trigger.config.timezone'][] = 'Choose a valid time zone.';
            }
            if (array_diff($days, [1, 2, 3, 4, 5, 6, 7]) !== []) {
                $errors['trigger.config.weekdays'][] = 'Weekdays are 1 (Monday) to 7 (Sunday).';
            }
            sort($days);

            return ['time' => $time, 'timezone' => $tz, 'weekdays' => $days];
        }
        if ($type === 'keyword.detected') {
            $words = $this->words($config['keywords'] ?? [], 'trigger.config.keywords', $errors);
            if ($words === []) {
                $errors['trigger.config.keywords'][] = 'Add at least one keyword.';
            }

            return ['keywords' => $words];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>
     */
    private function actionConfig(Workspace $ws, string $type, array $config, string $path, array &$errors): array
    {
        return match ($type) {
            'notify' => ['user_ids' => $this->userIds($ws, $config['user_ids'] ?? [], "{$path}.config.user_ids", $errors), 'message' => mb_substr(trim((string) ($config['message'] ?? 'Automation update.')), 0, 300)],
            'create_report' => ['user_ids' => $this->userIds($ws, $config['user_ids'] ?? [], "{$path}.config.user_ids", $errors)],
            'assign_inbox' => ['user_id' => $this->optionalUser($ws, $config['user_id'] ?? null, "{$path}.config.user_id", $errors)],
            'draft_reply' => ['provider' => $this->provider($config['provider'] ?? 'simulated', "{$path}.config.provider", $errors)],
            'draft_post' => [
                'brand_id' => $this->brand($ws, $config['brand_id'] ?? null, "{$path}.config.brand_id", $errors),
                'provider' => $this->provider($config['provider'] ?? 'simulated', "{$path}.config.provider", $errors),
                'instructions' => mb_substr(trim((string) ($config['instructions'] ?? '')), 0, 1000) ?: 'Write a post inspired by this.',
            ],
            'wait' => ['minutes' => $this->int($config['minutes'] ?? 60, 1, 10080, "{$path}.config.minutes", $errors)],
            'branch' => ['values' => $this->words($config['values'] ?? [], "{$path}.config.values", $errors)],
            default => [],
        };
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private function words(mixed $values, string $path, array &$errors): array
    {
        $out = [];
        foreach (is_array($values) ? $values : [] as $v) {
            $v = mb_strtolower(trim((string) $v));
            if ($v !== '' && mb_strlen($v) <= 60 && ! in_array($v, $out, true)) {
                $out[] = $v;
            }
        }
        if (count($out) > 20) {
            $errors[$path][] = 'Use up to 20 words or phrases.';
        }

        return array_slice($out, 0, 20);
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private function accountIds(Workspace $ws, mixed $ids, string $path, array &$errors): array
    {
        $ids = array_values(array_unique(array_filter(is_array($ids) ? $ids : [], 'is_string')));
        if ($ids !== [] && SocialAccount::query()->where('workspace_id', $ws->id)->whereIn('id', $ids)->count() !== count($ids)) {
            $errors[$path][] = 'Choose accounts connected to this workspace.';
        }

        return $ids;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private function userIds(Workspace $ws, mixed $ids, string $path, array &$errors): array
    {
        $ids = array_values(array_unique(array_filter(is_array($ids) ? $ids : [], 'is_string')));
        if ($ids !== [] && WorkspaceMembership::query()->where('workspace_id', $ws->id)->where('status', 'active')->whereIn('user_id', $ids)->count() !== count($ids)) {
            $errors[$path][] = 'Choose members of this workspace.';
        }

        return $ids;
    }

    /** @param array<string, list<string>> $errors */
    private function optionalUser(Workspace $ws, mixed $id, string $path, array &$errors): ?string
    {
        return is_string($id) && $id !== '' ? ($this->userIds($ws, [$id], $path, $errors)[0] ?? null) : null;
    }

    /** @param array<string, list<string>> $errors */
    private function brand(Workspace $ws, mixed $id, string $path, array &$errors): ?string
    {
        if (! is_string($id) || ! Brand::query()->where('workspace_id', $ws->id)->whereKey($id)->exists()) {
            $errors[$path][] = 'Choose a brand for the drafts.';

            return null;
        }

        return $id;
    }

    /** @param array<string, list<string>> $errors */
    private function provider(mixed $key, string $path, array &$errors): string
    {
        $key = (string) $key;
        if (! array_key_exists($key, (array) config('ai.providers')) || ! config("ai.providers.{$key}.enabled")) {
            $errors[$path][] = 'Choose an available AI provider.';
        }

        return $key;
    }

    /** @param array<string, list<string>> $errors */
    private function int(mixed $v, int $min, int $max, string $path, array &$errors): int
    {
        if (! is_numeric($v) || (int) $v < $min || (int) $v > $max) {
            $errors[$path][] = "Use a number from {$min} to {$max}.";

            return $min;
        }

        return (int) $v;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return array{start: string, end: string, timezone: string}|null
     */
    private function quietHours(mixed $q, array &$errors): ?array
    {
        if (! is_array($q)) {
            return null;
        }
        $start = (string) ($q['start'] ?? '');
        $end = (string) ($q['end'] ?? '');
        $tz = (string) ($q['timezone'] ?? 'UTC');
        foreach (['start' => $start, 'end' => $end] as $k => $v) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) !== 1) {
                $errors["guardrails.quiet_hours.{$k}"][] = 'Use a time like 22:00.';
            }
        }
        if (! in_array($tz, timezone_identifiers_list(), true)) {
            $errors['guardrails.quiet_hours.timezone'][] = 'Choose a valid time zone.';
        }

        return ['start' => $start, 'end' => $end, 'timezone' => $tz];
    }
}
