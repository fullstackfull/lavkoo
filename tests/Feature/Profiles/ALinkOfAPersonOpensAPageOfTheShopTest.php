<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Privacy\ConsentRules;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\OpenedLink;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;

/** `/go/CODE` of a person: where it leads, whom it counts, and what the person and the administration read of it. */
class ALinkOfAPersonOpensAPageOfTheShopTest extends ProfilesOfTheWholeShopTestCase
{
    use SetsAnOperatingRule;

    private const ON = ['links.on' => true, 'links.seen' => true, 'links.made' => true, 'door.on' => true];

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0) Chrome/126.0';

    private PublicProfile $page;

    private ProfileLink $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        foreach (['2026_08_25_000001_create_analytics_tables', '2026_08_27_000001_add_surface_to_analytics_campaign_clicks'] as $visits) {
            (require database_path("installation-tables/$visits.php"))->up();
        }
        foreach (['analytics_campaign_clicks', 'analytics_campaigns'] as $table) {
            DB::table($table)->delete();
        }
        config(['analytics.enabled' => true, 'analytics.privacy.require_consent' => true]);
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        $this->page = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor']);
        $this->turnOn(self::ON);
        $this->link = app(ProfileLinks::class)->make($this->page, 'page-0');
    }

    public function test_it_leads_to_the_page_and_nowhere_else(): void
    {
        $this->assertStringStartsWith(url(app(ProfileAddresses::class)->path($this->page->load('type'))) . '?', $this->opened(answer: PrivacyGate::ACCEPTED)->headers->get('Location'));
        $this->opened(answer: PrivacyGate::ACCEPTED, more: '?url=https://evil.example&to=//evil.example')->assertRedirectContains('/noor');

        // Whatever a hand writes into the row of the campaign, the address is made of the page.
        DB::table('analytics_campaigns')->update(['destination_url' => 'https://evil.example/']);
        $this->assertStringNotContainsString('evil', $this->opened(answer: PrivacyGate::ACCEPTED)->headers->get('Location'));
        $this->page->update(['status' => PublicProfile::HIDDEN]);
        $this->assertSame('/', parse_url($this->opened(answer: PrivacyGate::ACCEPTED)->headers->get('Location'), PHP_URL_PATH) ?: '/');
        foreach (['https://evil.example', 'page-9', 'product-999999', '../admin', 'shop-0'] as $choice) {
            try {
                app(ProfileLinks::class)->make($this->page, $choice);
                $this->fail($choice);
            } catch (ProfileRefusedException) {
                $this->assertSame(1, ProfileLink::query()->count());
            }
        }
    }

    public function test_nothing_is_counted_or_kept_before_a_yes(): void
    {
        $page = $this->opened();
        $this->assertSame([[], 0], [$this->kept($page), $this->clicks()]);
        $this->assertStringContainsString(OpenedLink::WAITS_AS . '=' . $this->link->code, $page->headers->get('Location'));

        $page = $this->opened(answer: PrivacyGate::REFUSED);
        $this->assertSame([[], 0], [$this->kept($page), $this->clicks()]);
        $this->assertStringNotContainsString(OpenedLink::WAITS_AS . '=', $page->headers->get('Location'));

        $page = $this->opened(answer: PrivacyGate::ACCEPTED);
        $this->assertSame([OpenedLink::COOKIE], $this->kept($page));
        $this->assertSame(1, $this->clicks());
        $this->assertNull(DB::table('analytics_campaign_clicks')->value('ip_hash'));
        $this->assertStringNotContainsString('Noor', json_encode(DB::table('analytics_campaign_clicks')->first()));
    }

    public function test_the_page_opens_the_link_again_after_a_yes(): void
    {
        $address = parse_url($this->opened()->headers->get('Location'));
        $this->fresh();
        $this->get($address['path'] . '?' . $address['query'], ['User-Agent' => self::BROWSER])->assertOk()->assertSee('/go/' . $this->link->code . '"', false);
        foreach (['"><script>', 'a/../b', ''] as $code) {
            $this->fresh();
            $this->get($address['path'] . '?via=' . urlencode($code), ['User-Agent' => self::BROWSER])->assertOk()->assertDontSee('data-opened', false);
        }
    }

    public function test_a_machine_a_preview_and_a_page_fetched_ahead_are_not_counted(): void
    {
        foreach ([['User-Agent' => 'WhatsApp/2.23'], ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'], ['Sec-Purpose' => 'prefetch'], ['Purpose' => 'preview'], ['X-Moz' => 'prefetch']] as $of) {
            $this->assertSame([], $this->kept($this->opened(answer: PrivacyGate::ACCEPTED, headers: $of)), json_encode($of));
        }
        $this->opened(answer: PrivacyGate::ACCEPTED, method: 'HEAD');
        $this->assertSame(0, $this->clicks());
    }

    public function test_a_link_that_is_stopped_opens_its_page_and_counts_for_nobody(): void
    {
        app(ProfileLinks::class)->turn($this->link, false);
        $page = $this->opened(answer: PrivacyGate::ACCEPTED);
        $this->assertStringContainsString('/noor', $page->headers->get('Location'));
        $this->assertSame([[], 0], [$this->kept($page), $this->clicks()]);
    }

    public function test_while_it_is_off_no_page_of_it_is_there_and_no_link_leaves_anything(): void
    {
        $this->joined();
        $this->turnOn(['links.on' => false] + self::ON);
        $page = $this->opened(answer: PrivacyGate::ACCEPTED);
        $this->assertSame([[], 0], [$this->kept($page), $this->clicks()]);
        $this->asTheMember()->get('/my-page/links')->assertNotFound();
        $this->asTheMember()->get('/my-page')->assertOk()->assertDontSee('/my-page/links');
        $this->fresh();
        $this->asTheOwner()->get(route('admin.profiles.links.show', $this->page))->assertNotFound();
        $this->asTheOwner()->post(route('admin.profiles.links.make', $this->page), ['opens' => 'page-0'])->assertNotFound();
        $this->asTheOwner()->get(route('admin.profiles.edit', $this->page))->assertOk()->assertDontSee(route('admin.profiles.links.show', $this->page));

        $this->turnOn(['links.seen' => false] + self::ON);
        $this->asTheMember()->get('/my-page/links')->assertNotFound();
        $this->turnOn(['links.made' => false] + self::ON);
        $this->asTheMember()->get('/my-page/links')->assertOk()->assertDontSee('name="opens"', false);
        $this->asTheMember()->post('/my-page/links', ['opens' => 'page-0'])->assertNotFound();
    }

    public function test_an_app_is_told_whose_link_it_opened_and_is_counted_only_after_a_yes(): void
    {
        $ask = fn (array $headers = []): TestResponse => $this->fresh()->getJson('/api/v1/deep-link/resolve?url=' . urlencode(url('/go/' . $this->link->code)), $headers + ['User-Agent' => 'Dart/3.4 (dart:io)', 'X-Platform' => 'android']);

        $ask()->assertOk()->assertJsonPath('creator.name', 'Noor');
        $this->assertSame(0, $this->clicks());
        $reference = $ask(['X-Privacy-Consent' => PrivacyGate::ACCEPTED])->assertOk()->json('creator.reference');
        $this->assertMatchesRegularExpression('/^' . $this->link->id . '\.\d+\.[0-9a-f]{32}$/', $reference);
        $this->assertSame(1, $this->clicks());
    }

    public function test_an_app_keeps_the_person_the_shop_counts_where_two_links_were_opened(): void
    {
        $other = $this->published('influencer', ['slug' => 'lina', 'name' => 'Lina']);
        $first = OpenedLink::word($this->link);
        $link = app(ProfileLinks::class)->make($other, 'page-0');
        $headers = ['User-Agent' => 'Dart/3.4 (dart:io)', 'X-Platform' => 'android', 'X-Privacy-Consent' => PrivacyGate::ACCEPTED, OpenedLink::HEADER => $first];

        foreach (['first' => $this->link->id, 'last' => $link->id] as $several => $counted) {
            $this->turnOn(['links.several' => $several] + self::ON);
            $kept = $this->fresh()->getJson('/api/v1/deep-link/resolve?url=' . urlencode(url('/go/' . $link->code)), $headers)->assertOk()->json('creator.reference');
            $this->assertStringStartsWith($counted . '.', $kept, $several);
        }
    }

    public function test_the_person_reads_only_true_figures_that_are_large_enough_and_no_customer(): void
    {
        $this->joined();
        $second = app(ProfileLinks::class)->make($this->page, 'page-0');
        $this->assertSame($this->link->id, $second->id);
        $this->orders(4);
        $page = $this->asTheMember()->get('/my-page/links')->assertOk();
        $this->assertSame(['few', []], [app(CreditFigures::class)->shownTo($this->page, 30)['orders'], app(CreditFigures::class)->shownTo($this->page, 30)['sales']]);
        $page->assertSee(translate('fewer_than') . ' 5')->assertSee('/go/' . $this->link->code, false);

        $this->orders(6);
        DB::table('orders')->where('id', 900001)->update(['order_status' => 'canceled']);
        DB::table('refund_requests')->insert(['order_id' => 900002, 'order_details_id' => DB::table('order_details')->where('order_id', 900002)->value('id'), 'status' => 'refunded'] + $this->rowOf('refund_requests'));
        $figures = app(CreditFigures::class);
        $this->assertSame([8, 2], [$figures->of($this->page, 30)['orders'], $figures->of($this->page, 30)['lost']]);
        $this->assertSame(8, $figures->shownTo($this->page, 30)['orders']);
        $this->assertEqualsWithDelta(800, $figures->shownTo($this->page, 30)['sales'][0]['amount'], .001);

        $page = $this->asTheMember()->get('/my-page/links')->assertOk()->getContent();
        foreach ([900003, 100101, ...array_filter(array_map(fn (string $column) => DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->value($column), ['f_name', 'email', 'phone']))] as $ofACustomer) {
            $this->assertStringNotContainsString((string) $ofACustomer, $page);
        }
        $this->asTheMember()->get('/my-page/links')->assertDontSee(translate('cancelled_or_given_back_not_counted_here'));
    }

    public function test_a_small_part_is_not_told_by_the_whole(): void
    {
        $other = ProfileLink::query()->create(['profile_id' => $this->page->id, 'campaign_id' => 999, 'code' => 'other1', 'opens' => ProfileLink::SHOP, 'opens_id' => 0, 'is_active' => true]);
        $this->orders(8);
        DB::table('profile_order_credits')->whereIn('order_id', [900001, 900002])->update(['link_id' => $other->id]);

        $shown = app(CreditFigures::class)->shownTo($this->page, 30);
        $this->assertSame([8, 'kept', 'few'], [$shown['orders'], $shown['links'][$this->link->id]['orders'], $shown['links'][$other->id]['orders']]);
    }

    public function test_a_member_makes_a_link_for_the_own_page_only(): void
    {
        $this->joined();
        $another = $this->published('influencer', ['slug' => 'layan', 'name' => 'Layan']);
        $theirs = app(ProfileLinks::class)->make($another, 'page-0');
        ProfileLink::query()->whereKey($this->link->id)->delete();

        $this->asTheMember()->post('/my-page/links', ['opens' => 'page-0', 'profile_id' => $another->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [$this->page->links()->count(), $another->links()->count()]);
        $this->asTheMember()->get('/my-page/links')->assertOk()->assertDontSee($theirs->code);
    }

    public function test_the_administration_gives_a_coupon_reads_every_figure_and_takes_the_orders_along(): void
    {
        DB::table('coupons')->update(['added_by' => 'admin', 'status' => 1, 'expire_date' => now()->addMonth(), 'storefront_country' => 'AE']);
        $coupon = DB::table('coupons')->first();
        $before = (array) $coupon;
        $this->orders(3);
        $show = route('admin.profiles.links.show', $this->page);

        $this->fresh();
        $this->asTheOwner()->post(route('admin.profiles.links.give-coupon', $this->page), ['coupon_id' => $coupon->id])->assertRedirect();
        $this->asTheOwner()->post(route('admin.profiles.links.give-coupon', $this->page), ['coupon_id' => $coupon->id])->assertRedirect();
        $this->assertSame([$coupon->id], $this->page->coupons()->pluck('coupon_id')->all());
        $this->assertSame($before, (array) DB::table('coupons')->find($coupon->id));
        $this->asTheOwner()->get($show)->assertOk()->assertSee('900003')->assertSee($coupon->code)->assertSee($this->link->code);
        $this->asTheOwner()->post(route('admin.profiles.links.turn', [$this->page, $this->link->id]), ['is_active' => 0])->assertRedirect();
        $this->assertFalse($this->link->fresh()->is_active);

        $file = $this->asTheOwner()->post(route('admin.profiles.links.export', $this->page))->assertOk()->streamedContent();
        $this->assertStringContainsString('900001', $file);
        $this->assertStringNotContainsString((string) DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->value('email'), $file);
        $this->assertSame(4, count(array_filter(explode("\n", trim($file)))));

        $this->asTheOwner()->post(route('admin.profiles.links.take-coupon', [$this->page, $this->page->coupons()->sole()->id]))->assertRedirect();
        $this->assertSame(0, $this->page->coupons()->count());
        $this->assertSame(['AE', 'AE'], DB::table('audit_logs')->whereIn('action', ['profile.coupon_given', 'profile.coupon_taken'])->pluck('storefront_country')->all());
        $this->assertSame(3, DB::table('profile_order_credits')->count());
    }

    public function test_the_migration_goes_back_only_while_nothing_is_kept_in_its_tables(): void
    {
        $migration = require database_path('migrations/2027_05_03_100000_give_people_links_and_the_credit_for_an_order.php');
        ProfileLink::query()->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('profile_links'));
        $migration->up();
        $migration->up();
        $this->orders(1);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    /** @param array<string, string> $headers */
    private function opened(?string $answer = null, array $headers = [], string $more = '', string $method = 'GET'): TestResponse
    {
        $this->fresh();
        $server = $this->transformHeadersToServerVars($headers + ['User-Agent' => self::BROWSER]);

        return $this->call($method, '/go/' . $this->link->code . $more, [], $answer === null ? [] : [PrivacyGate::CONSENT_COOKIE => $answer], [], $server)->assertRedirect();
    }

    private function fresh(): static
    {
        $this->app->forgetScopedInstances();
        foreach ([VisitorContext::class, PrivacyGate::class] as $ofOneRequest) {
            $this->app->forgetInstance($ofOneRequest);
        }
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }
        Auth::forgetGuards();
        $this->flushSession();
        cookie()->flushQueuedCookies();
        $this->disableCookieEncryption();

        return $this;
    }

    /** @return list<string> */
    private function kept(TestResponse $page): array
    {
        return array_values(array_filter(array_map(static fn ($cookie): string => $cookie->isCleared() ? '' : $cookie->getName(), $page->headers->getCookies()), static fn (string $name): bool => $name === OpenedLink::COOKIE));
    }

    private function clicks(): int
    {
        return DB::table('analytics_campaign_clicks')->count();
    }

    /** That many orders of 100 each, all by the link. */
    private function orders(int $many): void
    {
        $order = $this->rowOf('orders', WholeShop::CUSTOMERS_ORDER);
        $line = $this->rowOf('order_details');
        $from = max(900000, (int) DB::table('orders')->max('id'));
        for ($id = $from + 1; $id <= $from + $many; $id++) {
            DB::table('orders')->insert(['id' => $id, 'order_group_id' => "group-$id"] + $order);
            DB::table('order_details')->insert(['order_id' => $id] + $line);
            DB::table('profile_order_credits')->insert(['order_id' => $id, 'profile_id' => $this->page->id, 'basis' => 'link', 'link_id' => $this->link->id, 'days' => 30, 'created_at' => now()]);
        }
    }

    /** @return array<string, mixed> */
    private function rowOf(string $table, ?int $id = null): array
    {
        return array_diff_key((array) DB::table($table)->when($id, static fn ($rows) => $rows->where('id', $id))->orderBy('id')->first(), ['id' => 0]);
    }

    private function joined(): void
    {
        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($this->page, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words']), 'Quiet-Scents-1!');
    }

    private function asTheMember(): static
    {
        return $this->fresh()->actingAs(ProfileMember::query()->with('account')->firstOrFail()->account, 'member');
    }
}
