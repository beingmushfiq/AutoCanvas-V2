<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

/**
 * A labelled stand-in for local development and tests. It returns predictable text built from
 * the request, so the whole flow (credits, outputs, checks) can be exercised without a real model.
 * `[ai:fail]` in the instructions makes it fail; `[ai:auth]` simulates a rejected key.
 */
final class SimulatedProvider implements AiTextProvider
{
    public function key(): string
    {
        return 'simulated';
    }

    public function generate(TextRequest $request, string $apiKey): TextResult
    {
        if (str_contains($request->user, '[ai:auth]')) {
            throw new ProviderError(ProviderError::AUTH, 'The provider rejected the key.');
        }
        if (str_contains($request->user, '[ai:fail]')) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'The provider is temporarily unavailable. Try again later.');
        }
        preg_match('/^Brand: (.+)$/m', $request->system, $brand);
        preg_match('/^Variants: (\d+)$/m', $request->user, $n);
        preg_match('/<instructions>\s*(.*?)\s*<\/instructions>/s', $request->user, $ins);
        $topic = mb_substr(trim((string) preg_replace('/\s+/', ' ', $ins[1] ?? 'your next post')), 0, 80);
        $name = $brand[1] ?? 'Your brand';
        $variants = [];
        $isResearch = str_contains($request->system, 'Task: write') && str_contains($request->system, 'sourced research brief');
        $isStrategy = str_contains($request->system, 'Task: create') && str_contains($request->system, 'campaign strategy outline');
        $isTranslation = str_contains($request->system, 'Task: translate and culturally adapt');
        $isInsight = str_contains($request->system, 'Task: analyze the collected metrics');
        for ($i = 1; $i <= max(1, (int) ($n[1] ?? 1)); $i++) {
            $variants[] = match (true) {
                $isInsight => "[Simulated analytics insight {$i}] {$name}: Observations reflect collected metrics only; network counts are not summed across platforms. Consider testing one caption or timing change next week (simulated provider).",
                $isResearch => "[Simulated research brief {$i}] {$name}: {$topic}.\nConfirmed facts: Based on provided sources only (simulated provider).\nInferences: Not a real AI analysis.",
                $isStrategy => "[Simulated strategy {$i}] {$name} — {$topic}\nObjective: Awareness\nAudience: Brand target audience\nFormat: Short post + visual\nCTA: Learn more\nMeasurement: Track per-account impressions and clicks (simulated provider).",
                $isTranslation => (preg_match('/<target_language>(.*?)<\/target_language>/s', $request->user, $lang) === 1
                    ? "[Simulated {$lang[1]} translation {$i}] "
                    : "[Simulated translation {$i}] ")."{$name}: {$topic}. Written by the simulated provider, not a real translation model.",
                default => "[Simulated draft {$i}] {$name}: {$topic}. Written by the simulated provider, not a real AI model.",
            };
        }
        $text = implode("\n---\n", $variants);
        if (str_contains($request->system, 'Task: plan a small website')) {
            $text = self::sitePlan($name, $topic);
        }

        return new TextResult($text, self::tokens($request->system.$request->user), self::tokens($text), $request->model);
    }

    public function testKey(string $apiKey): void {}

    /** A labelled, well-formed site plan so the planner flow can be tried without a real model. */
    private static function sitePlan(string $name, string $topic): string
    {
        $page = fn (string $title, string $path, array $sections): array => ['title' => $title, 'path' => $path, 'seo_title' => "{$title} | {$name}", 'seo_description' => "[Simulated] {$title} page for {$name}.", 'sections' => $sections];

        return (string) json_encode(['pages' => [
            $page('Home', '/', [
                ['type' => 'hero', 'heading' => "[Simulated] Welcome to {$name}", 'subheading' => mb_substr($topic, 0, 200), 'cta_label' => 'Get in touch'],
                ['type' => 'features', 'heading' => 'What we offer', 'items' => [['title' => 'First offer', 'body' => 'Describe it here: [to confirm]'], ['title' => 'Second offer', 'body' => 'Describe it here: [to confirm]']]],
                ['type' => 'cta', 'heading' => 'Ready to talk?', 'body' => 'Tell us what you need.', 'button_label' => 'Contact us'],
            ]),
            $page('About', '/about', [['type' => 'text', 'heading' => "About {$name}", 'body' => "Written by the simulated provider, not a real AI model.\n\nOur story: [to confirm]"]]),
            $page('Contact', '/contact', [
                ['type' => 'text', 'heading' => 'Contact us', 'body' => 'Opening hours: [to confirm]'],
                ['type' => 'faq', 'heading' => 'Questions', 'items' => [['question' => 'How soon do you reply?', 'answer' => '[to confirm]']]],
            ]),
        ]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function tokens(string $text): int
    {
        return max(1, (int) ceil(mb_strlen($text) / 4));
    }
}
