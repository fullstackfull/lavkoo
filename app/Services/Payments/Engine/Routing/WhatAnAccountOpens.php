<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\KnowsItsNumbers;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\SaysWhatItCanOpen;
use App\Services\Payments\Engine\Data\ChosenWay;
use Illuminate\Container\Attributes\Singleton;

/** What the connector of an account knows of its ways in one currency: the number each is paid through, and those that cannot be opened. */
#[Singleton]
final class WhatAnAccountOpens
{
    public function __construct(private readonly PaymentConnectors $connectors, private readonly MerchantAccounts $accounts)
    {
    }

    /**
     * The way with its number. Null where the account has none for it, or the shop wrote one that is of another way. A page that shows several ways has no
     * number of its own, and a connector that knows none is asked nothing: both come back as they are.
     */
    public function filledIn(ChosenWay $way, PaymentGatewayAccount $account, string $currency): ?ChosenWay
    {
        $connector = $this->connectors->connector((string) $account->gateway);
        if (!$connector instanceof KnowsItsNumbers || $way->kind === PaymentMethodKind::HOSTED_PAGE) {
            return $way;
        }
        foreach ($connector->ways(account: $this->accounts->open(account: $account), currency: strtoupper($currency)) as $known) {
            if (self::isNumberOf(known: $known, way: $way)) {
                return in_array($way->integration, [null, $known->integration], true)
                    ? new ChosenWay(kind: $way->kind, programme: $way->programme, plan: $way->plan, integration: $known->integration)
                    : null;
            }
        }

        return null;
    }

    /**
     * @param list<ChosenWay> $open
     * @param list<ChosenWay> $closed
     * @return array<string, string> by the name of the way, the key of the words that say why not; nothing where the connector does not say
     */
    public function whyNotOpen(PaymentGatewayAccount $account, string $currency, array $open, array $closed = []): array
    {
        $connector = $this->connectors->connector((string) $account->gateway);

        return $connector instanceof SaysWhatItCanOpen
            ? $connector->whyNotOpen(account: $this->accounts->open(account: $account), currency: strtoupper($currency), open: $open, closed: $closed)
            : [];
    }

    /** All banks may stand behind one number, and the plan then says which of them. No other way is paid under a name its account does not know. */
    private static function isNumberOf(ChosenWay $known, ChosenWay $way): bool
    {
        return $known->name() === $way->name()
            || ($way->kind === PaymentMethodKind::BANK_INSTALMENTS && $known->name() === $way->kind->value);
    }
}
