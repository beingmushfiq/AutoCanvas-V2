<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Validates the whole BrandProfileData document (contracts/openapi.yaml) with explicit limits. */
final class ProfileDraftRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $text = fn (int $max): array => ['nullable', 'string', "max:{$max}"];
        $list = fn (int $max): array => ['sometimes', 'array', "max:{$max}"];
        $url = ['nullable', 'string', 'max:2048', 'url:https,http'];
        $p = 'profile.';

        return [
            'revision' => ['required', 'integer', 'min:0'],
            'change_summary' => $text(500),
            'profile' => ['required', 'array'],
            $p.'positioning' => $text(2000),
            $p.'mission' => $text(2000),
            $p.'goals' => $list(20), $p.'goals.*' => ['string', 'max:300'],
            $p.'audience_summary' => $text(2000),
            $p.'colors' => ['sometimes', 'array'],
            $p.'colors.primary' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            $p.'colors.secondary' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            $p.'colors.accent' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            $p.'fonts' => ['sometimes', 'array'],
            $p.'fonts.heading' => $text(100),
            $p.'fonts.body' => $text(100),
            $p.'location' => ['sometimes', 'array'],
            $p.'location.country' => $text(120),
            $p.'location.region' => $text(120),
            $p.'location.city' => $text(120),
            $p.'voice' => ['sometimes', 'array'],
            $p.'voice.tone' => $list(20), $p.'voice.tone.*' => ['string', 'max:60'],
            $p.'voice.guidelines' => $text(4000),
            $p.'voice.preferred_terms' => $list(100), $p.'voice.preferred_terms.*' => ['string', 'max:100'],
            $p.'voice.avoided_terms' => $list(100), $p.'voice.avoided_terms.*' => ['string', 'max:100'],
            $p.'voice.example_phrases' => $list(20), $p.'voice.example_phrases.*' => ['string', 'max:500'],
            $p.'audiences' => $list(20),
            $p.'audiences.*.name' => ['required', 'string', 'max:120'],
            $p.'audiences.*.description' => $text(1000),
            $p.'audiences.*.needs' => $list(20), $p.'audiences.*.needs.*' => ['string', 'max:200'],
            $p.'content_pillars' => $list(20),
            $p.'content_pillars.*.name' => ['required', 'string', 'max:120'],
            $p.'content_pillars.*.description' => $text(1000),
            $p.'content_pillars.*.enabled' => ['sometimes', 'boolean'],
            $p.'products' => $list(100),
            $p.'products.*.name' => ['required', 'string', 'max:200'],
            $p.'products.*.description' => $text(2000),
            $p.'products.*.url' => $url,
            $p.'products.*.claims' => $list(50),
            $p.'products.*.claims.*.text' => ['required', 'string', 'max:500'],
            $p.'products.*.claims.*.evidence' => $text(1000),
            $p.'products.*.claims.*.source' => ['sometimes', 'string', 'in:manual,website,document,ai'],
            $p.'products.*.claims.*.source_url' => $url,
            $p.'products.*.claims.*.confirmed' => ['sometimes', 'boolean'],
            $p.'rules' => $list(100),
            $p.'rules.*.type' => ['required', 'string', 'in:prohibited_claim,prohibited_topic,required_disclosure,legal_language,other'],
            $p.'rules.*.text' => ['required', 'string', 'max:1000'],
            $p.'rules.*.severity' => ['required', 'string', 'in:block,warn'],
            $p.'competitors' => $list(50),
            $p.'competitors.*.name' => ['required', 'string', 'max:200'],
            $p.'competitors.*.url' => $url,
            $p.'competitors.*.notes' => $text(1000),
        ];
    }
}
