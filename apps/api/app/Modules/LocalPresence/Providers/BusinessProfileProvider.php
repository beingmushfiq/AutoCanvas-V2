<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Providers;

use App\Modules\LocalPresence\Domain\GbpConnection;

/**
 * Google Business Profile behind an adapter (LOCAL_PRESENCE_AND_REPUTATION.md §3–§4). Only the
 * fixture implementation exists while the policy gate is unresolved (D-158).
 *
 * @phpstan-type ProviderReview array{id: string, reviewer: string|null, rating: int, comment: string|null, created_at: string, reply: array{comment: string, state: string, policy_reason: string|null, updated_at: string}|null}
 */
interface BusinessProfileProvider
{
    public function key(): string;

    /** @return array{id: string, name: string} */
    public function account(GbpConnection $connection): array;

    /** @return list<array{id: string, title: string, verified: bool, profile: array<string, mixed>}> */
    public function locations(GbpConnection $connection): array;

    /** @param array<string, string> $changes */
    public function updateProfile(GbpConnection $connection, string $locationId, array $changes): void;

    /**
     * Reviews of a verified location; replies are re-read to pick up moderation results.
     *
     * @return list<ProviderReview>
     */
    public function reviews(GbpConnection $connection, string $locationId): array;

    /** Sets the owner reply; returns the moderation state (PENDING until the provider decides). */
    public function putReply(GbpConnection $connection, string $locationId, string $reviewId, string $comment): string;

    public function deleteReply(GbpConnection $connection, string $locationId, string $reviewId): void;
}
