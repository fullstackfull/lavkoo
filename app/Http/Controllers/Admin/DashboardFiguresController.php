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
use Carbon\Carbon;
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
        $habit = $period->longEnoughForAHabit();

        return response()->json([
            'period' => $period->described(),
            ...$this->sales->of(period: $period),
            'stages' => $this->stages(orders: $this->sales->stagesOf(period: $period)),
            'hours' => ['orders' => $this->sales->hoursOf(period: $habit), 'days' => self::weekdays(), 'words' => $habit->inWords()],
            'sources' => $this->sources(orders: $this->sales->sourcesOf(period: $period)),
            'goals' => $this->goals->progress(market: $period->market),
        ]);
    }

    public function goods(DashboardPeriodRequest $request): JsonResponse
    {
        $period = $request->period();
        $answer = [
            'period' => $period->described(),
            'products' => $this->goods->bestProducts(period: $period),
            ...$this->goods->bestCategories(period: $period),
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
     * @param array<string, int> $orders
     * @return list<array{key: string, label: string, orders: int, href: ?string}>
     */
    private function stages(array $orders): array
    {
        $labels = [
            'pending' => translate('Pending'),
            'confirmed' => translate('Confirmed'),
            'processing' => translate('Packaging'),
            'out_for_delivery' => translate('Out_For_Delivery'),
            'delivered' => translate('Delivered'),
            'returned' => translate('Returned'),
            'canceled' => translate('Canceled'),
            'failed' => translate('Failed_To_Delivery'),
        ];
        $mayOpenOrders = Helpers::module_permission_check(mod_name: 'orders');

        return array_map(static fn (string $stage, int $placed): array => [
            'key' => $stage,
            'label' => $labels[$stage],
            'orders' => $placed,
            'href' => $mayOpenOrders ? route('admin.orders.list', [$stage]) : null,
        ], array_keys($orders), $orders);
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

    /** @return list<string> the names of the days, from Sunday */
    private static function weekdays(): array
    {
        $sunday = Carbon::today()->startOfWeek(Carbon::SUNDAY);

        return array_map(static fn (int $day): string => dateForItsReaders($sunday->copy()->addDays($day), 'l'), range(0, 6));
    }
}
