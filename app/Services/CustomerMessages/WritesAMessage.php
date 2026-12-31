<?php

namespace App\Services\CustomerMessages;

use App\Models\CustomerMessage;

/** One kind of message: what it says, and the letter it goes in. Both are asked for while the shop, the language and the money of the reader are in force. */
interface WritesAMessage
{
    /** Null when it is no longer true: the product is sold out again, the order moved on, the review was written. */
    public function draft(CustomerMessage $message): ?MessageDraft;

    /** The page it leads to, also when what it said is over by now. */
    public function page(CustomerMessage $message): ?string;

    public function mail(string $email, MessageDraft $draft, ?string $unsubscribeUrl): void;
}
