<?php

namespace App\Jobs;

use App\Jobs\Concerns\CarriesItsStorefront;
use App\Listeners\Concerns\QueuedMailDelivery;
use App\Services\Notification\MessageLanguage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Sends one built message to one address.
 *
 * It carries the market of the request that queued it ({@see CarriesItsStorefront}), because a mailable renders in the worker: its subject,
 * its amounts and its links are read when `send()` runs, not when the job was made, so a message queued by a Kuwaiti request would
 * otherwise be written in the platform's own currency and language. The RECORD is not read here, as it is for a shipment, because this job
 * carries no record — only an address and an already-built mailable.
 *
 * And it carries the language of the one who gets it, where whoever queued it knows which that is.
 */
class SendEmailJob implements ShouldQueue
{
    use CarriesItsStorefront, Dispatchable, InteractsWithQueue, Queueable, QueuedMailDelivery, SerializesModels;

    /** @param string|null $language what the one who gets it reads; without it, the language of the worker */
    public function __construct(private readonly mixed $mailTo, private readonly mixed $data, private readonly ?string $language = null)
    {
        $this->carryTheCurrentStorefront();
    }

    public function handle(MessageLanguage $words): void
    {
        $send = fn () => Mail::to($this->mailTo)->send($this->data);

        $this->language === null ? $send() : $words->write(language: $this->language, callback: $send);
    }
}
