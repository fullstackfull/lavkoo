<?php

namespace App\Services\Payments\Engine\Sellers;

use App\Models\PaymentCollectionMandate;
use App\Models\PaymentSellerAppointment;
use App\Services\Approvals\AnotherPerson;
use DateTimeInterface;
use DomainException;

/** What has to be on a paper before anybody may approve it, and who may. */
final class Paper
{
    public const DECIDED = 'this_paper_was_decided_already';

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

    /** @throws DomainException where the one who wrote it approves it, or where it was approved or taken back already */
    public static function mustWaitFor(PaymentCollectionMandate|PaymentSellerAppointment $paper, int $by, bool $isTheOnlyOne = false): void
    {
        if (!AnotherPerson::mayApprove(writtenBy: $paper->written_by, approvedBy: $by, isTheOnlyOne: $isTheOnlyOne)) {
            throw new DomainException(AnotherPerson::REFUSED);
        }
        if ($paper->approved_at !== null || $paper->revoked_at !== null) {
            throw new DomainException(self::DECIDED);
        }
    }
}
