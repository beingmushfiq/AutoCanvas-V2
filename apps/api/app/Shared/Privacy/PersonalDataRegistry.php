<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

use App\Modules\Crm\Domain\CrmContact;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\Website\Domain\WebsiteFormSubmission;
use App\Modules\WhatsApp\Domain\WaContact;
use Illuminate\Database\Eloquent\Model;

/**
 * The workspace-scoped models that hold personal data about third parties (contacts, form
 * respondents, creators, reviewers), and so are subject to data access and erasure requests
 * (DEVELOPMENT_PLAN Stage 12). Keyed by a stable URL slug.
 *
 * Add a model here when it stores personal data; its records then appear in the privacy export
 * and become erasable through the same endpoint. Every model listed must have a `workspace_id`.
 */
final class PersonalDataRegistry
{
    /**
     * Slug => Eloquent model class. Slugs are an API contract: never rename or reuse one.
     *
     * @var array<string, class-string<Model>>
     */
    public const MODELS = [
        'whatsapp-contacts' => WaContact::class,
        'website-form-submissions' => WebsiteFormSubmission::class,
        'ugc-creators' => UgcCreator::class,
        'gbp-reviews' => GbpReview::class,
        'crm-contacts' => CrmContact::class,
    ];

    /** The slugs, for route constraints and tests. */
    public static function slugsPattern(): string
    {
        return implode('|', array_keys(self::MODELS));
    }

    /** @return class-string<Model>|null */
    public static function modelFor(string $slug): ?string
    {
        return self::MODELS[$slug] ?? null;
    }
}
