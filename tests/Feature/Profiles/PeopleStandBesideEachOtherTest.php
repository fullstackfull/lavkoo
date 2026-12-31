<?php

namespace Tests\Feature\Profiles;

use App\Models\Admin;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\PeopleCompared;
use Illuminate\Support\Facades\DB;

/** The people of the shop are compared by the figures their own pages say, and only where the shop wants it. */
class PeopleStandBesideEachOtherTest extends CommissionTestCase
{
    private PublicProfile $huda;

    protected function setUp(): void
    {
        parent::setUp();
        $this->huda = $this->published('influencer', ['slug' => 'huda', 'name' => 'Huda']);
        $this->turnOn(['links.on' => true, 'compare.on' => true]);
        foreach ([$this->noor, $this->huda] as $at => $person) {
            ProfileLink::query()->create(['profile_id' => $person->id, 'campaign_id' => 900 + $at, 'code' => "link$at", 'opens' => 'profile', 'is_active' => true]);
        }
    }

    public function test_as_shipped_it_is_not_there(): void
    {
        $this->turnOn(['links.on' => true]);
        $this->asTheOwner()->get(route('admin.profiles.compared.index'))->assertNotFound();
        $this->asTheOwner()->post(route('admin.profiles.compared.export'))->assertNotFound();
        $this->assertStringNotContainsString(route('admin.profiles.compared.index'), $this->asTheOwner()->get(route('admin.profiles.index'))->assertOk()->getContent());
    }

    public function test_every_figure_is_right_by_hand_and_the_one_of_the_persons_own_page(): void
    {
        $this->real();
        // Six new customers of Noor, one of whom buys twice; one who was here before; a guest; an order given back in part and one cancelled.
        foreach (range(1, 6) as $customer) {
            $this->theExample(['currency_rate' => 1, 'customer_id' => 7000 + $customer]);
        }
        $this->theExample(['currency_rate' => 1, 'customer_id' => 7001]);
        [$before] = $this->theExample(['currency_rate' => 1, 'customer_id' => 7100], credits: []);
        [$part, $a] = $this->theExample(['currency_rate' => 1, 'customer_id' => 7100]);
        $this->theExample(['currency_rate' => 1, 'customer_id' => 5, 'is_guest' => 1]);
        $this->theExample(['currency_rate' => 1, 'customer_id' => 7200, 'order_status' => 'canceled']);
        $this->refunded($part, $a);
        // One of Huda, and one from before the time that is looked at.
        $this->theExample(['currency_rate' => 1, 'customer_id' => 7300], credits: [$this->huda->id => 100]);
        [$old] = $this->theExample(['currency_rate' => 1, 'customer_id' => 7400], credits: [$this->huda->id => 100]);
        DB::table('profile_order_credits')->where('order_id', $old)->update(['created_at' => now()->subDays(40)]);
        $this->assertGreaterThan(0, $before);

        $people = app(PeopleCompared::class)->of(30, null, true)->keyBy(static fn (array $one): string => $one['profile']->slug);
        [$noor, $huda] = [$people['noor'], $people['huda']];

        $this->assertSame([9, 1, 6, 'few'], [$noor['orders'], $noor['back'], $noor['new'], $noor['again']]);
        $this->assertSame([1, 0, 'few', 'few'], [$huda['orders'], $huda['back'], $huda['new'], $huda['again']]);
        // Of an example 90 + 60 - 15 = 135 is paid for the goods; of the one given back in part only B, 60 less its part of the code.
        $kept = 60 - 15 * 60 / 150;
        $this->assertEqualsWithDelta(8 * 135 + $kept, $noor['sales']['SAR'], 0.01);
        $this->assertEqualsWithDelta(135, $huda['sales']['SAR'], 0.01);
        // Ten in the hundred of it; the cancelled one earns until its order is followed, as on the pages of the commission.
        $this->assertSame(['SAR'], array_keys($huda['earned']));
        $this->assertEqualsWithDelta(13.5, $huda['earned']['SAR'], 0.0001);

        foreach ($people as $one) {
            $own = app(CreditFigures::class)->of($one['profile'], 30);
            $this->assertSame([$own['orders'], $own['openings']], [$one['orders'], $one['openings']]);
            $this->assertEqualsWithDelta(array_sum(array_map(static fn (array $sale): float => orderAmount(order: $sale, amount: $sale['amount']), $own['sales'])), array_sum($one['sales']), 0.01);
        }
        $this->assertSame(2, app(PeopleCompared::class)->of(90, null, false)->firstWhere('name', 'Huda')['orders']);
    }

    public function test_the_table_is_put_in_order_and_taken_as_a_file(): void
    {
        $this->real();
        $this->theExample(['currency_rate' => 1]);
        $this->theExample(['currency_rate' => 1], credits: [$this->huda->id => 100]);
        $this->theExample(['currency_rate' => 1], credits: [$this->huda->id => 100]);

        $page = fn (string $order): string => $this->asTheOwner()->get(route('admin.profiles.compared.index', ['sorted' => $order]))->assertOk()->getContent();
        $this->assertLessThan(strpos($page('orders'), '>Huda<'), strpos($page('orders'), '>Noor<'));
        $this->assertLessThan(strpos($page('-orders'), '>Noor<'), strpos($page('-orders'), '>Huda<'));
        $this->assertStringContainsString(translate('fewer_than') . ' 5', $page('name'));

        $file = $this->asTheOwner()->post(route('admin.profiles.compared.export', ['days' => 30, 'sorted' => '-orders']))->assertOk()->streamedContent();
        $lines = array_map(str_getcsv(...), array_values(array_filter(preg_split('/\R/', $file))));
        $this->assertSame(['Huda', 'Noor'], array_column(array_slice($lines, -2), 0));
        $this->assertSame([2, 270.0, 27.0], [(int) $lines[count($lines) - 2][3], (float) $lines[count($lines) - 2][7], (float) $lines[count($lines) - 2][8]]);
        $this->assertStringNotContainsString('Whoever Bought It', $file . $page('orders'));
    }

    public function test_what_people_earn_is_shown_to_whoever_may_read_it(): void
    {
        $this->real();
        $this->theExample(['currency_rate' => 1]);
        $role = DB::table('admin_roles')->insertGetId(['name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1]);
        DB::table('admins')->where('id', self::ANSWERS)->update(['admin_role_id' => $role]);
        $asThem = fn () => $this->actingAs(Admin::query()->findOrFail(self::ANSWERS), 'admin')->get(route('admin.profiles.compared.index'));

        $asThem()->assertOk()->assertSee('Noor')->assertDontSee(translate('what_they_earned'));
        DB::table('admin_roles')->where('id', $role)->update(['module_access' => json_encode(['marketing', 'creator_commissions'])]);
        $asThem()->assertOk()->assertSee(translate('what_they_earned'));
        DB::table('admin_roles')->where('id', $role)->update(['module_access' => json_encode(['orders'])]);
        $this->assertNotSame(200, $asThem()->getStatusCode());
    }
}
