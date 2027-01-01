<?php

namespace App\Services\Payments\Engine\Sellers;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * The company that sells and invoices, settled before any account is chosen: the one an order was stamped with, and for a basket the one that sells in the
 * market now. Null where a shop registers its companies and has none for the market: nothing may then be collected the new way.
 */
#[Singleton]
final class WhoSells
{
    public function __construct(private readonly LegalEntityRegistry $companies, private readonly SellerAppointments $appointments)
    {
    }

    public function in(string $market): ?int
    {
        if (!$this->companies->isEnabled()) {
            return PaymentContext::THE_SHOP_ITSELF;
        }
        // Asked of the table and not of what the registry remembers, so that an appointment counts from the moment it is approved.
        $appointed = $this->appointments->companyOf(market: $market);
        $company = $appointed === null ? $this->companies->forCountry($market) : $this->companies->byId($appointed);

        return $company === null ? null : (int) $company->id;
    }

    /** @param object $order a row or a model of `orders` */
    public function of(object $order): ?int
    {
        $stamped = $order->{LegalEntityRegistry::COLUMN} ?? null;

        return $this->companies->isEnabled() && $stamped !== null ? (int) $stamped : $this->in(market: $this->marketOf(order: $order));
    }

    public function marketOf(object $order): string
    {
        $stamped = trim((string) ($order->{StorefrontCatalog::COLUMN} ?? ''));

        return $stamped === '' ? $this->marketServed() : strtoupper($stamped);
    }

    /** The shop this request is served from, and the first one of the installation where there is only one. */
    public function marketServed(): string
    {
        return strtoupper(StorefrontCatalog::storefront() ?? StorefrontResolver::fromConfig()->defaultCountry());
    }
}
