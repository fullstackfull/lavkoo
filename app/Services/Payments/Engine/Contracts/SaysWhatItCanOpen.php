<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;

/** A connector that knows from the account alone which ways cannot be opened there. Asked before settings are published. Nobody is called. */
interface SaysWhatItCanOpen
{
    /**
     * @param list<ChosenWay> $open what a shop opens at this account, the page too, each with the number the shop wrote for it where there is one
     * @param list<ChosenWay> $closed what it closes by name
     * @return array<string, string> by {@see ChosenWay::name()}, the key of the words that say why not
     */
    public function whyNotOpen(AccountInUse $account, string $currency, array $open, array $closed = []): array;
}
