<?php

namespace App\Services\Odoo\Matching\Data;

/** One reason why two profits differ, with its amount. */
final readonly class BridgeLine
{
    /** The amount is in both, in different months. */
    public const TIMING = 'timing';
    /** The shop's report carries an estimate and the books the bill. */
    public const ESTIMATE = 'estimate';
    /** One of the two recognises it on another occasion, or not at all. */
    public const RECOGNITION = 'recognition';
    /** It is divided between orders or periods in another way. */
    public const DIVISION = 'division';
    public const CAUSES = [self::TIMING, self::ESTIMATE, self::RECOGNITION, self::DIVISION];

    /**
     * @param string $words a code, written out as `odoo_matching_line_<code>` in every language
     * @param string $amount what it adds to the profit of the shop's report on the way to the profit of the books, signed
     */
    public function __construct(public string $cause, public string $words, public string $currency, public string $amount, public string $reference = '')
    {
    }
}
