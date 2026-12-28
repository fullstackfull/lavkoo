<?php

namespace App\Services\Payments;

use App\Models\Admin;
use App\Models\OfflinePaymentMethod;
use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontResolver;

use function App\Utils\payment_gateways;

/**
 * With what a customer of each open market can pay today, for the head of the payment page. It asks the questions the checkout asks and no provider:
 * whether the way is open in the market, whether a gateway that is offered takes its money, and whether an account to transfer to is shown there.
 *
 * A gateway that is switched on with a missing key is offered by the checkout and refuses every payment, so here it is no way to pay.
 */
final readonly class WaysToPayInEachMarket
{
    public const CASH = 'cash';

    public const CARD = 'card';

    public const TRANSFER = 'transfer';

    public const WALLET = 'wallet';

    public const WORKS = 'works';

    /** Every gateway that would take the payment is in its test mode: the customer pays and no money moves. */
    public const REHEARSES = 'rehearses';

    /** The way is open and there is nothing behind it: no gateway for the currency of the market, no account to transfer to. */
    public const EMPTY = 'empty';

    public const SHUT = 'shut';

    public function __construct(
        private StorefrontPaymentMethods $doors,
        private MethodsThisMarketCanCollectWith $collectable,
        private PaymentRoutingService $routing,
        private GatewayReadiness $readiness,
        private OfferedOfflinePaymentMethod $transfers,
        private StorefrontCurrency $currencies,
        private StaffCountryScope $staff,
    ) {
    }

    /**
     * @return list<array{market: string, currency: string, ways: array<string, string>, gateways: list<string>, transfers: list<string>, can_pay: bool}>
     *         `can_pay` leaves the wallet out: only a customer who has a balance already can pay with it
     */
    public function seenBy(?Admin $admin): array
    {
        $resolver = StorefrontResolver::fromConfig();
        $held = $this->staff->countriesOf(admin: $admin);
        $gateways = array_filter($this->readiness->all(), static fn (array $gateway): bool => $gateway['ready']);
        $rehearsing = array_column(array_filter($gateways, static fn (array $gateway): bool => $gateway['rehearsing']), 'gateway');
        $markets = [];

        foreach ($resolver->activeStorefronts() as ['country' => $market, 'currency' => $currency]) {
            if ($held !== null && !in_array($market, $held, true)) {
                continue;
            }

            $markets[] = $resolver->contextOfRecordedCountry(countryCode: $market)->serve(
                callback: fn (): array => $this->of(market: $market, currency: $currency, ready: array_column($gateways, 'gateway'), rehearsing: $rehearsing),
            );
        }

        return $markets;
    }

    /**
     * @param list<string> $ready
     * @param list<string> $rehearsing
     */
    private function of(string $market, string $currency, array $ready, array $rehearsing): array
    {
        $gateways = $this->isOpen(market: $market, door: StorefrontPaymentMethods::DIGITAL_PAYMENT)
            ? $this->collectable->keep(methods: $this->routing->applyToModelsForStorefront(models: payment_gateways(), storefront: $market))
                ->pluck('key_name')->intersect($ready)->values()->all()
            : null;
        $transfers = $this->isOpen(market: $market, door: StorefrontPaymentMethods::OFFLINE_PAYMENT)
            ? $this->transfers->listForCustomers()->get()->map(static fn (OfflinePaymentMethod $transfer): string => (string) $transfer->method_name)->all()
            : null;
        $ways = [
            self::CASH => $this->isOpen(market: $market, door: StorefrontPaymentMethods::CASH_ON_DELIVERY) ? self::WORKS : self::SHUT,
            self::CARD => match (true) {
                $gateways === null => self::SHUT,
                $gateways === [] => self::EMPTY,
                array_diff($gateways, $rehearsing) === [] => self::REHEARSES,
                default => self::WORKS,
            },
            self::TRANSFER => match ($transfers) {
                null => self::SHUT,
                [] => self::EMPTY,
                default => self::WORKS,
            },
            self::WALLET => (int) getWebConfig(name: 'wallet_status') === 1 && $this->currencies->hasAWallet() ? self::WORKS : self::SHUT,
        ];

        return [
            'market' => $market,
            'currency' => $currency,
            'ways' => $ways,
            'gateways' => $gateways ?? [],
            'transfers' => $transfers ?? [],
            'can_pay' => in_array(self::WORKS, [$ways[self::CASH], $ways[self::CARD], $ways[self::TRANSFER]], true),
        ];
    }

    private function isOpen(string $market, string $door): bool
    {
        return $this->doors->isOfferedIn(storefront: $market, method: $door);
    }
}
