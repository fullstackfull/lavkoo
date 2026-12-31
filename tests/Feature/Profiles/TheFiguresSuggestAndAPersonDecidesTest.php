<?php

namespace Tests\Feature\Profiles;

use App\Models\Admin;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileMember;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\ProfileSettingRegistry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;
use Modules\AI\app\Services\CreatorAdvice\Finding;
use Tests\Support\AsksAnAssistantThatIsNotThere;
use Tests\Support\PublicAnswers\WholeShop;

/** Advice is counted from orders and openings, says its figures, hides small ones, changes nothing, and is there only where the shop turned it on. */
class TheFiguresSuggestAndAPersonDecidesTest extends CommissionTestCase
{
    use AsksAnAssistantThatIsNotThere;

    private const ON = ['advice.on' => true, 'advice.seen' => true, 'links.on' => true, 'links.seen' => true, 'door.on' => true];

    private ProfileCollection $list;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_08_25_000001_create_analytics_tables', '2026_08_27_000001_add_surface_to_analytics_campaign_clicks'] as $visits) {
            (require database_path("installation-tables/$visits.php"))->up();
        }
        DB::table('products')->whereIn('id', [WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT, WholeShop::OTHER_PRODUCT])->update(['current_stock' => 9]);
        $this->list = ProfileCollection::query()->create(['profile_id' => $this->noor->id, 'kind' => 'picks', 'title' => 'My evening']);
        $this->list->products()->attach([WholeShop::IN_HOUSE_PRODUCT => ['says' => 'Every evening']]);
        $this->turnOn(self::ON);
    }

    public function test_it_is_off_until_the_master_role_turns_it_on_and_has_a_permission_of_its_own(): void
    {
        foreach (['advice.on', 'advice.seen', 'advice.worded'] as $switch) {
            $this->assertFalse(ProfileSettingRegistry::of($switch)['default']);
        }
        $this->assertSame([], ProfileSettingRegistry::withTheSwitchesOf(values: ['advice.on' => true], live: []));
        $this->turnOn(['door.on' => true]);
        $page = route('admin.creator-advice.index');
        $this->as(self::ASKS)->get($page)->assertNotFound();
        $this->asTheMember()->get(route('member.advice'))->assertNotFound();
        $this->asTheMember()->get(route('member.page'))->assertOk()->assertDontSee(route('member.advice'));

        $this->turnOn(['advice.seen' => false] + self::ON);
        $this->as(self::ASKS)->get($page)->assertOk();
        $this->asTheMember()->get(route('member.advice'))->assertNotFound();
        $this->as($this->employee(['marketing', 'creator_advice']))->get($page)->assertOk();
        $this->assertNotSame(200, $this->as($this->employee(['marketing', 'creator_commissions', 'reports']))->get($page)->status());
    }

    public function test_what_is_bought_through_a_page_is_suggested_with_its_figure_and_four_orders_say_nothing(): void
    {
        $this->soldTogether(4);
        $this->assertSame([], $this->found(Finding::PRODUCTS, Finding::SETS));

        [$order, , $line] = $this->soldTogether(2);
        [$missing, $set] = $this->found(Finding::PRODUCTS, Finding::SETS);
        $this->assertSame([[WholeShop::PRODUCT], [6]], [$missing->products, array_values($missing->figures)]);
        $this->assertSame([[WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT], [6]], [$set->products, array_values($set->figures)]);

        $this->shop->row('refund_requests', WholeShop::CUSTOMER, ['id' => 900, 'order_id' => $order, 'order_details_id' => $line, 'status' => 'refunded', 'images' => []]);
        $this->assertSame([5], array_values($this->found(Finding::PRODUCTS)[0]->figures));
        DB::table('orders')->where('id', $order - 1)->update(['order_status' => 'canceled']);
        $this->assertSame([], $this->found(Finding::PRODUCTS, Finding::SETS));

        DB::table('orders')->update(['order_status' => 'pending']);
        $this->list->products()->attach([WholeShop::PRODUCT => ['says' => null]]);
        $this->assertSame([], $this->found(Finding::PRODUCTS));
    }

    public function test_the_button_opens_the_form_with_the_products_in_it_and_nothing_is_kept(): void
    {
        $this->soldTogether(5);
        $this->asTheMember();
        $before = $this->written();
        $this->as(self::ASKS)->get(route('admin.creator-advice.index'))->assertOk()
            ->assertSee(e(route('admin.profiles.edit', ['profile' => $this->noor, 'add' => WholeShop::IN_HOUSE_PRODUCT . ',' . WholeShop::PRODUCT, 'kind' => 'set'])) . '#list-new', false);
        $form = $this->as(self::ASKS)->get(route('admin.profiles.edit', ['profile' => $this->noor, 'add' => WholeShop::PRODUCT . ',0,x', 'kind' => 'set']))->assertOk()->getContent();
        $new = substr($form, strpos($form, 'id="list-new"'));
        $this->assertStringContainsString('name="products[0][id]" value="' . WholeShop::PRODUCT . '"', $new);
        $this->assertMatchesRegularExpression('/value="set" *selected/', $new);
        $this->asTheMember()->get(route('member.advice'))->assertOk()->assertSee('add=' . WholeShop::PRODUCT, false);
        $this->asTheMember()->get(route('member.goods', ['add' => WholeShop::PRODUCT, 'kind' => 'picks']))->assertOk()->assertSee('name="products[0][id]" value="' . WholeShop::PRODUCT . '"', false);
        $this->assertSame($before, $this->written());
    }

    public function test_falling_orders_the_audience_and_two_people_who_fit_are_told_to_whoever_may_know(): void
    {
        $huda = $this->published('influencer', ['slug' => 'huda', 'name' => 'Huda']);
        $this->travel(-40)->days();
        foreach (range(1, 6) as $customer) {
            $this->sold([[1, 50, 0, 0]], more: ['customer_id' => 700 + $customer]);
            $this->sold([[1, 50, 0, 0]], credits: [$huda->id => 100], more: ['customer_id' => 700 + $customer]);
            $this->sold([], credits: [], more: ['customer_id' => 700 + $customer]);
            $this->line((int) DB::table('orders')->max('id'), 1, 30, product: WholeShop::OTHER_PRODUCT);
        }
        $this->travel(40)->days();
        $this->sold([[1, 50, 0, 0]]);

        [$falling, $audience, $together] = $this->found(Finding::FALLING, Finding::AUDIENCE, Finding::TOGETHER);
        $this->assertSame([6, translate('fewer_than') . ' 5'], array_values($falling->figures));
        $this->assertSame([[WholeShop::OTHER_PRODUCT], [6]], [$audience->products, array_values($audience->figures)]);
        $this->assertSame(['Huda', [6]], [$together->about, array_values($together->figures)]);

        $told = $this->asTheMember()->get(route('member.advice'))->assertOk()->assertSee($falling->says)->assertDontSee('Huda')->getContent();
        $this->assertStringNotContainsString($together->says, $told);
    }

    public function test_an_unusual_pattern_is_shown_to_the_administration_alone_and_names_nobody(): void
    {
        $this->soldTogether(6);
        $this->sold([[1, 50, 0, 0]], more: ['customer_id' => 701]);
        DB::table('orders')->orderBy('id')->limit(5)->update(['order_status' => 'canceled']);
        $unusual = $this->found(Finding::UNUSUAL);
        $this->assertSame([[7, 5], [7, 6]], array_map(static fn (Finding $one): array => array_values($one->figures), $unusual));

        $shown = $this->as(self::ASKS)->get(route('admin.creator-advice.index', ['person' => $this->noor->id]))->assertOk()->assertSee($unusual[1]->says);
        $customer = DB::table('users')->find(WholeShop::CUSTOMER_ID);
        $shown->assertDontSee($customer->email)->assertDontSee($customer->phone);
        $this->asTheMember()->get(route('member.advice'))->assertOk()->assertDontSee($unusual[0]->says)->assertDontSee($unusual[1]->says);
    }

    public function test_a_link_is_read_by_its_openings_and_its_orders(): void
    {
        $link = app(ProfileLinks::class)->make($this->noor, 'page-0');
        $link->forceFill(['created_at' => now()->subDays(20)])->save();
        $opened = array_fill(0, 50, ['campaign_id' => $link->campaign_id, 'is_bot' => false, 'clicked_at' => now()->subDays(3)]);
        DB::table('analytics_campaign_clicks')->insert(array_slice($opened, 1));
        $this->assertSame([], $this->found(Finding::CAMPAIGN));
        DB::table('analytics_campaign_clicks')->insert($opened[0]);
        [$quiet] = $this->found(Finding::CAMPAIGN);
        $this->assertSame([50, translate('fewer_than') . ' 5'], array_values($quiet->figures));

        $this->soldTogether(5);
        DB::table('profile_order_credits')->update(['link_id' => $link->id]);
        [$sells] = $this->found(Finding::CAMPAIGN);
        $this->assertSame([translate('advice_this_link_sells'), [50, 5]], [$sells->says, array_values($sells->figures)]);
    }

    public function test_a_provider_only_sums_up_when_asked_and_a_figure_of_its_own_is_never_shown(): void
    {
        $this->soldTogether(5);
        $ask = fn (): TestResponse => $this->as(self::ASKS)->post(route('admin.creator-advice.words', $this->noor));
        $read = fn (): TestResponse => $this->get(route('admin.creator-advice.index', ['person' => $this->noor->id]))->assertOk();
        $this->anAssistant();
        $this->theAssistantAnswers('Five orders say so: 5.');
        $ask()->assertNotFound();
        $this->assertSame([], $this->asked);

        $this->turnOn(self::ON + ['advice.worded' => true]);
        $this->as(self::ASKS)->get(route('admin.creator-advice.index'))->assertOk()->assertSee(route('admin.creator-advice.words', $this->noor));
        $this->assertSame([], $this->asked, 'opening the page asks nobody');
        $this->theAssistantAnswers('<b>A product is missing, 5 orders say so.</b>');
        $ask()->assertRedirect();
        $this->assertStringNotContainsString('Whoever Bought It', json_encode($this->whatWasAsked()));
        $read()->assertSee('A product is missing, 5 orders say so.');

        foreach (['Sales will grow by 80 percent.', 500] as $notShown) {
            $this->theAssistantAnswers($notShown);
            $ask()->assertRedirect();
            $read()->assertDontSee('80 percent')->assertSee(translate('advice_add_what_is_bought'));
        }
        $this->assertSame(0, ProfileCommissionRule::query()->count());
    }

    private function soldTogether(int $orders): array
    {
        foreach (range(1, $orders) as $ignored) {
            [$order, $one] = $this->sold([[1, 50, 0, 0]]);
            $last = [$order, $one, $this->line($order, 1, 30, product: WholeShop::PRODUCT)];
        }

        return $last;
    }

    /** @return list<Finding> */
    private function found(string ...$kinds): array
    {
        $this->app->forgetScopedInstances();

        return array_values(array_filter(app(CreatorAdvice::class)->of($this->noor->fresh()), static fn (Finding $one): bool => in_array($one->kind, $kinds, true)));
    }

    /** @return list<int|string> everything advice could have written */
    private function written(): array
    {
        return array_map(static fn (string $table): string => DB::table($table)->get()->toJson(), ['profile_collections', 'profile_collection_products', 'profile_links', 'profile_commission_rules', 'public_profiles', 'coupons']);
    }

    /** @param list<string> $modules */
    private function employee(array $modules): int
    {
        $role = (int) DB::table('admin_roles')->max('id') + 1;
        $this->shop->row('admin_roles', WholeShop::PLATFORM, ['id' => $role, 'name' => "Role $role", 'module_access' => $modules, 'status' => 1]);
        $id = (int) DB::table('admins')->max('id') + 1;
        DB::table('admins')->insert(['id' => $id, 'admin_role_id' => $role, 'email' => "employee$id@example.com"] + (array) DB::table('admins')->find(1));

        return $id;
    }

    private function as(int $admin): static
    {
        return $this->fresh()->asTheOwner()->actingAs(Admin::query()->findOrFail($admin), 'admin');
    }

    private function asTheMember(): static
    {
        if (ProfileMember::query()->doesntExist()) {
            $accounts = app(MemberAccounts::class);
            $accounts->accept($accounts->invite($this->noor, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words', 'goods']), 'Quiet-Scents-1!');
        }

        return $this->fresh()->actingAs(ProfileMember::query()->with('account')->firstOrFail()->account, 'member');
    }

    private function fresh(): static
    {
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        return $this;
    }
}
