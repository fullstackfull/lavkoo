<?php

namespace App\Services\Payments\PayPlans;

use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\PayPlans\Data\WhoLends;
use App\Services\Storefront\AppLanguageCode;

/** What a customer reads a provider by: the name the owner gave it, else the one the lists of the gateways and of the lenders have. */
final readonly class NameUnderAPrice
{
    public function __construct(private PaymentConnectors $gateways)
    {
    }

    /** @param array<string, string> $given by language */
    public function of(WhoLends $who, array $given = []): string
    {
        $words = $who->way === null ? $this->gateways->describe($who->key)?->words : null;

        return ($given[AppLanguageCode::of(getDefaultLanguage())] ?? null) ?: ($words === null ? $who->name() : translate($words));
    }
}
