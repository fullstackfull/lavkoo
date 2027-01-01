<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\RefundAnswer;

/**
 * Told of money that came and money that went back, once each, inside the transaction that writes it down. Registered by tag `payments.hears_money`.
 *
 * It calls nobody and is quick, because a payment waits for it. Whatever goes wrong in it is undone alone and logged: money that came is written down
 * whether or not somebody else could keep their own account of it.
 */
interface HearsOfMoney
{
    /** Also for the second of two attempts that both took money, and for money that waits for a person ({@see Attempt::$raised}). @param string $collectedOn Y-m-d H:i:s */
    public function collected(Attempt $attempt, string $collectedOn): void;

    /** `$answer->state` is BY_HAND where a person gave it back in another way. @param string $on Y-m-d H:i:s */
    public function givenBack(Attempt $attempt, RefundAnswer $answer, string $amount, string $currency, string $on): void;
}
