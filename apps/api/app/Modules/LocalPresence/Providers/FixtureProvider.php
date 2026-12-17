<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Providers;

use App\Modules\LocalPresence\Domain\GbpConnection;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Str;

/**
 * Labelled sample data that behaves like the Business Profile and Reviews APIs (D-158), stored on
 * the connection so each workspace has its own. Replies start PENDING and are moderated on the
 * next read: a reply containing a link is REJECTED, anything else APPROVED.
 */
final class FixtureProvider implements BusinessProfileProvider
{
    public function key(): string
    {
        return 'fixture';
    }

    public function account(GbpConnection $connection): array
    {
        return ['id' => 'fixture-account', 'name' => 'Sample account (fixture data)'];
    }

    public function locations(GbpConnection $connection): array
    {
        $out = [];
        foreach ($this->state($connection)['locations'] as $id => $l) {
            $out[] = ['id' => (string) $id, 'title' => $l['title'], 'verified' => $l['verified'], 'profile' => $l['profile']];
        }

        return $out;
    }

    public function updateProfile(GbpConnection $connection, string $locationId, array $changes): void
    {
        $state = $this->state($connection);
        if (! isset($state['locations'][$locationId])) {
            throw new ApiException('gbp.provider_not_found', 'The location no longer exists on the provider.', 409);
        }
        if (! $state['locations'][$locationId]['verified']) {
            throw new ApiException('gbp.unverified', 'Only verified locations can be changed.', 409);
        }
        $state['locations'][$locationId]['profile'] = array_merge($state['locations'][$locationId]['profile'], $changes);
        $this->save($connection, $state);
    }

    public function reviews(GbpConnection $connection, string $locationId): array
    {
        $state = $this->state($connection);
        if (! ($state['locations'][$locationId]['verified'] ?? false)) {
            return [];
        }
        $changed = false;
        foreach ($state['reviews'][$locationId] ?? [] as $i => $r) {
            if (($r['reply']['state'] ?? null) === 'PENDING') {
                $reject = preg_match('#https?://|www\.#i', $r['reply']['comment']) === 1;
                $r['reply'] = ['comment' => $r['reply']['comment'], 'state' => $reject ? 'REJECTED' : 'APPROVED', 'policy_reason' => $reject ? 'Replies can\'t contain links.' : null, 'updated_at' => $r['reply']['updated_at']];
                $state['reviews'][$locationId][$i] = $r;
                $changed = true;
            }
        }
        if ($changed) {
            $this->save($connection, $state);
        }

        return $state['reviews'][$locationId] ?? [];
    }

    public function putReply(GbpConnection $connection, string $locationId, string $reviewId, string $comment): string
    {
        $state = $this->state($connection);
        foreach ($state['reviews'][$locationId] ?? [] as $i => $r) {
            if ($r['id'] === $reviewId) {
                $state['reviews'][$locationId][$i]['reply'] = ['comment' => $comment, 'state' => 'PENDING', 'policy_reason' => null, 'updated_at' => now()->toIso8601String()];
                $this->save($connection, $state);

                return 'PENDING';
            }
        }
        throw new ApiException('gbp.provider_not_found', 'The review no longer exists on the provider.', 409);
    }

    public function deleteReply(GbpConnection $connection, string $locationId, string $reviewId): void
    {
        $state = $this->state($connection);
        foreach ($state['reviews'][$locationId] ?? [] as $i => $r) {
            if ($r['id'] === $reviewId) {
                $state['reviews'][$locationId][$i]['reply'] = null;
            }
        }
        $this->save($connection, $state);
    }

    /** A new customer review on the fixture provider, for trying the inbox. */
    public function addReview(GbpConnection $connection, string $locationId, int $rating, string $comment, string $reviewer): void
    {
        $state = $this->state($connection);
        $state['reviews'][$locationId][] = ['id' => 'fixture-review-'.Str::lower(Str::random(10)), 'reviewer' => $reviewer, 'rating' => $rating, 'comment' => $comment, 'created_at' => now()->toIso8601String(), 'reply' => null];
        $this->save($connection, $state);
    }

    /** @return array{locations: array<string, array{title: string, verified: bool, profile: array<string, mixed>}>, reviews: array<string, list<array{id: string, reviewer: string|null, rating: int, comment: string|null, created_at: string, reply: array{comment: string, state: string, policy_reason: string|null, updated_at: string}|null}>>} */
    private function state(GbpConnection $connection): array
    {
        /** @var array{locations: array<string, array{title: string, verified: bool, profile: array<string, mixed>}>, reviews: array<string, list<array{id: string, reviewer: string|null, rating: int, comment: string|null, created_at: string, reply: array{comment: string, state: string, policy_reason: string|null, updated_at: string}|null}>>} */
        return $connection->fixture_state ?? self::seed();
    }

    /** @param array<string, mixed> $state */
    private function save(GbpConnection $connection, array $state): void
    {
        $connection->forceFill(['fixture_state' => $state])->save();
    }

    /** @return array<string, mixed> */
    public static function seed(): array
    {
        $ago = fn (int $days): string => now()->subDays($days)->toIso8601String();
        $profile = fn (string $street, bool $complete): array => [
            'categories' => ['Coffee shop', 'Cafe'], 'address' => "{$street}, Sampletown", 'phone' => $complete ? '+44 20 7946 0000' : '',
            'website' => $complete ? 'https://example.com' : '', 'description' => $complete ? 'Small-batch coffee roasted on site. (Fixture data.)' : '',
            'hours' => 'Mon–Fri 08:00–16:00; Sat 09:00–14:00', 'open_status' => 'OPEN',
        ];

        return [
            'locations' => [
                'fixture-loc-riverside' => ['title' => 'Sample Cafe – Riverside', 'verified' => true, 'profile' => $profile('1 River Walk', true)],
                'fixture-loc-old-town' => ['title' => 'Sample Cafe – Old Town', 'verified' => true, 'profile' => $profile('22 Market Square', false)],
                'fixture-loc-kiosk' => ['title' => 'Sample Cafe – Station kiosk', 'verified' => false, 'profile' => $profile('Platform 1', false)],
            ],
            'reviews' => [
                'fixture-loc-riverside' => [
                    ['id' => 'fixture-review-1', 'reviewer' => 'Sample reviewer A', 'rating' => 5, 'comment' => 'Great flat white and friendly staff.', 'created_at' => $ago(2), 'reply' => null],
                    ['id' => 'fixture-review-2', 'reviewer' => 'Sample reviewer B', 'rating' => 2, 'comment' => 'Waited twenty minutes for a coffee on Saturday.', 'created_at' => $ago(5), 'reply' => null],
                    ['id' => 'fixture-review-3', 'reviewer' => 'Sample reviewer C', 'rating' => 4, 'comment' => 'Nice beans to take home.', 'created_at' => $ago(12), 'reply' => ['comment' => 'Thanks for visiting!', 'state' => 'APPROVED', 'policy_reason' => null, 'updated_at' => $ago(11)]],
                ],
                'fixture-loc-old-town' => [
                    ['id' => 'fixture-review-4', 'reviewer' => null, 'rating' => 3, 'comment' => null, 'created_at' => $ago(1), 'reply' => null],
                    ['id' => 'fixture-review-5', 'reviewer' => 'Sample reviewer D', 'rating' => 1, 'comment' => 'Closed when the sign said open.', 'created_at' => $ago(8), 'reply' => null],
                ],
                'fixture-loc-kiosk' => [
                    ['id' => 'fixture-review-6', 'reviewer' => 'Sample reviewer E', 'rating' => 5, 'comment' => 'Hidden: this location is not verified.', 'created_at' => $ago(3), 'reply' => null],
                ],
            ],
        ];
    }
}
