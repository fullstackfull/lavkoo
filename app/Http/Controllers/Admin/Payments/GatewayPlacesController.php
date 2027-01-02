<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Http\Requests\Admin\Payments\PlacesRequest;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\CopyOfAMarket;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\OrderOfTheGateways;
use App\Services\Payments\Panel\OrderOfTheWays;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The order of the ways to pay in one market, and carrying it over to another. */
class GatewayPlacesController extends PaymentPanelController
{
    public function __construct(
        SettingsDesk $desk,
        MarketsOfTheShop $markets,
        WordsOfAChange $words,
        private readonly GatewayOverview $overview,
        private readonly OrderOfTheGateways $order,
        private readonly OrderOfTheWays $ways,
        private readonly CopyOfAMarket $copy,
        private readonly PaymentSettings $settings,
    ) {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function index(Request $request): View
    {
        $asked = $request->validate(['market' => ['nullable', 'string', 'max:16'], 'currency' => ['nullable', 'string', 'size:3'], 'channel' => ['nullable', Rule::enum(PaymentChannel::class)]]);
        $draft = $this->desk->draft();
        $market = (isset($asked['market']) ? $this->markets->find(market: $asked['market']) : $this->markets->chosen(market: null)) ?? abort(404);
        $gateways = $this->overview->inMarket(content: $draft->content, market: $market->key);

        return $this->page(view: 'places', draft: $draft, data: [
            'market' => $market,
            'currency' => $asked['currency'] ?? null,
            'channel' => $asked['channel'] ?? null,
            'places' => $this->order->read(
                content: $draft->content,
                gateways: $gateways,
                market: $market->key,
                currency: $asked['currency'] ?? null,
                channel: $asked['channel'] ?? null,
            ),
            'counts' => collect($gateways)->mapWithKeys(fn (string $gateway): array => [$gateway => $this->settings->governs(gateway: $gateway, market: $market->key)])->all(),
            'ways' => isset($asked['currency']) || isset($asked['channel']) ? [] : $this->ways->read(content: $draft->content, market: $market->key),
            'overview' => $this->overview,
            'words' => $this->words,
        ]);
    }

    public function save(PlacesRequest $request): RedirectResponse
    {
        $market = $this->markets->find(market: $request->validated('market')) ?? abort(404);

        if ($request->has('ways')) {
            return $this->kept(edit: fn (SettingsContent $content): SettingsContent => $this->ways->write(
                content: $content,
                market: $market->key,
                positions: $request->positions(),
                priorities: $request->priorities(),
            ));
        }

        return $this->kept(edit: fn (SettingsContent $content): SettingsContent => $this->order->write(
            content: $content,
            rows: array_intersect_key($request->rows(), array_flip($this->overview->inMarket(content: $content, market: $market->key))),
            default: $request->validated('default'),
            market: $market->key,
            currency: $request->validated('currency'),
            channel: $request->validated('channel'),
        ));
    }

    /** What the other market would look like. Nothing is written by looking. */
    public function copying(Request $request): View
    {
        $asked = $request->validate(['from' => ['nullable', 'string', 'max:16'], 'to' => ['nullable', 'string', 'max:16', 'different:from']]);
        $draft = $this->desk->draft();
        [$from, $to] = [$this->markets->find(market: $asked['from'] ?? null), $this->markets->find(market: $asked['to'] ?? null)];

        return $this->page(view: 'copy', draft: $draft, data: ['from' => $from, 'to' => $to, 'overview' => $this->overview] + ($from === null || $to === null ? [] : $this->beforeAndAfter(content: $draft->content, from: $from, to: $to)));
    }

    public function copy(Request $request): RedirectResponse
    {
        $asked = $request->validate(['from' => ['required', 'string', 'max:16'], 'to' => ['required', 'string', 'max:16', 'different:from']]);
        $from = $this->markets->find(market: $asked['from']) ?? abort(404);
        $to = $this->markets->find(market: $asked['to']) ?? abort(404);

        return $this->kept(edit: fn (SettingsContent $content): SettingsContent => $this->copy->made(content: $content, from: $from->key, to: $to->key));
    }

    /** @return array<string, mixed> */
    private function beforeAndAfter(SettingsContent $content, MarketCard $from, MarketCard $to): array
    {
        $made = $this->copy->made(content: $content, from: $from->key, to: $to->key);
        $withAnAccount = array_column(array_filter($this->overview->rows(content: $made), static fn ($row): bool => array_key_exists($to->key, $row->places)), 'gateway');

        return [
            'before' => $this->order->read(content: $content, gateways: $this->overview->inMarket(content: $content, market: $to->key), market: $to->key),
            'after' => $this->order->read(content: $made, gateways: $this->overview->inMarket(content: $made, market: $to->key), market: $to->key),
            'withAnAccount' => array_column($withAnAccount, 'key'),
        ];
    }
}
