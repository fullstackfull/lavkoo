<?php

namespace Tests\Feature\Coupon;

use App\Models\Coupon;
use App\Services\Coupon\CouponsByTheirDays;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The head of the coupon list says how many run, wait and are over, and each figure is also the filter that shows exactly those rows (F-065).
 * A day is a whole day, as the basket reads it: a coupon still runs on the day it ends.
 */
class TheCouponsSayHowManyOfThemRunTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('coupons');
        Schema::create('coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('added_by')->default('admin');
            $table->dateTime('start_date')->nullable();
            $table->dateTime('expire_date')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        $this->travelTo('2027-01-10 23:30:00');
        foreach ([
            ['LAST-DAY', '2027-01-01', '2027-01-10', 1, 'admin'],
            ['FIRST-DAY', '2027-01-10', '2027-01-31', 1, 'admin'],
            ['LONG', '2026-12-01', '2027-03-01', 1, 'admin'],
            ['SWITCHED-OFF', '2026-12-01', '2027-01-11', 0, 'admin'],
            ['TOMORROW', '2027-01-11', '2027-01-20', 1, 'admin'],
            ['YESTERDAY', '2026-12-01', '2027-01-09', 1, 'admin'],
            ['OF-A-SHOP', '2027-01-01', '2027-01-10', 1, 'seller'],
        ] as [$code, $start, $end, $status, $addedBy]) {
            Coupon::query()->insert(['code' => $code, 'start_date' => $start, 'expire_date' => $end, 'status' => $status, 'added_by' => $addedBy]);
        }
    }

    public function test_every_coupon_of_the_platform_is_counted_once(): void
    {
        $this->assertSame(
            ['running' => 3, 'coming' => 1, 'over' => 1, 'on' => 5, 'off' => 1],
            CouponsByTheirDays::count(coupons: Coupon::query()->where('added_by', 'admin')),
        );
    }

    public function test_a_figure_shows_exactly_the_rows_it_counted(): void
    {
        $rows = static fn (string $days): array => CouponsByTheirDays::narrow(coupons: Coupon::query()->where('added_by', 'admin'), days: $days)->orderBy('id')->pluck('code')->all();

        $this->assertSame(['LAST-DAY', 'FIRST-DAY', 'LONG'], $rows(CouponsByTheirDays::RUNNING));
        $this->assertSame(['TOMORROW'], $rows(CouponsByTheirDays::COMING));
        $this->assertSame(['YESTERDAY'], $rows(CouponsByTheirDays::OVER));
    }

    public function test_the_tickets_at_the_head_are_those_that_end_first_and_can_be_used_now(): void
    {
        $this->assertSame(
            ['LAST-DAY', 'FIRST-DAY'],
            CouponsByTheirDays::endingFirst(coupons: Coupon::query()->where('added_by', 'admin'), howMany: 2)->pluck('code')->all(),
        );
    }

    public function test_an_empty_list_has_no_figures_to_say(): void
    {
        Coupon::query()->delete();

        $this->assertSame(['running' => 0, 'coming' => 0, 'over' => 0, 'on' => 0, 'off' => 0], CouponsByTheirDays::count(coupons: Coupon::query()));
        $this->assertCount(0, CouponsByTheirDays::endingFirst(coupons: Coupon::query()));
    }
}
