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
 * And it carries the language of whoever queued it, who is the reader: the one letter it takes is that of points turned into money by their owner.
 */
class SendEmailJob implements ShouldQueue
{
    use CarriesItsStorefront, Dispatchable, InteractsWithQueue, Queueable, QueuedMailDelivery, SerializesModels;

    private readonly string $language;

    public function __construct(private readonly mixed $mailTo, private readonly mixed $data)
    {
        $this->language = getDefaultLanguage();
        $this->carryTheCurrentStorefront();
    }

    public function handle(MessageLanguage $words): void
    {
        $words->write(language: $this->language, callback: fn () => Mail::to($this->mailTo)->send($this->data));
    }
}
