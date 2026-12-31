<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Admin\OperationalCosts\CsvDownload;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Panel\OrderOfAList;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Commission\SecondPerson;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\PeopleCompared;
use App\Services\Profiles\Credit\PeopleComparedSheet;
use App\Services\Staff\StaffCountryScope;
use App\Utils\Helpers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The people of the shop beside each other for one time. While the shop has it off neither address is there. */
class ProfileCompareController extends Controller
{
    private const ON_A_PAGE = 25;

    public function __construct(private readonly PeopleCompared $compared, private readonly CommissionStage $stage, private readonly StaffCountryScope $countries)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        abort_unless($this->compared->isOn(), 404);

        return parent::callAction($method, $parameters);
    }

    public function index(Request $request): View
    {
        $days = CreditFigures::period(requestString('days'));
        $people = $this->people($days);
        $sorting = $this->orderOf($request, $people);
        $inOrder = $this->inOrder($people, $sorting);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('admin-views.profiles.compared', [
            'days' => $days,
            'sorting' => $sorting,
            'people' => (new LengthAwarePaginator($inOrder->forPage($page, self::ON_A_PAGE), $inOrder->count(), self::ON_A_PAGE, $page, ['path' => $request->url()]))->withQueryString(),
            'most' => max(1, (int) $people->max('orders')),
            'least' => $this->compared->least(),
            'withEarnings' => $this->mayReadEarnings(),
            'isTrial' => !$this->stage->isReal(),
        ]);
    }

    public function export(Request $request, CsvDownload $download, PeopleComparedSheet $sheet, AuditLogger $audit): StreamedResponse
    {
        $days = CreditFigures::period(requestString('days'));
        $people = $this->people($days);
        $audit->record(action: 'profile.people_compared_exported', context: ['days' => $days]);

        return $download->stream("people-$days-days.csv", $sheet->headings($people), $sheet->rows($this->inOrder($people, $this->orderOf($request, $people)), $this->compared->least()));
    }

    private function people(int $days): Collection
    {
        return $this->compared->of($days, $this->countriesOfTheReader(), $this->mayReadEarnings());
    }

    /** Amounts of several currencies are not put in order, and a figure too small to be told stands below every other. */
    private function orderOf(Request $request, Collection $people): OrderOfAList
    {
        return OrderOfAList::asked(request: $request, columns: [
            'name' => ['name', OrderOfAList::NAMES],
            'openings' => ['openings', OrderOfAList::FIGURES],
            'orders' => ['orders', OrderOfAList::FIGURES],
            'sales' => count(PeopleCompared::currencies($people, 'sales')) > 1 ? null : ['sales', OrderOfAList::FIGURES],
            'back' => ['back', OrderOfAList::FIGURES],
            'new' => ['new', OrderOfAList::FIGURES],
            'again' => ['again', OrderOfAList::FIGURES],
            'earned' => !$this->mayReadEarnings() || count(PeopleCompared::currencies($people, 'earned')) > 1 ? null : ['earned', OrderOfAList::FIGURES],
        ]);
    }

    private function inOrder(Collection $people, OrderOfAList $order): Collection
    {
        $told = static fn (string $what) => static fn (array $one): int => is_int($one[$what]) ? $one[$what] : -1;

        return $order->ofRead($people->sortByDesc('orders')->values(), [
            'openings' => $told('openings'), 'new' => $told('new'), 'again' => $told('again'),
            'sales' => static fn (array $one): float => array_sum($one['sales']),
            'earned' => static fn (array $one): float => array_sum($one['earned']),
        ]);
    }

    /** What people earn has a permission of its own, and comes from every country at once. */
    private function mayReadEarnings(): bool
    {
        return $this->stage->isOn() && $this->countriesOfTheReader() === null && Helpers::module_permission_check(SecondPerson::MODULE);
    }

    /** @return list<string>|null */
    private function countriesOfTheReader(): ?array
    {
        return $this->countries->enabled() ? $this->countries->countriesOf(auth('admin')->user()) : null;
    }
}
