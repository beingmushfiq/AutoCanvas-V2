<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Website\Domain\WebsiteForm;
use App\Modules\Website\Domain\WebsiteFormSubmission;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Notifications\WebsiteNotification;

/**
 * Public form submissions (WEBSITE_STUDIO.md §3, §7): validated against the form's own fields,
 * with a hidden honeypot, link-heavy spam detection, per-IP and per-form limits, consent captured
 * with the exact wording shown, and the data encrypted at rest.
 */
final class Submissions
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, errors: list<string>}
     */
    public function receive(WebsiteForm $form, array $input, ?string $ip): array
    {
        // Bots that fill the hidden field get the normal thank-you page and nothing is stored.
        if (trim((string) (is_scalar($input['website'] ?? null) ? $input['website'] : '')) !== '') {
            return ['ok' => true, 'errors' => []];
        }
        $errors = [];
        $data = [];
        foreach ($form->fields as $f) {
            $raw = $input[$f['key']] ?? null;
            $value = $f['type'] === 'checkbox' ? (in_array($raw, ['yes', 'on', '1', 1, true], true) ? 'yes' : '') : Sections::text($raw, $f['type'] === 'textarea' ? 5000 : 500);
            if ($f['required'] && $value === '') {
                $errors[] = "\"{$f['label']}\" is required.";
            } elseif ($value !== '' && $f['type'] === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = "\"{$f['label']}\" needs a valid email address.";
            } elseif ($value !== '' && $f['type'] === 'tel' && preg_match('/^\+?[0-9\s\-().]{5,30}$/', $value) !== 1) {
                $errors[] = "\"{$f['label']}\" needs a valid phone number.";
            } elseif ($value !== '' && $f['type'] === 'select' && ! in_array($value, $f['options'] ?? [], true)) {
                $errors[] = "Choose one of the options for \"{$f['label']}\".";
            }
            $data[$f['key']] = $value;
        }
        $consent = in_array($input['consent'] ?? null, ['yes', 'on', '1'], true);
        if ($form->consent_text !== null && ! $consent) {
            $errors[] = 'Please agree to the consent statement.';
        }
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }
        $links = preg_match_all('#https?://#i', implode(' ', $data));
        $spam = $links > 3;
        $ipHash = $ip !== null ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
        $today = WebsiteFormSubmission::query()->where('form_id', $form->id)->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= (int) config('website.limits.submissions_per_form_per_day')) {
            return ['ok' => false, 'errors' => ['This form is receiving too many messages right now. Please try again tomorrow.']];
        }
        WebsiteFormSubmission::query()->create([
            'workspace_id' => $form->workspace_id, 'project_id' => $form->project_id, 'form_id' => $form->id, 'data' => $data,
            'consent_given' => $consent, 'consent_text' => $consent ? $form->consent_text : null, 'status' => $spam ? 'spam' : 'new', 'ip_hash' => $ipHash,
        ]);
        if (! $spam) {
            $project = WebsiteProject::query()->find($form->project_id);
            WebsiteNotification::members($form->workspace_id, 'website.publish', $form->project_id, "New submission on {$form->name} ({$project?->name}).", 'forms');
            app(AutomationEvents::class)->emit('website.form_submitted', $form->workspace_id, 'website.form:'.hash('sha256', $form->id.':'.microtime(true).':'.json_encode($data)), [
                'project_id' => $form->project_id,
                'form_id' => $form->id,
                'brand_id' => $project?->brand_id,
                'title' => "Form submission on {$form->name}",
                'text' => mb_substr(implode(' ', $data), 0, 500),
                'service' => 'website',
            ]);
        }

        return ['ok' => true, 'errors' => []];
    }

    /** A minimal, script-free page shown after a visitor submits a form. */
    public static function page(string $title, string $body, ?string $back, int $status): string
    {
        $e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>'.$e($title).'</title>'
            .'<style>body{font-family:system-ui,sans-serif;max-width:36rem;margin:4rem auto;padding:0 1.25rem;line-height:1.6;color:#1f2933}a{color:#0f6e5c}</style></head>'
            .'<body><main><h1>'.$e($title).'</h1>'.$body.($back !== null ? '<p><a href="'.$e($back).'">Back to the site</a></p>' : '').'</main></body></html>';
    }
}
