<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Contracts;

use RuntimeException;

/**
 * Thrown when an outbound mutating provider request times out or disconnects
 * before a definitive response is received. Callers MUST transition the resource
 * to `unknown_outcome` and reconcile before retrying.
 */
final class AmbiguousProviderOutcomeException extends RuntimeException {}
