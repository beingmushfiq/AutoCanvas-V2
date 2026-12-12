<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Domain\User;
use App\Modules\Identity\Http\Requests\ProfileUpdateRequest;
use App\Modules\Identity\Http\Resources\CurrentUserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CurrentUserController
{
    public function show(Request $request): CurrentUserResource
    {
        return new CurrentUserResource($request->user());
    }

    public function update(ProfileUpdateRequest $request): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data): void {
            $user->fill(array_intersect_key($data, array_flip(['name', 'locale', 'timezone'])))->save();
            if (array_key_exists('theme_mode', $data)) {
                $user->preference()->updateOrCreate([], ['theme_mode' => $data['theme_mode']]);
            }
        });

        return new CurrentUserResource($user->fresh('preference'));
    }
}
