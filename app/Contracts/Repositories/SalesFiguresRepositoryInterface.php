<?php

namespace App\Contracts\Repositories;

use App\Services\Dashboard\DashboardPeriod;
use App\Services\Marketplace\ShopInTheGrant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The statements behind the figures and the charts of the dashboards. They only read, and what an employee may not see is left out of them by the
 * scopes of the models they read through. A period of one shop reads the orders and the products of that shop, in the markets its request may see.
 * An amount always comes with the currency it was sold in.
 */
interface SalesFiguresRepositoryInterface
{
    /**
     * What was placed, what was paid, and in `back_amount` what the orders come to that were returned, canceled or could not be delivered.
     *
     * @return Collection<int, object{moment: string, seller_is: ?string, placed: int, paid: int, paid_amount: string, back_amount: string, currency_code: ?string, currency_rate: ?string}>
     */
    public function getSalesPerMoment(DashboardPeriod $period): Collection;

    /** @return Collection<int, object{moment: string, seller_is: ?string, seller_amount: string, admin_commission: string, currency_code: ?string, currency_rate: ?string}> how the money that was handed out is shared */
    public function getSharesPerMoment(DashboardPeriod $period): Collection;

    /** @return Collection<string, int> how many orders stand at each stage, by the name of the stage */
    public function getOrdersPerStage(DashboardPeriod $period): Collection;

    /** @return Collection<int, object{weekday: int, hour: string, placed: int}> only the hours something was ordered in; weekday 1 is Sunday */
    public function getOrdersPerWeekdayAndHour(DashboardPeriod $period): Collection;

    /** @return Collection<int, object{order_type: ?string, sales_channel: ?string, placed: int}> where the orders came in */
    public function getOrdersPerSource(DashboardPeriod $period): Collection;

    /** @return Collection<int, object{storefront: ?string, paid_amount: string, currency_code: ?string, currency_rate: ?string}> what each market has been paid */
    public function getPaidPerMarket(DashboardPeriod $period): Collection;

    /** @return Collection<int, object{product_id: int, units: int, amount: string, currency_code: ?string, currency_rate: ?string}> the product most units were sold of first */
    public function getBestProducts(DashboardPeriod $period, int $limit): Collection;

    /**
     * @param list<int> $productIds
     * @return Collection<int, object{product_id: int, moment: string, units: int}>
     */
    public function getUnitsPerProductAndMoment(DashboardPeriod $period, array $productIds): Collection;

    /** @return Collection<int, object{category_id: ?int, units: int}> the category most units were sold of first */
    public function getUnitsPerCategory(DashboardPeriod $period): Collection;

    /** @return object{plenty: ?int, low: ?int, sold_out: ?int} the physical products a customer can find, by what is left of them */
    public function getStockStates(int $platformLimit, ?string $market = null, ?ShopInTheGrant $shop = null): object;

    public function getMomentOfTheFirstOrder(?ShopInTheGrant $shop = null): ?Carbon;
}
