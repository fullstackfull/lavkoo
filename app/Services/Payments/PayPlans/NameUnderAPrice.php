<?php

namespace App\Services\Payments\PayPlans;

use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\NameOfAGateway;
use App\Services\Storefront\AppLanguageCode;

/** What a customer reads a provider by: the name the owner gave it, else the one the list of the gateways has. */
final readonly class NameUnderAPrice
{
    public function __construct(private PaymentConnectors $gateways)
    {
    }

    /** @param array<string, string> $given by language */
    public function of(string $gateway, array $given = []): string
    {
        $words = $this->gateways->describe($gateway)?->words;

        return ($given[AppLanguageCode::of(getDefaultLanguage())] ?? null) ?: ($words === null ? NameOfAGateway::shown(key: $gateway) : translate($words));
    }
}
