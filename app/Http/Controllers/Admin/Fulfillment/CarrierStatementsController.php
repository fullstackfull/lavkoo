<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStatement;
use App\Models\CarrierStatementLine;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\DeskOfThePage;
use App\Services\Fulfillment\Statements\CashOfParcels;
use App\Services\Fulfillment\Statements\SheetOfACarrier;
use App\Services\Fulfillment\Statements\StatementsOfACarrier;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The files a shipping company settles by: looked at first, then taken, and taken back where they were wrong. */
class CarrierStatementsController extends CarrierDeskController
{
    private const A_PAGE = 50;

    private const MOST_KILOBYTES = 5120;

    public function __construct(private readonly StatementsOfACarrier $statements, private readonly CashOfParcels $cash)
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $here = $this->here($request);

        return view('admin-views.fulfillment.desk.statements', [
            'here' => $here,
            'desk' => $here->desk,
            'statements' => CarrierStatement::query()->ofAccount($here->provider(), $here->accountKey())->withCount('lines')->latest('id')->paginate(self::A_PAGE),
            'columns' => SheetOfACarrier::columns(),
        ]);
    }

    public function bring(Request $request): RedirectResponse
    {
        $here = $this->here($request);
        $said = $request->validate(['sheet' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:' . self::MOST_KILOBYTES], 'day_first' => ['nullable', 'boolean'], 'fees_are_kept' => ['boolean']]);
        $statement = null;
        $answer = $this->done(function () use ($here, $request, $said, &$statement): ?string {
            $statement = $this->statements->preview(
                $here->provider(), $here->accountKey(), $said['sheet']->getRealPath(), $said['sheet']->getClientOriginalName(),
                isDayFirst: $request->filled('day_first') ? $request->boolean('day_first') : null, feesAreKept: $request->boolean('fees_are_kept'), by: auth('admin')->id(),
            );

            return null;
        });

        return $statement === null ? $answer : redirect($here->url('statements.show', ['statement' => $statement->id]));
    }

    public function show(Request $request, string $carrier, int $statement): View
    {
        $here = $this->here($request);
        $held = $this->statementOf($request, $statement);
        $lines = $held->lines()->with('parcel')->orderBy('row_number')->orderBy('id')->paginate(self::A_PAGE);
        $parcels = $lines->getCollection()->pluck('parcel')->filter()->unique('id')->values();

        return view('admin-views.fulfillment.desk.statement', [
            'here' => $here,
            'desk' => $here->desk,
            'statement' => $held,
            'lines' => $lines,
            'sums' => self::sumsOf($held->lines()->whereIn('state', [CarrierStatementLine::WAITS, CarrierStatementLine::COUNTED])->get()),
            'setAside' => $held->lines()->whereIn('state', [CarrierStatementLine::REPEATED, CarrierStatementLine::A_TOTAL, CarrierStatementLine::NAMELESS])->count(),
            'withoutAParcel' => $held->lines()->whereNull('provider_fulfillment_id')->where('state', '!=', CarrierStatementLine::A_TOTAL)->count(),
            'parcels' => $parcels,
            'facts' => $this->cash->of($parcels),
        ]);
    }

    public function take(Request $request, string $carrier, int $statement): RedirectResponse
    {
        $held = $this->statementOf($request, $statement);

        return $this->done(function () use ($held): string {
            $this->statements->take($held, by: auth('admin')->id());

            return translate('the_statement_counts_now');
        });
    }

    public function takeBack(Request $request, string $carrier, int $statement): RedirectResponse
    {
        $held = $this->statementOf($request, $statement);
        $because = $request->validate(['because' => ['required', 'string', 'max:500']])['because'];

        return $this->done(function () use ($held, $because): string {
            $this->statements->takeBack($held, $because, by: auth('admin')->id());

            return translate('the_statement_was_taken_back');
        });
    }

    public function throwAway(Request $request, string $carrier, int $statement): RedirectResponse
    {
        $here = $this->here($request);
        $held = $this->statementOf($request, $statement);
        $this->done(function () use ($held): string {
            $this->statements->throwAway($held);

            return translate('action_done');
        });

        return redirect($here->url('statements'));
    }

    public function close(Request $request, string $carrier, int $parcel): RedirectResponse
    {
        $here = $this->here($request);
        $held = ProviderFulfillment::query()->where('provider', $here->provider())->findOrFail($parcel);
        abort_if(CarrierDesks::accountKeyOf($held) !== $here->accountKey(), 404);
        $proof = $request->validate(['proof' => ['required', 'string', 'max:500']])['proof'];

        return $this->done(function () use ($held, $proof): string {
            $this->cash->closeDifference($held, $proof, by: auth('admin')->id());

            return translate('it_is_written_down');
        });
    }

    private function here(Request $request): DeskOfThePage
    {
        $here = DeskOfThePage::in($request);
        abort_unless($here->desk->takes_statements, 404);

        return $here;
    }

    private function statementOf(Request $request, int $statement): CarrierStatement
    {
        $here = $this->here($request);

        return CarrierStatement::query()->ofAccount($here->provider(), $here->accountKey())->findOrFail($statement);
    }

    /** @return Collection<int, array{kind: string, component: ?string, currency: string, sum: Money}> */
    private static function sumsOf(Collection $lines): Collection
    {
        return $lines->groupBy(static fn (CarrierStatementLine $line): string => implode('|', [$line->kind, $line->component, $line->currency]))
            ->map(static fn (Collection $same): array => ['kind' => $same[0]->kind, 'component' => $same[0]->component, 'currency' => $same[0]->currency, 'sum' => Money::sum($same->pluck('amount')->all())])
            ->sortBy(static fn (array $sum): int => (int) array_search($sum['kind'], [CarrierMoneyLine::CASH, CarrierMoneyLine::CHARGE, CarrierMoneyLine::REFUND, CarrierMoneyLine::TAX, CarrierStatementLine::NET], true))->values();
    }
}
