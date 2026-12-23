<?php

declare(strict_types=1);

namespace App\Modules\Demo\Application;

use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The invisible check before a sandbox is made (D-235): Cloudflare Turnstile when both keys are
 * set, otherwise a stateless, signed proof-of-work the browser solves in well under a second.
 */
final class DemoChallenge
{
    public function usesTurnstile(): bool
    {
        return filled(config('demo.turnstile.site_key')) && filled(config('demo.turnstile.secret'));
    }

    /** @return array{mode: string, site_key?: string, challenge?: string, difficulty?: int, expires_at?: string} */
    public function issue(): array
    {
        if ($this->usesTurnstile()) {
            return ['mode' => 'turnstile', 'site_key' => (string) config('demo.turnstile.site_key')];
        }
        $expires = now()->addSeconds((int) config('demo.challenge_ttl_seconds'));
        $payload = Str::random(24).'.'.$expires->getTimestamp();

        return [
            'mode' => 'pow',
            'challenge' => $payload.'.'.$this->sign($payload),
            'difficulty' => (int) config('demo.pow_difficulty'),
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    /** @param array{turnstile_token?: string|null, challenge?: string|null, solution?: string|null} $input */
    public function verify(array $input, string $ip): void
    {
        $this->usesTurnstile() ? $this->verifyTurnstile((string) ($input['turnstile_token'] ?? ''), $ip) : $this->verifyProof((string) ($input['challenge'] ?? ''), (string) ($input['solution'] ?? ''));
    }

    private function verifyTurnstile(string $token, string $ip): void
    {
        if ($token === '') {
            throw self::failed();
        }
        try {
            $ok = Http::asForm()->timeout(5)->post((string) config('demo.turnstile.verify_url'), [
                'secret' => (string) config('demo.turnstile.secret'),
                'response' => $token,
                'remoteip' => $ip,
            ])->json('success') === true;
        } catch (Throwable) {
            $ok = false;
        }
        if (! $ok) {
            throw self::failed();
        }
    }

    private function verifyProof(string $challenge, string $solution): void
    {
        $parts = explode('.', $challenge);
        if (count($parts) !== 3 || $solution === '' || strlen($solution) > 32) {
            throw self::failed();
        }
        [$nonce, $expires, $signature] = $parts;
        if (! hash_equals($this->sign($nonce.'.'.$expires), $signature) || (int) $expires < now()->getTimestamp()) {
            throw self::failed();
        }
        $difficulty = (int) config('demo.pow_difficulty');
        if (! str_starts_with(hash('sha256', $challenge.':'.$solution), str_repeat('0', $difficulty))) {
            throw self::failed();
        }
        // Each challenge works once.
        if (! Cache::add('demo:pow:'.$nonce, true, (int) config('demo.challenge_ttl_seconds'))) {
            throw self::failed();
        }
    }

    private function sign(string $payload): string
    {
        return hash_hmac('sha256', 'demo-challenge:'.$payload, (string) config('app.key'));
    }

    private static function failed(): ApiException
    {
        return new ApiException('demo.challenge_failed', 'We couldn\'t confirm you\'re a person. Reload the page and try again.', 422);
    }
}
