<?php

namespace App\Services\Payments\Engine\Sellers;

use DateTimeInterface;
use DomainException;

/** What has to be on a paper before anybody may approve it. */
final class Paper
{
    /** @throws DomainException */
    public static function mustBeWhole(string $document, DateTimeInterface $from, ?DateTimeInterface $until): void
    {
        if (trim($document) === '') {
            throw new DomainException('the_document_is_not_named');
        }
        if ($until !== null && $until <= $from) {
            throw new DomainException('it_ends_before_it_starts');
        }
    }
}
