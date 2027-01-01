<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Models\Category;
use App\Models\PaymentCollectionMandate;
use App\Services\Payments\Engine\Data\AccountInAShop;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\DraftOnTheDesk;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\Data\PlaceInTheOrder;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\Data\SettingsRefusal;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;

/** What each section of a gateway's page is made of. Only the open one is worked out. */
final class PageOfAGateway
{
    private const VERSIONS_LOOKED_AT = 8;

    public function __construct(
        private readonly SettingsDesk $desk,
        private readonly AccountsInSight $accounts,
        private readonly MarketsOfTheShop $markets,
        private readonly GatewayOverview $overview,
        private readonly GatewayEdits $edits,
        private readonly OrderOfTheGateways $order,
        private readonly SettingsHistory $history,
        private readonly PapersOfAnAccount $papers,
        private readonly PaymentSettings $settings,
        private readonly MerchantAccounts $merchants,
        private readonly SettlementsInSight $settlements,
    ) {
    }

    /** @return list<string> the sections this reader has, a way by hand has no account and none of what an account brings */
    public function sections(GatewayDescription $gateway): array
    {
        $hasAccounts = !in_array($gateway->standing, [GatewayStanding::MANUAL, GatewayStanding::INTERNAL], true) && May::seesAccounts();

        return ['running', ...($hasAccounts ? ['accounts', 'markets', 'currencies', 'channels', ...(count($gateway->methods) > 1 ? ['ways'] : [])] : []), 'order', ...($hasAccounts ? ['accounting'] : []), 'review'];
    }

    /** @return array<string, mixed> */
    public function of(string $section, GatewayDescription $gateway, DraftOnTheDesk $draft): array
    {
        $content = $draft->content;

        return match ($section) {
            'running' => ['mayWriteAll' => May::canIn(permission: May::ORDER_AND_SWITCH, markets: null), 'moved' => $this->movedIn(gateway: $gateway)],
            'accounts' => $this->accountsSection(gateway: $gateway, content: $content),
            'markets' => $this->marketsSection(gateway: $gateway, content: $content),
            'currencies', 'channels', 'accounting' => [
                'accounts' => $this->accountsOf(gateway: $gateway, content: $content),
                'assignments' => $this->edits->assignmentsInSight(content: $content, gateway: $gateway),
                'refusals' => $this->refusalsOf(gateway: $gateway, content: $content),
                'seesSettlements' => $section === 'accounting' && $this->settlements->isOpen(),
                'whyNotOpen' => $section === 'channels' ? $this->whyNotOpen(gateway: $gateway, content: $content) : [],
                'categories' => $section === 'currencies' ? $this->mainCategories() : [],
            ],
            'ways' => [
                'accounts' => $this->accountsOf(gateway: $gateway, content: $content),
                'assignments' => $assignments = $this->edits->assignmentsInSight(content: $content, gateway: $gateway),
                'ways' => array_map(static fn (string $tie): array => self::eachUnderItsOwn(ways: $content->waysOf(assignment: $tie)), array_combine(array_keys($assignments), array_keys($assignments))),
                'refusals' => $this->refusalsOf(gateway: $gateway, content: $content),
            ],
            'order' => ['orders' => $this->ordersOf(gateway: $gateway, content: $content)],
            'review' => [
                'accounts' => $this->accountsOf(gateway: $gateway, content: $content),
                'assignments' => $this->edits->assignmentsInSight(content: $content, gateway: $gateway),
                'refusals' => $this->refusalsOf(gateway: $gateway, content: $content),
                'changes' => $this->history->changesOf(gateway: $gateway->key, versions: self::VERSIONS_LOOKED_AT),
            ],
        };
    }

    /** @return array<string, bool> by market: whether it runs on the new settings there. Nothing for a gateway that has no old ones or cannot leave them. */
    private function movedIn(GatewayDescription $gateway): array
    {
        $hasOldSettings = isset(PaymentGatewayCatalog::startRoutes()[$gateway->key]) && $gateway->can(PaymentCapability::SEVERAL_ACCOUNTS);

        return $hasOldSettings && May::seesAccounts()
            ? array_map(fn (MarketCard $market): bool => $this->settings->governs(gateway: $gateway->key, market: $market->key), $this->markets->seen())
            : [];
    }

    /** @return array<string, mixed> */
    private function marketsSection(GatewayDescription $gateway, SettingsContent $content): array
    {
        $accounts = $this->accountsOf(gateway: $gateway, content: $content);
        $papers = $this->papers->neededBy(accounts: $accounts, markets: $this->markets->seen(), content: $content);

        return [
            'accounts' => $accounts,
            'chosen' => $this->chosenMarkets(gateway: $gateway, content: $content),
            'papers' => $papers,
            'mayApprove' => collect($papers)->flatMap(static fn (array $one): array => array_map(static fn (PaymentCollectionMandate $paper): array => [...$one, 'paper' => $paper], $one['papers']))
                ->mapWithKeys(fn (array $one): array => [
                    $one['paper']->id => $this->papers->mayApprove(paper: $one['paper'], account: $one['account'], content: $content, adminId: auth('admin')->id()),
                ])->all(),
            'mayDecide' => collect($papers)->mapWithKeys(fn (array $one): array => [
                $one['account']->id . $one['market']->key => $this->papers->mayDecide(account: $one['account'], market: $one['market']->key, content: $content),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function accountsSection(GatewayDescription $gateway, SettingsContent $content): array
    {
        $accounts = $this->accountsOf(gateway: $gateway, content: $content);

        return [
            'accounts' => $accounts,
            'served' => array_map(static fn (AccountCard $account): array => $content->marketsOf(account: $account->id), $accounts),
            'standing' => array_map(fn (AccountCard $account): array => $this->standingOf(account: $account), $accounts),
            'feltIn' => array_map(fn (AccountCard $account): array => $this->accounts->feltIn(account: $account, content: $content), $accounts),
            'mayWriteKeys' => array_map(fn (AccountCard $account): bool => $this->accounts->mayWriteTheKeysOf(account: $account, content: $content), $accounts),
            'mayConfirm' => array_map(fn (AccountCard $account): bool => May::canIn(permission: May::APPROVE_LINKS, markets: $this->accounts->feltIn(account: $account, content: $content) ?: null), $accounts),
            'mayOpen' => May::can(permission: May::CHANGE_KEYS) && $gateway->fields !== [],
        ];
    }

    /** @return array<int, string> */
    private function mainCategories(): array
    {
        return Category::query()->where('position', 0)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return list<AccountInAShop> in the markets of the reader */
    private function standingOf(AccountCard $account): array
    {
        $seen = $this->markets->seen();

        return array_values(array_filter($this->merchants->standing(id: $account->id), static fn (AccountInAShop $one): bool => $one->market === null || isset($seen[$one->market])));
    }

    /**
     * For each account every market of the reader: whether it is chosen, and what would stand in its way.
     *
     * @return array<int, array<string, array{isChosen: bool, isOn: bool, refusal: ?SettingsRefusal}>>
     */
    private function chosenMarkets(GatewayDescription $gateway, SettingsContent $content): array
    {
        $chosen = [];
        foreach ($this->accountsOf(gateway: $gateway, content: $content) as $id => $account) {
            foreach ($this->markets->seen() as $key => $market) {
                $isChosen = in_array($key, $content->marketsOf(account: $id, alsoStopped: true), true);
                $tied = $isChosen ? $content : $this->edits->tied(content: $content, gateway: $gateway, account: $account, market: $key, currency: $market->currency);
                $rows = array_filter($tied->assignmentsOf(account: $id), static fn (array $row): bool => $row['market'] === $key);
                $chosen[$id][$key] = [
                    'isChosen' => $isChosen,
                    'isOn' => array_filter(array_column($rows, 'on')) !== [],
                    'refusal' => array_values(array_filter($this->desk->refusalsOf(content: $tied), static fn (SettingsRefusal $refusal): bool => isset($rows[$refusal->key])))[0] ?? null,
                ];
            }
        }

        return $chosen;
    }

    /** @return array<string, list<PlaceInTheOrder>> the whole order of each market this gateway is in, so its place is seen among the others */
    private function ordersOf(GatewayDescription $gateway, SettingsContent $content): array
    {
        $orders = [];
        foreach ($this->markets->seen() as $key => $market) {
            $gateways = $this->overview->inMarket(content: $content, market: $key);
            if (in_array($gateway->key, $gateways, true)) {
                $orders[$key] = $this->order->read(content: $content, gateways: $gateways, market: $key);
            }
        }

        return $orders;
    }

    /** @return array<string, array<string, string>> by the key of the assignment: the ways its account cannot open, and why */
    private function whyNotOpen(GatewayDescription $gateway, SettingsContent $content): array
    {
        return array_map(
            fn (array $tie): array => $this->merchants->whyNotOpen(id: $tie['account'], currency: $tie['currency'], methods: array_column($gateway->methods, 'value')),
            $this->edits->assignmentsInSight(content: $content, gateway: $gateway),
        );
    }

    /** @return array<string, SettingsRefusal> by the key of the assignment or of the way */
    private function refusalsOf(GatewayDescription $gateway, SettingsContent $content): array
    {
        $own = $this->edits->assignmentsInSight(content: $content, gateway: $gateway);

        return collect($this->desk->refusalsOf(content: $content))->filter(static fn (SettingsRefusal $refusal): bool => isset($own[$refusal->key]) || isset($own[self::assignmentOf(key: $refusal->key)]))->keyBy('key')->all();
    }

    /** A bank under its way and a plan under its bank. @param array<string, array<string, mixed>> $ways @return array<string, array<string, mixed>> */
    private static function eachUnderItsOwn(array $ways): array
    {
        uasort($ways, static fn (array $one, array $other): int => [$one['kind'], $one['programme'], $one['plan']] <=> [$other['kind'], $other['programme'], $other['plan']]);

        return $ways;
    }

    /** The first four words of the key of a way name its assignment. */
    private static function assignmentOf(string $key): string
    {
        return implode('|', array_slice(explode('|', $key), 0, 4));
    }

    /** @return array<int, AccountCard> */
    private function accountsOf(GatewayDescription $gateway, SettingsContent $content): array
    {
        return array_filter($this->accounts->all(content: $content), static fn (AccountCard $account): bool => $account->gateway === $gateway->key);
    }
}
