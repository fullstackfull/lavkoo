<?php

namespace App\Services\Payments\Settlements\Data;

/** A transfer a provider announced, how much of it is for one statement, and what the bank shows of it. An announcement is no money. */
final readonly class ProviderTransfer
{
    /**
     * @param string $amount the whole transfer
     * @param string $part how much of it is for the statement it was asked for
     * @param string $arrived what the lines of the bank settled of the whole transfer, nought where the bank shows none
     */
    public function __construct(
        public string $key,
        public string $reference,
        public string $currency,
        public string $amount,
        public string $part,
        public string $arrived = '0',
        public ?string $announcedOn = null,
        public ?string $expectedOn = null,
        public ?string $arrivedOn = null,
        public ?string $bankReference = null,
    ) {
    }
}
