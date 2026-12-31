<?php

namespace App\Services\Refund;

use RuntimeException;

/** A request for a return that was not taken, with the sentence its customer reads. */
final class ReturnNotTaken extends RuntimeException
{
    private function __construct(string $words, public readonly bool $isAboutPoints = false)
    {
        parent::__construct($words);
    }

    public static function because(string $words): self
    {
        return new self($words);
    }

    public static function itsPointsAreSpent(): self
    {
        return new self(words: translate('you_have_not_sufficient_loyalty_point_to_refund_this_order'), isAboutPoints: true);
    }

    public static function itWasAskedForAlready(): self
    {
        return new self(translate('already_applied_for_refund_request!!'));
    }
}
