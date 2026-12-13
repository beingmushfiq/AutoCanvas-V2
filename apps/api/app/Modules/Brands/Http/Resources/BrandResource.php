<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Resources;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Media\Http\Resources\MediaAssetResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Brand */
final class BrandResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Brand $b */
        $b = $this->resource;
        $b->loadMissing(['approvedProfile.creator', 'approvedProfile.approver', 'draftProfile.creator', 'logo.renditions']);

        return [
            'id' => $b->id,
            'name' => $b->name,
            'slug' => $b->slug,
            'description' => $b->description,
            'website_url' => $b->website_url,
            'category' => $b->category,
            'primary_locale' => $b->primary_locale,
            'timezone' => $b->timezone,
            'status' => $b->status,
            'logo' => $b->logo ? (new MediaAssetResource($b->logo))->resolve($request) : null,
            'approved_profile' => $b->approvedProfile ? (new ProfileVersionResource($b->approvedProfile))->resolve($request) : null,
            'draft_profile' => $b->draftProfile ? (new ProfileVersionResource($b->draftProfile))->resolve($request) : null,
            'created_at' => $b->created_at->toIso8601String(),
        ];
    }
}
