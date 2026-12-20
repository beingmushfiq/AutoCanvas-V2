<?php

declare(strict_types=1);

namespace App\Shared\Features;

use App\Modules\PlatformAdmin\Application\PlatformControls;
use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Routes of a flagged service answer 404 while the flag is off, as if they didn't exist. */
final class RequireFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! self::enabled($feature)) {
            throw new ApiException('not_found', 'Not found.', 404);
        }

        return $next($request);
    }

    public static function enabled(string $feature): bool
    {
        $override = PlatformControls::featureOverride($feature);
        if ($override !== null) {
            return $override;
        }

        return (bool) config("features.{$feature}", false);
    }

    /** @return list<string> */
    public static function all(): array
    {
        $flags = config('features');

        return is_array($flags) ? array_map('strval', array_keys(array_filter($flags))) : [];
    }
}
