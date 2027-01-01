<?php

namespace App\Services\Payments\Panel;

use App\Contracts\Repositories\PaymentAccountCheckRepositoryInterface;
use App\Enums\Payments\GatewayStanding;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\NameOfAGateway;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\GatewayRow;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\Data\PlaceInTheOrder;
use App\Services\Payments\Panel\Data\SettingsContent;

/** The gateways of the shop with what is known of each, for the list and for the head of a page. Nothing in it is a secret. */
final class GatewayOverview
{
    /** @var array<string, GatewayDescription>|null */
    private ?array $described = null;

    public function __construct(
        private readonly PaymentConnectors $gateways,
        private readonly AccountsInSight $accounts,
        private readonly MarketsOfTheShop $markets,
        private readonly OrderOfTheGateways $order,
        private readonly NewsOfTheGateways $news,
        private readonly PaymentAccountCheckRepositoryInterface $checks,
        private readonly PaymentSettings $settings,
    ) {
    }

    /**
     * @param array{search?: ?string, market?: ?string, currency?: ?string, state?: ?string} $asked
     * @return list<GatewayRow> the running ones first
     */
    public function rows(SettingsContent $content, array $asked = []): array
    {
        $accounts = $this->accounts->all(content: $content);
        $checks = $this->checks->lastOf(accountIds: array_keys($accounts));
        $rows = array_map(
            fn (GatewayDescription $gateway): GatewayRow => $this->rowOf(content: $content, gateway: $gateway, accounts: $accounts, checks: $checks),
            array_values($this->described()),
        );
        $rows = array_values(array_filter($rows, fn (GatewayRow $row): bool => $this->isAskedFor(row: $row, asked: $asked)));
        usort($rows, static fn (GatewayRow $one, GatewayRow $other): int => [array_search($one->state, GatewayRow::STATES, true), $one->name] <=> [array_search($other->state, GatewayRow::STATES, true), $other->name]);

        return $rows;
    }

    public function row(SettingsContent $content, GatewayDescription $gateway): GatewayRow
    {
        $accounts = $this->accounts->all(content: $content);

        return $this->rowOf(content: $content, gateway: $gateway, accounts: $accounts, checks: $this->checks->lastOf(accountIds: array_keys($accounts)));
    }

    public function describe(string $key): ?GatewayDescription
    {
        return $this->gateways->describe(key: $key);
    }

    /** @return list<string> the gateways the order of a market is about: those with an account there, those a rule there names, and the ways by hand */
    public function inMarket(SettingsContent $content, string $market): array
    {
        $accounts = $this->accounts->all(content: $content);
        $tied = [];
        foreach ($content->assignments as $row) {
            if ($row['market'] === $market && isset($accounts[$row['account']])) {
                $tied[] = $accounts[$row['account']]->gateway;
            }
        }
        $named = array_column(array_filter($content->offers, static fn (array $row): bool => $row['market'] === $market), 'gateway');
        $byHand = array_keys(array_filter($this->described(), $this->isByHand(...)));

        return array_values(array_unique([...$tied, ...$named, ...$byHand]));
    }

    /**
     * Gateways that are tied to a market in these settings and still run there as they did before, so nothing of it reaches a customer yet.
     *
     * @return list<array{gateway: string, market: string}>
     */
    public function waitToBeMoved(SettingsContent $content): array
    {
        $accounts = $this->accounts->all(content: $content);
        $markets = $this->markets->seen();
        $waiting = [];
        foreach ($content->assignments as $row) {
            $gateway = ($accounts[$row['account']] ?? null)?->gateway;
            if ($row['on'] && $gateway !== null && isset($markets[$row['market']]) && !$this->settings->governs(gateway: $gateway, market: $row['market'])) {
                $waiting["$gateway|{$row['market']}"] = ['gateway' => $gateway, 'market' => $row['market']];
            }
        }

        return array_values($waiting);
    }

    public static function nameOf(GatewayDescription $gateway): string
    {
        return NameOfAGateway::shown(key: $gateway->key);
    }

    /** @return array<string, GatewayDescription> */
    private function described(): array
    {
        return $this->described ??= $this->gateways->all();
    }

    private function rowOf(SettingsContent $content, GatewayDescription $gateway, array $accounts, array $checks): GatewayRow
    {
        $own = array_filter($accounts, static fn (AccountCard $account): bool => $account->gateway === $gateway->key);
        $seen = $this->markets->seen();
        $ties = array_filter($content->assignments, static fn (array $row): bool => isset($own[$row['account']], $seen[$row['market']]));
        $running = array_filter($ties, static fn (array $row): bool => $row['on'] && ($content->accounts[$row['account']]['on'] ?? false));
        $places = [];
        $isShown = false;

        foreach (array_unique(array_column($ties, 'market')) as $market) {
            $place = $this->placeIn(content: $content, gateway: $gateway->key, market: $market);
            $places[$market] = $place->position;
            $isShown = $isShown || ($place->isOn && in_array($market, array_column($running, 'market'), true) && $this->settings->governs(gateway: $gateway->key, market: $market));
        }

        foreach ($this->isByHand(gateway: $gateway) ? $seen : [] as $market => $card) {
            $place = $this->placeIn(content: $content, gateway: $gateway->key, market: $market);
            if ($place->isOn) {
                $places[$market] = $place->position;
            }
        }

        return new GatewayRow(
            gateway: $gateway,
            name: self::nameOf(gateway: $gateway),
            state: $this->stateOf(gateway: $gateway, isShown: $isShown),
            accounts: $own,
            places: $places,
            currencies: array_values(array_unique($this->isByHand(gateway: $gateway) ? array_map(static fn (MarketCard $market): string => $market->currency, array_intersect_key($seen, $places)) : array_column($ties, 'currency'))),
            checks: array_intersect_key($checks, $own),
            news: $this->news->of(gateway: $gateway->key, markets: PaymentPanelPermissionService::marketsHeld()),
        );
    }

    private function placeIn(SettingsContent $content, string $gateway, string $market): PlaceInTheOrder
    {
        return $this->order->read(content: $content, gateways: [$gateway], market: $market)[0];
    }

    private function stateOf(GatewayDescription $gateway, bool $isShown): string
    {
        return match (true) {
            $isShown => GatewayRow::RUNNING,
            $this->isGoverned(gateway: $gateway) => GatewayRow::STOPPED,
            $this->isByHand(gateway: $gateway) => GatewayRow::BY_HAND,
            $gateway->standing->mayStartAPayment() => GatewayRow::OLD_SETTINGS,
            default => GatewayRow::NOT_CONNECTED,
        };
    }

    private function isByHand(GatewayDescription $gateway): bool
    {
        return in_array($gateway->standing, [GatewayStanding::MANUAL, GatewayStanding::INTERNAL], true);
    }

    private function isGoverned(GatewayDescription $gateway): bool
    {
        return $gateway->standing->mayStartAPayment()
            && collect($this->markets->seen())->contains(fn (MarketCard $market): bool => $this->settings->governs(gateway: $gateway->key, market: $market->key));
    }

    private function isAskedFor(GatewayRow $row, array $asked): bool
    {
        $search = mb_strtolower(trim((string) ($asked['search'] ?? '')));
        $spoken = mb_strtolower(implode(' ', [
            $row->name, $row->gateway->key, ...$row->gateway->aliases,
            ...array_map(static fn (AccountCard $account): string => implode(' ', [$account->label, $account->companyName, $account->externalMerchant]), $row->accounts),
        ]));

        return ($search === '' || str_contains($spoken, $search))
            && (blank($asked['market'] ?? null) || array_key_exists($asked['market'], $row->places))
            && (blank($asked['currency'] ?? null) || in_array($asked['currency'], $row->currencies, true))
            && (blank($asked['state'] ?? null) || $row->state === $asked['state']);
    }
}
