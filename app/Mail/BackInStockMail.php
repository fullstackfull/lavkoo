<?php

namespace App\Mail;

use App\Services\CustomerMessages\MessageDraft;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** What somebody asked to be told about is there again. Built while the shop, the language and the money of its reader are in force. */
class BackInStockMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public MessageDraft $draft)
    {
    }

    public function build(): self
    {
        return $this->subject($this->draft->title)->view('email-templates.back-in-stock');
    }
}
