<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\WhatsApp\Application\Sender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class SendWhatsAppMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1; // a send is never retried blindly; a failure is recorded on the message

    /** @param list<string> $variables */
    public function __construct(public readonly string $messageId, public readonly array $variables = [])
    {
        $this->onQueue('whatsapp');
    }

    public function handle(Sender $sender): void
    {
        $sender->deliver($this->messageId, $this->variables);
    }
}
