<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStoppedFromTheMailbox;
use App\Services\CustomerMessages\MessageDraft;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** How was it? Asked once for an order. Built while the shop, the language and the money of its reader are in force. */
class ReviewInvitationMail extends Mailable
{
    use CanBeStoppedFromTheMailbox, Queueable, SerializesModels;

    public function __construct(public MessageDraft $draft, public ?string $unsubscribeUrl = null)
    {
    }

    public function build(): self
    {
        return $this->subject($this->draft->title)->view('email-templates.review-invitation');
    }
}
