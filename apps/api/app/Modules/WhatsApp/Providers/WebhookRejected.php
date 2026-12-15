<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Providers;

use RuntimeException;

/** A webhook that failed verification; answered with 400 and never applied. */
final class WebhookRejected extends RuntimeException {}
