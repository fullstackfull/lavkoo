<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\CarrierCashMovement;
use App\Models\CarrierMoneyLine;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Fulfillment\Depots\DeskOfThePage;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Odoo\Channels\ChannelMoney;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/** What a carrier charged, gave back and paid over, beside the parcels and the bank of the shop. It compares and writes down; it pays nobody. */
class CarrierMoneyController extends CarrierDeskController
{
    private const A_PAGE = 50;

    private const MOST_DAYS = 92;

    public function __construct(private readonly MoneyOfACarrier $money, private readonly CashPaidOver $cash, private readonly ChannelMoney $bank)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $here = DeskOfThePage::in($request);
        [$from, $until] = $this->days($request);
        $parcels = $this->money->byParcel($here->provider(), $here->accountKey(), $from, $until);
        $asked = LengthAwarePaginator::resolveCurrentPage();
        $movements = CarrierCashMovement::query()->ofAccount($here->provider(), $here->accountKey())->orderByDesc('happened_at')->orderByDesc('id')->limit(self::A_PAGE)->get();

        return view('admin-views.fulfillment.desk.money', [
            'here' => $here,
            'desk' => $here->desk,
            'from' => $from,
            'until' => $until,
            'parcels' => new LengthAwarePaginator($parcels->forPage($asked, self::A_PAGE), $parcels->count(), self::A_PAGE, $asked, ['path' => $request->url(), 'query' => $request->query()]),
            'topUps' => CarrierMoneyLine::query()->ofAccount($here->provider(), $here->accountKey())->where('kind', CarrierMoneyLine::TOP_UP)->whereBetween('happened_at', [$from, $until])->sum('amount'),
            'movements' => $movements->map(fn (CarrierCashMovement $movement): array => [
                'is' => $movement, 'due' => $this->cash->due($movement), 'difference' => $this->cash->difference($movement), 'isOpen' => $this->cash->isOpen($movement),
            ]),
            'readsTheBank' => $this->bank->readsTheBank(),
            'stillHeld' => $this->cash->stillHeld($here->provider(), $here->accountKey(), $here->desk->money_currency),
        ]);
    }

    public function read(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        [$from, $until] = $this->days($request);

        return $this->done(function () use ($here, $from, $until): string {
            $counts = $this->money->read($here->provider(), $here->accountKey(), $from, $until);

            return sideBySide([translate('the_money_lines_were_read') . ': ' . number_format($counts['told']), translate('without_a_parcel') . ': ' . number_format($counts['without_a_parcel'])]);
        });
    }

    public function expected(Request $request): RedirectResponse
    {
        $here = DeskOfThePage::in($request);
        $parcel = ProviderFulfillment::query()->where('provider', $here->provider())->where('reference', $request->validate(['parcel' => ['required', 'string', 'max:40']])['parcel'])->firstOrFail();
        abort_if(CarrierDesks::accountKeyOf($parcel) !== $here->accountKey(), 404);

        return $this->done(fn (): string => translate('the_money_lines_were_read') . ': ' . number_format($this->money->readExpected($parcel)));
    }

    public function bank(Request $request, string $carrier, int $movement): RedirectResponse
    {
        $held = $this->movementOf($request, $movement);
        $said = $request->validate(['reference' => ['required', 'string', 'max:120'], 'amount' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999'], 'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']]);

        return $this->done(function () use ($held, $said): string {
            $this->cash->writeBankLine($held, $said['reference'], (string) $said['amount'], $said['day'], by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    public function close(Request $request, string $carrier, int $movement): RedirectResponse
    {
        $held = $this->movementOf($request, $movement);
        $proof = $request->validate(['proof' => ['required', 'string', 'max:500']])['proof'];

        return $this->done(function () use ($held, $proof): string {
            $this->cash->closeDifference($held, $proof, by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    private function movementOf(Request $request, int $movement): CarrierCashMovement
    {
        $here = DeskOfThePage::in($request);

        return CarrierCashMovement::query()->ofAccount($here->provider(), $here->accountKey())->findOrFail($movement);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} the month until today where none are asked for, and never more than a quarter */
    private function days(Request $request): array
    {
        $said = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d']]);
        $until = CarbonImmutable::parse($said['until'] ?? 'today')->endOfDay();
        $from = CarbonImmutable::parse($said['from'] ?? $until->subDays(30))->startOfDay();

        return [$from->max($until->subDays(self::MOST_DAYS)->startOfDay())->min($until->startOfDay()), $until];
    }
}
