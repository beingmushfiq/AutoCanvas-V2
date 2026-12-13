<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Resources;

use App\Modules\Brands\Domain\BrandProfileVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BrandProfileVersion */
final class ProfileVersionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BrandProfileVersion $v */
        $v = $this->resource;

        return [
            'id' => $v->id,
            'version' => $v->version,
            'status' => $v->status,
            'revision' => $v->revision,
            'profile' => $v->profile,
            'change_summary' => $v->change_summary,
            'created_by' => $v->creator?->name,
            'created_at' => $v->created_at->toIso8601String(),
            'approved_by' => $v->approver?->name,
            'approved_at' => $v->approved_at?->toIso8601String(),
            'unconfirmed_facts' => $v->unconfirmedFactCount(),
        ];
    }
}
