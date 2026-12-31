<?php

namespace App\Jobs;

use App\Listeners\Concerns\QueuedMailDelivery;
use App\Services\Notification\MessageLanguage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/** One letter to somebody who looks after a page of the shop. Its words are chosen in their language before it is queued, and stand in the queue sealed. */
class WriteToACreator implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, QueuedMailDelivery;

    public function __construct(public readonly string $address, public readonly string $subject, public readonly string $body, public readonly ?string $language = null)
    {
    }

    public function handle(MessageLanguage $languages): void
    {
        if ((getWebConfig(name: 'mail_config')['status'] ?? 0) != 1 && (getWebConfig(name: 'mail_config_sendgrid')['status'] ?? 0) != 1) {
            return;
        }

        $languages->write(language: $this->language, callback: fn () => Mail::send(
            'email-templates.customer-message', ['subject' => $this->subject, 'body' => $this->body], fn (Message $letter) => $letter->to($this->address)->subject($this->subject),
        ));
    }
}
