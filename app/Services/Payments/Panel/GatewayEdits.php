<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\SettingsContent;

/** What each form of a gateway's page writes into the draft. A form answers only for the rows it was allowed to show, and the rest of the draft stays. */
final class GatewayEdits
{
    /** The till is served by the ways of a shop counter and is given to an account by hand. */
    private const CHANNELS_AT_FIRST = [PaymentChannel::WEB, PaymentChannel::ANDROID, PaymentChannel::IOS, PaymentChannel::PAY_LINK];

    public function __construct(
        private readonly AccountsInSight $accounts,
        private readonly MerchantAccounts $merchants,
        private readonly MarketsOfTheShop $markets,
        private readonly OrderOfTheGateways $order,
    ) {
    }

    /** @param array<string, array{on?: ?string, name_ar?: ?string, name_en?: ?string, environment?: ?string}> $rows by market, "*" for every one */
    public function namesAndRunning(SettingsContent $content, GatewayDescription $gateway, array $rows): SettingsContent
    {
        foreach (array_intersect_key($rows, $this->markets->seen() + [SettingsContent::EVERY => true]) as $market => $row) {
            $content = $content->with(section: SettingsContent::OFFERS, key: SettingsContent::offerKey(gateway: $gateway->key, market: (string) $market), row: [
                'on' => self::yesNoOrNothing($row['on'] ?? null),
                'name_ar' => $row['name_ar'] ?? null,
                'name_en' => $row['name_en'] ?? null,
                'environment' => $row['environment'] ?? null,
            ]);
        }

        return $content;
    }

    /** @param array<int, string> $on by account */
    public function accountsOnAndOff(SettingsContent $content, GatewayDescription $gateway, array $on): SettingsContent
    {
        foreach (array_intersect_key($this->ofTheGateway(content: $content, gateway: $gateway), $on) as $id => $account) {
            $content = $content->with(section: SettingsContent::ACCOUNTS, key: (string) $id, row: ['on' => $on[$id] === '1']);
        }

        return $content;
    }

    /**
     * Ties each account to the markets that were chosen for it and unties it from the others. A market that is chosen already keeps its conditions.
     *
     * @param array<int, list<string>> $chosen markets by account
     */
    public function markets(SettingsContent $content, GatewayDescription $gateway, array $chosen): SettingsContent
    {
        foreach (array_intersect_key($this->ofTheGateway(content: $content, gateway: $gateway), $chosen) as $id => $account) {
            foreach ($this->markets->seen() as $market) {
                $rows = array_filter($content->assignmentsOf(account: $id), static fn (array $row): bool => $row['market'] === $market->key);
                $isChosen = in_array($market->key, $chosen[$id], true);

                if ($isChosen && $rows === []) {
                    $content = $this->tied(content: $content, gateway: $gateway, account: $account, market: $market->key, currency: $market->currency);
                }
                foreach ($isChosen ? [] : array_keys($rows) as $key) {
                    $content = $content->with(section: SettingsContent::ASSIGNMENTS, key: $key, row: null);
                }
            }
        }

        return $content;
    }

    /** One more currency for an account in a market it serves. */
    public function anotherCurrency(SettingsContent $content, GatewayDescription $gateway, int $account, string $market, string $currency): SettingsContent
    {
        $card = $this->ofTheGateway(content: $content, gateway: $gateway)[$account] ?? null;

        return $card === null || $this->markets->find(market: $market) === null
            ? $content
            : $this->tied(content: $content, gateway: $gateway, account: $card, market: $market, currency: $currency);
    }

    /**
     * Limits, days, priority, channels, ways, countries and goods of the assignments a form showed. A field the form did not carry stays.
     *
     * @param array<string, array<string, mixed>> $rows by the key of the assignment
     */
    public function conditions(SettingsContent $content, GatewayDescription $gateway, array $rows): SettingsContent
    {
        foreach (array_intersect_key($rows, $this->assignmentsInSight(content: $content, gateway: $gateway)) as $key => $row) {
            if (array_key_exists('on', $row)) {
                $row['on'] = $row['on'] === '1';
            }
            $content = $content->with(section: SettingsContent::ASSIGNMENTS, key: $key, row: array_intersect_key($row, array_flip(['on', 'min', 'max', 'from', 'until', 'priority', 'channels', 'methods', 'countries', 'products', 'closed'])));
        }

        return $content;
    }

    /**
     * The switches of the ways a form showed. Nothing that was begun hears of it: an attempt keeps the way it was begun with.
     *
     * @param list<array<string, mixed>> $rows each naming its row in `of`
     */
    public function ways(SettingsContent $content, GatewayDescription $gateway, array $rows): SettingsContent
    {
        $ties = $this->assignmentsInSight(content: $content, gateway: $gateway);
        foreach ($rows as $row) {
            $way = $content->ways[$row['of']] ?? null;
            if ($way !== null && isset($ties[SettingsContent::assignmentOf(way: $way)])) {
                $content = ($row['gone'] ?? null) === '1'
                    ? $content->with(section: SettingsContent::WAYS, key: $row['of'], row: null)
                    : $content->with(section: SettingsContent::WAYS, key: $row['of'], row: self::switches(row: $row) + array_intersect_key($row, array_flip(['min', 'max', 'integration', 'hold_hours'])));
            }
        }

        return $content;
    }

    /**
     * One more way, bank, company that lends or plan, switched off. From its first row on an account opens only what has a row, so what it opened as a
     * whole is written out beside the first one and nothing closes unseen.
     */
    public function anotherWay(SettingsContent $content, GatewayDescription $gateway, string $of, PaymentMethodKind $kind, string $programme, string $plan): SettingsContent
    {
        $tie = $this->assignmentsInSight(content: $content, gateway: $gateway)[$of] ?? null;
        if ($tie === null) {
            return $content;
        }
        $rows = $content->waysOf(assignment: $of) === []
            ? array_fill_keys(array_map(
                static fn (string $open): string => SettingsContent::wayKey(assignment: $of, kind: $open),
                array_filter($tie['methods'], static fn (string $open): bool => !PaymentMethodKind::from($open)->asksForAProgramme()),
            ), ['pays' => true, 'shows' => true])
            : [];
        if ($programme !== '' && $kind->asksForAProgramme()) {
            $rows[SettingsContent::wayKey(assignment: $of, kind: $kind->value, programme: $programme)] = [];
        }
        $rows[SettingsContent::wayKey(assignment: $of, kind: $kind->value, programme: $programme, plan: $plan)] ??= [];
        foreach ($rows as $key => $row) {
            $content = isset($content->ways[$key]) ? $content : $content->with(section: SettingsContent::WAYS, key: $key, row: $row);
        }

        return $content;
    }

    /** @param array<string, ?int> $positions by market */
    public function placeInEachMarket(SettingsContent $content, GatewayDescription $gateway, array $positions): SettingsContent
    {
        foreach (array_intersect_key($positions, $this->markets->seen()) as $market => $position) {
            $place = $this->order->read(content: $content, gateways: [$gateway->key], market: $market)[0];
            $content = $this->order->write(
                content: $content,
                rows: [$gateway->key => ['position' => $position, 'on' => $place->own['on'] ?? null]],
                default: $place->isDefault ? $gateway->key : null,
                market: $market,
            );
        }

        return $content;
    }

    public function stoppedInMarket(SettingsContent $content, AccountCard $account, string $market): SettingsContent
    {
        foreach ($content->assignmentsOf(account: $account->id) as $key => $row) {
            $content = $row['market'] === $market ? $content->with(section: SettingsContent::ASSIGNMENTS, key: $key, row: ['on' => false]) : $content;
        }

        return $content;
    }

    public function stoppedEverywhere(SettingsContent $content, AccountCard $account): SettingsContent
    {
        return $content->with(section: SettingsContent::ACCOUNTS, key: (string) $account->id, row: ['on' => false]);
    }

    /** @return array<string, array<string, mixed>> */
    public function assignmentsInSight(SettingsContent $content, GatewayDescription $gateway): array
    {
        $accounts = $this->ofTheGateway(content: $content, gateway: $gateway);
        $markets = $this->markets->seen();

        return array_filter($content->assignments, static fn (array $row): bool => isset($accounts[$row['account']], $markets[$row['market']]));
    }

    /** What tying this account to a market would be, with the ways the gateway really carries out and this account can open. */
    public function tied(SettingsContent $content, GatewayDescription $gateway, AccountCard $account, string $market, string $currency): SettingsContent
    {
        $company = $this->markets->all()[$market]->companyId ?? $account->companyId;
        if ($company === null) {
            return $content;
        }
        $key = SettingsContent::assignmentKey(account: $account->id, market: $market, company: $company, currency: $currency);
        if (isset($content->assignments[$key])) {
            return $content;
        }
        $methods = array_column($gateway->methods, 'value');

        return $content->with(section: SettingsContent::ASSIGNMENTS, key: $key, row: [
            'on' => true,
            'channels' => array_column(self::CHANNELS_AT_FIRST, 'value'),
            'methods' => array_values(array_diff($methods, array_keys($this->merchants->whyNotOpen(id: $account->id, currency: $currency, methods: $methods)))),
        ]);
    }

    /** @return array<int, AccountCard> */
    private function ofTheGateway(SettingsContent $content, GatewayDescription $gateway): array
    {
        return array_filter($this->accounts->all(content: $content), static fn (AccountCard $account): bool => $account->gateway === $gateway->key && $account->isGoverned);
    }

    /** @param array<string, mixed> $row @return array<string, bool> */
    private static function switches(array $row): array
    {
        return array_map(static fn (string $answer): bool => $answer === '1', array_intersect_key($row, array_flip(['pays', 'shows', 'refunds'])));
    }

    private static function yesNoOrNothing(?string $answer): ?bool
    {
        return match ($answer) {
            '1' => true,
            '0' => false,
            default => null,
        };
    }
}
