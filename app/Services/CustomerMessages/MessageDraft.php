<?php

namespace App\Services\CustomerMessages;

/** What a message says, in the language and the money of its reader, before a channel gives it its shape. */
final readonly class MessageDraft
{
    /**
     * @param array<string, mixed> $push what the phone is told besides the words: the kind it knows, and the product or the order it opens
     * @param array<string, string> $words what an approved WhatsApp template may be filled in with, by the name of its field
     * @param array<string, mixed> $letter what the letter shows besides
     */
    public function __construct(
        public string $title,
        public string $text,
        public string $link,
        public string $image = '',
        public array $push = [],
        public array $words = [],
        public array $letter = [],
    ) {
    }
}
