<?php

namespace App\Services\Referral;

use App\Services\Storefront\StorefrontCurrency;

/**
 * What the page of an invitation may say truly: the friend's part off the first order and what the one who invited is given for it.
 *
 * Read from the same two settings that pay both. A part of nothing is not told, nor a part {@see ReferralDiscount::of()} would refuse: one
 * whose days are over the moment it is given, and a fixed sum in a market that prices in a currency of its own.
 */
final class WhatAnInvitationPromises
{
    public function __construct(private readonly StorefrontCurrency $currency)
    {
    }

    /** @return array{figure: float, isShare: bool}|null */
    public function toTheFriend(): ?array
    {
        $offer = getWebConfig(name: 'ref_earning_customer');
        $figure = (float) ($offer['discount_amount'] ?? 0);
        $isShare = ($offer['discount_type'] ?? 'percentage') !== 'flat';
        $isGiven = ($offer['ref_earning_discount_status'] ?? 0) == 1 && $figure > 0 && ($offer['validity'] ?? 0) > 0;

        return $isGiven && ($isShare || $this->currency->currencyCodeInForce() === null) ? ['figure' => $figure, 'isShare' => $isShare] : null;
    }

    public function toTheOneWhoInvites(): ?float
    {
        $reward = (float) (getWebConfig(name: 'ref_earning_exchange_rate') ?? 0);

        return $reward > 0 ? $reward : null;
    }
}
