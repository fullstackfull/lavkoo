<?php

namespace App\Services\Payments;

/**
 * How much of what a gateway was asked for it took, where its answer carries both figures.
 *
 * They are the same for most payments. Where the shop has its customers bear the gateway's fee, more was taken than was asked for, and what is on top is
 * the gateway's and not a part of the payment. Where the gateway gave a discount, or a card held too little and was debited for what it held, less was
 * taken, and that is all the shop was paid. So it is what was asked for, unless less was taken.
 */
final class WhatAGatewayTook
{
    /**
     * @param string $asked the field of the amount the gateway was asked for
     * @param string $taken the field of the amount it took from the customer, in the same currency
     *
     * @return string the field that says how much of the first was paid
     */
    public static function fieldOf(GatewayAnswer $answer, string $asked, string $taken): string
    {
        if (!is_numeric($answer->text($asked))) {
            return $taken;
        }

        return is_numeric($answer->text($taken)) && (float) $answer->text($taken) < (float) $answer->text($asked) ? $taken : $asked;
    }
}
