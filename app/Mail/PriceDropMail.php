<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStoppedFromTheMailbox;
use App\Services\CustomerMessages\MessageDraft;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** A wished product costs less than at any time of the last 30 days. Built while the shop, the language and the money of its reader are in force. */
class PriceDropMail extends Mailable
{
    use CanBeStoppedFromTheMailbox, Queueable, SerializesModels;

    public function __construct(public MessageDraft $draft, public ?string $unsubscribeUrl = null)
    {
    }

    public function build(): self
    {
        return $this->subject($this->draft->title)->view('email-templates.price-drop');
    }
}
