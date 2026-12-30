<?php

namespace App\Jobs;

use App\Listeners\Concerns\QueuedMailDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/** A letter to the address an account was reached by until now. Its words are chosen where the change is made, in the language of whoever made it. */
class TellTheFormerAddress implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, QueuedMailDelivery;

    public function __construct(private readonly string $address, private readonly string $subject, private readonly string $body)
    {
    }

    public function handle(): void
    {
        if ((getWebConfig(name: 'mail_config')['status'] ?? 0) != 1 && (getWebConfig(name: 'mail_config_sendgrid')['status'] ?? 0) != 1) {
            return;
        }

        Mail::send('email-templates.customer-message', ['subject' => $this->subject, 'body' => $this->body], fn (Message $letter) => $letter->to($this->address)->subject($this->subject));
    }
}
