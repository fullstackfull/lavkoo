<?php

namespace Tests\Feature\SalesChannels;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\ChannelOrderDispatch;
use App\Services\SalesChannels\Dispatch\DispatchOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

/** The form of the page of a marketplace order, with every switch open: it is there, one press makes the order the provider is given, and then it is gone. */
class TheButtonThatSendsAnOrderToItsProviderTest extends DispatchTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    public function test_one_press_makes_one_order_and_takes_the_button_away(): void
    {
        $waiting = $this->placed();
        $page = route('admin.sales-channels.orders.show', $waiting);
        $button = 'action="' . route('admin.sales-channels.orders.dispatch', $waiting) . '"';
        $drawn = fn (): string => (string) $this->get($page)->assertOk()->getContent();

        $this->assertStringContainsString($button, $drawn());
        $this->from($page)->post(route('admin.sales-channels.orders.dispatch', $waiting))->assertRedirect($page);

        $made = DB::table('orders')->pluck('id')->all();
        $this->assertCount(1, $made);
        $this->assertSame([$made[0], DispatchOutcome::MATERIALIZED], [$waiting->refresh()->order_id, ChannelOrderDispatch::where('mapping_id', $waiting->id)->value('state')]);
        $this->assertStringNotContainsString($button, $drawn());

        $this->from($page)->post(route('admin.sales-channels.orders.dispatch', $waiting))->assertRedirect($page);
        $this->assertSame($made, DB::table('orders')->pluck('id')->all(), 'pressed from a page that was open before, it makes no second order');
    }
}
