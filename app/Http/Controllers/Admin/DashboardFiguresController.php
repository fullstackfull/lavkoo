<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Http\Requests\Admin\Dashboard\DashboardPeriodRequest;
use App\Http\Requests\Admin\Dashboard\SalesGoalRequest;
use App\Services\Dashboard\GoodsFigures;
use App\Services\Dashboard\SalesFigures;
use App\Services\Dashboard\SalesGoals;
use App\Services\Staff\StaffCountryScope;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** The figures the dashboard counts up and draws after it has opened. What the platform earned is answered by the report that knows it, {@see ReportController::earningFigures()}. */
class DashboardFiguresController extends Controller
{
    public function __construct(
        private readonly SalesFigures      $sales,
        private readonly GoodsFigures      $goods,
        private readonly SalesGoals        $goals,
        private readonly StaffCountryScope $staffScope,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function sales(DashboardPeriodRequest $request): JsonResponse
    {
        $period = $request->period();

        return response()->json([
            'period' => $period->described(),
            ...$this->sales->of(period: $period),
            'stages' => $this->stages(stages: $this->sales->namedStagesOf(period: $period)),
            'hours' => $this->sales->habitOf(period: $period),
            'sources' => $this->sources(orders: $this->sales->sourcesOf(period: $period)),
            'goals' => $this->goals->progress(market: $period->market),
        ]);
    }

    public function goods(DashboardPeriodRequest $request): JsonResponse
    {
        $period = $request->period();
        // An employee bound to some markets is given no sum that was made for another: who reads is told by the countries they are held to and by those their orders are read of.
        $goods = $this->goods->keptFor(readers: [
            $this->staffScope->boundCountries(),
            $this->staffScope->narrowedCountries(subject: StaffCountryScope::SUBJECT_ORDERS),
            $this->staffScope->narrowedCountries(subject: StaffCountryScope::SUBJECT_ORDER_LINES),
        ]);
        $answer = [
            'period' => $period->described(),
            'products' => $goods->bestProducts(period: $period),
            ...$goods->bestCategories(period: $period),
            'stock' => null,
        ];

        if (Helpers::module_permission_check(mod_name: 'catalog')) {
            $this->staffScope->readFor(request: $request, admin: auth('admin')->user(), module: 'catalog');
            $answer['stock'] = $this->goods->stock(market: $period->market);
        }

        return response()->json($answer);
    }

    public function setGoal(SalesGoalRequest $request): JsonResponse
    {
        $this->goals->set(market: $request->validated('storefront'), goal: $request->validated('goal'));

        return response()->json([
            'message' => translate('the_goal_of_the_month_is_saved'),
            'goals' => $this->goals->progress(market: null),
        ]);
    }

    /**
     * @param list<array{key: string, label: string, orders: int}> $stages
     * @return list<array{key: string, label: string, orders: int, href: ?string}>
     */
    private function stages(array $stages): array
    {
        $mayOpenOrders = Helpers::module_permission_check(mod_name: 'orders');

        return array_map(static fn (array $stage): array => [...$stage, 'href' => $mayOpenOrders ? route('admin.orders.list', [$stage['key']]) : null], $stages);
    }

    /**
     * @param array<string, int> $orders
     * @return list<array{key: string, label: string, orders: int}>
     */
    private function sources(array $orders): array
    {
        return array_map(static fn (string $source, int $placed): array => [
            'key' => $source,
            'label' => match ($source) {
                SalesFigures::FROM_THE_STOREFRONT => translate('website_and_app'),
                SalesFigures::FROM_THE_TILL => translate('point_of_sale'),
                default => Str::headline($source),
            },
            'orders' => $placed,
        ], array_keys($orders), $orders);
    }
}
