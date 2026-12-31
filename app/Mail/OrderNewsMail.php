<?php

namespace App\Mail;

use App\Services\CustomerMessages\MessageDraft;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** News of one order: it left, it arrived, it was cancelled, its money was given back. Built while the shop, the language and the money of its reader are in force. */
class OrderNewsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public MessageDraft $draft)
    {
    }

    public function build(): self
    {
        return $this->subject($this->draft->title)->view('email-templates.order-news');
    }
}
