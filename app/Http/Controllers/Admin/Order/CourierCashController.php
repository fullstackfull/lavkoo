<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Http\Requests\Admin\CourierStatementRequest;
use App\Models\CourierCashStatement;
use App\Services\CourierCash\CashOfCouriers;
use App\Services\CourierCash\CourierStatements;
use App\Services\CourierCash\StateOfALine;
use App\Services\CourierCash\StatementNotTaken;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** The cash couriers of other companies took at the doors, beside the sheets they send of it. It compares and writes down; it pays nobody. */
class CourierCashController extends Controller
{
    private const A_PAGE = 50;

    private const SHEETS_SHOWN = 24;

    public function __construct(private readonly CashOfCouriers $cash, private readonly CourierStatements $statements)
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function index(): View
    {
        abort_unless($this->cash->isOn(), 404);
        $couriers = array_map(
            fn (string $courier, string $name): array => ['key' => $courier, 'name' => $name, 'owed' => $this->cash->owedBy($courier)],
            array_keys($couriers = $this->cash->couriers()),
            $couriers,
        );

        return view('admin-views.courier-cash.index', ['couriers' => $couriers, 'since' => $this->cash->since()]);
    }

    public function countFrom(Request $request): RedirectResponse
    {
        abort_unless($this->cash->isOn(), 404);
        $this->cash->countFrom($request->validate(['since' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']])['since'] ?? null);
        ToastMagic::success(translate('it_counts_from_that_day_now'));

        return back();
    }

    public function courier(Request $request): View
    {
        abort_unless($this->cash->isOn(), 404);
        $courier = (string) $request->query('courier');
        abort_unless(array_key_exists($courier, $this->cash->couriers()), 404);
        $isShort = $request->query('show') === StateOfALine::Short->value;
        $orders = $this->cash->open(courier: $courier, isNamed: $isShort)->orderBy('orders.id')->paginate(self::A_PAGE)->withQueryString();
        $sheets = CourierCashStatement::query()->where('courier', $courier)->withCount('lines')->withSum('lines', 'collected')->withSum('lines', 'fee')
            ->latest('id')->limit(self::SHEETS_SHOWN)->get();

        return view('admin-views.courier-cash.courier', [
            'courier' => $courier,
            'name' => $this->cash->nameOf($courier),
            'owed' => $this->cash->owedBy($courier),
            'isKeptAtTheDesk' => $this->cash->isKeptAtTheDesk($courier),
            'isShort' => $isShort,
            'orders' => $orders,
            'cash' => $this->cash->of(orders: $orders->getCollection(), courier: $courier),
            'sheets' => $sheets,
        ]);
    }

    public function take(CourierStatementRequest $request): RedirectResponse
    {
        abort_unless($this->cash->isOn(), 404);
        try {
            $sheet = $this->statements->take(courier: $request['courier'], told: $request->validated(), file: $request->file('sheet')->getRealPath(), by: auth('admin')->id());
        } catch (StatementNotTaken $refusal) {
            return back()->withInput()->withErrors(['sheet' => $refusal->getMessage()]);
        }

        return redirect()->route('admin.orders.courier-cash.sheet', $sheet->id);
    }

    public function sheet(Request $request, string $statement): View
    {
        abort_unless($this->cash->isOn(), 404);
        $statement = CourierCashStatement::query()->findOrFail($statement);
        $lines = $statement->lines()->orderBy('line')->get();
        $states = $this->statements->statesOf(courier: $statement->courier, lines: $lines);
        $only = StateOfALine::tryFrom((string) $request->query('show'));
        $shown = $only === null ? $lines : $lines->filter(static fn ($line): bool => $states[$line->id]['state'] === $only)->values();

        return view('admin-views.courier-cash.sheet', [
            'sheet' => $statement,
            'name' => $this->cash->nameOf($statement->courier),
            'counts' => collect($states)->countBy(static fn (array $of): string => $of['state']->value),
            'only' => $only,
            'lines' => $this->pageOf(lines: $shown, request: $request),
            'states' => $states,
            'collected' => $this->statements->sumOf($lines, 'collected'),
            'fees' => $this->statements->sumOf($lines, 'fee'),
        ]);
    }

    public function takeBack(string $statement): RedirectResponse
    {
        abort_unless($this->cash->isOn(), 404);
        $statement = CourierCashStatement::query()->findOrFail($statement);
        $this->statements->takeBack($statement)
            ? ToastMagic::success(translate('this_sheet_counts_no_more'))
            : ToastMagic::warning(translate('this_sheet_was_taken_back_already'));

        return redirect()->route('admin.orders.courier-cash.courier', ['courier' => $statement->courier]);
    }

    public function writeByHand(Request $request): RedirectResponse
    {
        abort_unless($this->cash->isOn(), 404);
        $told = $request->validate([
            'courier' => ['required', 'string', Rule::in(array_keys($this->cash->couriers()))],
            'order' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999999999'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->statements->writeByHand(courier: $told['courier'], orderId: (int) $told['order'], amount: (string) $told['amount'], note: $told['note'], by: auth('admin')->id());
            ToastMagic::success(translate('it_is_written_down'));
        } catch (StatementNotTaken $refusal) {
            ToastMagic::warning($refusal->getMessage());
        }

        return back();
    }

    private function pageOf(Collection $lines, Request $request): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator($lines->forPage($page, self::A_PAGE), $lines->count(), self::A_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }
}
