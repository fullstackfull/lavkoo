<?php

namespace App\Services\Payments\Engine\Data;

/**
 * What the customer is shown to pay with outside the shop, while the attempt waits. That it was made says nothing of money. The same one is shown again when
 * the page is opened again, and a new one is asked for only when a person or the provider ended this.
 */
final readonly class ShownToPay
{
    public const QR = 'qr';
    public const CODE = 'code';
    public const REQUEST_SENT = 'request_sent';
    public const LINK = 'link';

    /**
     * @param string|null $endsAt when the provider says it ends, with its offset; null where it did not say
     * @param string|null $code what is typed into the app of the bank by whoever cannot scan, beside a QR
     * @param list<array{to: string, url: string}> $links the apps that open this payment on the phone it is read on: the key of the words on the button, and the address
     */
    public function __construct(
        public string $as,
        public ?string $text = null,
        public ?string $endsAt = null,
        public ?string $programme = null,
        public ?string $code = null,
        public array $links = [],
    ) {
    }
}
