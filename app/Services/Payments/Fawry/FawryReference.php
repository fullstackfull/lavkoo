<?php

namespace App\Services\Payments\Fawry;

/**
 * Our reference as Fawry is told it: the attempt without its dashes, which is the shape of the reference in Fawry's own example of a payment that is asked
 * about. What signs Fawry takes in one is not written down.
 */
final class FawryReference
{
    /** No payment of a shop has it. */
    public const NOBODYS = '00000000000000000000000000000000';

    public static function of(string $attemptId): string
    {
        return strtolower(str_replace('-', '', $attemptId));
    }

    /** The attempt a reference belongs to, or null for one this engine did not write. */
    public static function attemptIn(string $reference): ?string
    {
        return preg_match('/^([0-9a-f]{8})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{12})$/Di', $reference, $part) === 1
            ? strtolower(implode('-', array_slice($part, 1)))
            : null;
    }

    /** Fawry's own number. Its examples write it with a stroke in front and without one, and what the customer says at the till is the figures. */
    public static function numberIn(string $said): ?string
    {
        $number = ltrim($said, '/');

        return ctype_digit($number) ? $number : null;
    }
}
