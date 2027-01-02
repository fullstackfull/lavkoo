<?php

namespace App\Services\Payments\Settlements;

use App\Enums\Odoo\OdooDomain;
use App\Models\PaymentSettlementItem;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Corrections\RefundsOfTheEngine;
use App\Services\Payments\Settlements\Enums\Fact;
use App\Services\Payments\Settlements\Enums\ItemKind;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;

/**
 * Whether Odoo holds the entry of a payment, by the ties the engine of Odoo wrote down. It asks no server, so a page never waits for Odoo.
 *
 * A tie says that the entry is there. That its figures agree is said by the matching centre and by nothing here.
 */
class OdooOfAPayment
{
    private const MODEL = 'account.payment';

    public function __construct(private readonly Container $container, private readonly RefundsOfTheEngine $refunds)
    {
    }

    /** A payment and a refund have one name for everybody. What a bank took back has no entry of its own in Odoo that is made from here. */
    private function nameOf(PaymentSettlementItem $item): ?LocalRef
    {
        return match ($item->kind) {
            ItemKind::Collected => new LocalRef(type: 'payment', id: $item->payment_key),
            ItemKind::GivenBack => $this->refunds->nameOf(id: Str::after($item->event_key, $item->kind->value . ':')),
            default => null,
        };
    }

    /** @return array{0: Fact, 1: ?string} */
    public function of(PaymentSettlementItem $item): array
    {
        if (!$this->container->bound(LinkBook::class) || !$this->container->bound(Scopes::class)) {
            return [Fact::NotUsed, null];
        }
        $scopes = array_filter(
            $this->container->make(Scopes::class)->openFor(OdooDomain::Payments),
            static fn (OdooScope $scope): bool => $scope->legalEntityId === $item->company_id && in_array($scope->storefrontCountry, ['', $item->market], true),
        );
        if ($scopes === []) {
            return [Fact::NotUsed, null];
        }

        $local = $this->nameOf(item: $item);
        foreach ($local === null ? [] : $scopes as $scope) {
            $remote = $this->container->make(LinkBook::class)->remoteOf(scope: $scope, local: $local, model: self::MODEL);
            if ($remote !== null) {
                return [Fact::Yes, $remote->model . ' ' . $remote->id];
            }
        }

        return [Fact::NotYet, null];
    }
}
