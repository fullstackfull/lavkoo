<?php

namespace App\Services\Approvals;

/**
 * The one rule for a paper that one person writes and another approves, wherever it lies: both are known, and they are two.
 *
 * Nobody known is not another person. A desk that lets the writer approve where nobody else holds the right says so, and the audit log says it with it.
 */
final class AnotherPerson
{
    /** What is said to whoever may not, as a key of the words. */
    public const REFUSED = 'another_person_approves_what_you_wrote';

    public static function mayApprove(?int $writtenBy, ?int $approvedBy, bool $isTheOnlyOne = false): bool
    {
        return $writtenBy !== null && $approvedBy !== null && ($writtenBy !== $approvedBy || $isTheOnlyOne);
    }

    /** @return array<string, int|bool|null> the two of an approval, in the same words in every line of the audit log */
    public static function inTheAudit(?int $writtenBy, ?int $approvedBy): array
    {
        return ['written_by' => $writtenBy, 'approved_by' => $approvedBy] + ($writtenBy === $approvedBy ? ['approved_alone' => true] : []);
    }
}
