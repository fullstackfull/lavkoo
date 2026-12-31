<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAdminAuditVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DailyManagementRoutes;
use Tests\Support\DoesDailyManagement;

/**
 * Every act of daily management (F-036) and of theme drafts (F-037), asked the same questions through its own route: who may do it, in which market,
 * and what the trail says of it. What each of them DOES is asked in the class of its own part.
 *
 * The refusals are the point. An act is closed to a grant that holds every capability but its own, to a grant of level 1 that holds them all, to an
 * operator of another market, to an employee whose own role in the panel does not hold that part of it, to a session whose second factor is old, and to
 * everybody while the API is switched off; and none of those leaves a changed row behind.
 */
class DailyManagementIsScopedAndAuditedTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    /** What the line of each act holds before and after; `null` in the place of a stamp, which is asked for by what it is. */
    private const LINES = [
        'own_products.draft' => [['state' => null, 'code' => null], ['state' => 'hidden', 'code' => 'NIGHT1']],
        'own_products.words' => [['rewritten' => []], ['rewritten' => ['name']]],
        'own_products.picture' => [['gallery' => '1'], ['gallery' => '2']],
        'own_products.visibility' => [['state' => 'hidden'], ['state' => 'visible']],
        'order_steps.move' => [['status' => 'pending'], ['status' => 'confirmed']],
        'support_issues.status' => [['status' => 'open'], ['status' => 'close']],
        'banners.draft' => [['state' => null], ['state' => 'hidden']],
        'banners.words' => [['rewritten' => []], ['rewritten' => ['title']]],
        'banners.picture' => ['picture', 'picture'],
        'banners.visibility' => [['state' => 'hidden'], ['state' => 'shown']],
        'coupon_drafts.write' => [['state' => null, 'code' => null], ['state' => 'draft', 'code' => 'SPRING10']],
        'campaign_drafts.write' => [['state' => null], ['state' => 'draft']],
        'theme_draft.start' => ['draft_id', 'draft_id'],
        'theme_draft.step' => ['stamp', 'stamp'],
        'theme_starts.begin' => ['draft_id', 'draft_id'],
        'theme_parts.add' => ['stamp', 'stamp'],
        'theme_section.words' => ['stamp', 'stamp'],
        'theme_pictures.keep' => ['picture_id', 'picture_id'],
        'theme_draft.order' => ['stamp', 'stamp'],
        'theme_section.visibility' => ['stamp', 'stamp'],
        'theme_look.write' => ['stamp', 'stamp'],
        'own_products.details' => [['minimum_order_qty' => 1], ['minimum_order_qty' => 2]],
        'own_products.price' => [['price' => '5.000', 'discount' => '0.000', 'discount_type' => 'flat'], ['price' => '4.250', 'discount' => '10.00', 'discount_type' => 'percent']],
        'own_products.stock' => [['stock' => self::STOCK], ['stock' => 15]],
        'offers.draft' => [['state' => null], ['state' => 'draft']],
        'offers.change' => ['end_date', 'end_date'],
        'offers.products' => [['products' => 1], ['products' => 0]],
        'offers.switch' => [['state' => 'draft'], ['state' => 'active']],
        'coupons.change' => ['discount', 'discount'],
        'coupons.switch' => [['state' => 'draft'], ['state' => 'active']],
        'product_sets.draft' => [['state' => null], ['state' => 'draft']],
        'product_sets.change' => ['rules', 'rules'],
        'product_sets.switch' => [['state' => 'draft'], ['state' => 'active']],
        'theme_versions.keep' => ['draft_id', 'draft_id'],
        'theme_publication.publish' => ['web', 'web'],
        'theme_versions.restore' => ['draft_id', 'draft_id'],
        'order_delivery.record' => [['status' => 'pending'], ['status' => 'delivered']],
        'order_cancellation.record' => [['status' => 'pending'], ['status' => 'canceled']],
        'order_rider.appoint' => [['rider_id' => null], ['rider_id' => self::RIDER]],
        'offline_payment.confirm' => [['payment' => 'unpaid'], ['payment' => 'paid']],
        'customer_answers.write' => [['last_id' => 0], ['last_id' => 1]],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        $this->buildWhatSettlingAnOrderNeeds();
    }

    /** @return array<string, array{0: string, 1: string}> the act, and the capability it is behind */
    public static function acts(): array
    {
        $acts = [];
        foreach (DailyManagementRoutes::ACTS as $route => $capability) {
            $act = substr($route, strlen('platform_admin.'));
            $acts[$act] = [$act, $capability];
        }

        return $acts;
    }

    public function test_every_act_has_its_line_declared_here(): void
    {
        $this->assertSame(array_keys(self::acts()), array_keys(self::LINES));
    }

    #[DataProvider('acts')]
    public function test_an_act_is_done_by_a_grant_that_holds_its_capability_alone_and_is_one_line_of_the_trail(string $act, string $capability): void
    {
        $this->prepareFor(act: $act);
        $before = $this->subjects();
        $operator = $this->operator(countries: self::marketsFor(act: $act), capabilities: [$capability]);

        $this->perform(act: $act, token: $operator['token'])->assertOk();

        $this->assertNotSame($before, $this->subjects(), 'something changed, or the refusals below prove nothing');
        $lines = $this->linesOf(act: $act);
        $this->assertCount(1, $lines);
        $this->assertSame([self::MANAGED_MARKET, $operator['admin']['id']], [$lines[0]->market, (int) $lines[0]->admin_id]);
        $context = json_decode((string) $lines[0]->context, true);
        [$was, $is] = self::LINES[$act];
        is_array($was) ? $this->assertSame(array_map(self::inOneOrder(...), [$was, $is]), array_map(self::inOneOrder(...), [$context['before'], $context['after']])) : $this->assertNotSame($context['before'][$was], $context['after'][$is]);
        $this->assertTrue(app(PlatformAdminAuditVerifier::class)->verify()->intact);
    }

    /** MySQL keeps the keys of a JSON column in an order of its own. */
    private static function inOneOrder(array $values): array
    {
        ksort($values);

        return $values;
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_to_a_grant_that_holds_every_capability_but_its_own(string $act, string $capability): void
    {
        $this->assertClosedTo(
            operator: $this->operator(capabilities: array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [$capability]))),
            act: $act,
            code: 'capability_not_allowed',
        );
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_to_a_grant_of_level_one_that_holds_every_capability(string $act): void
    {
        $this->assertClosedTo(operator: $this->operator(level: PlatformAdminGrant::LEVEL_MONITOR), act: $act, code: 'level_not_allowed');
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_to_an_operator_of_another_market(string $act): void
    {
        [$status, $code] = match (true) {
            str_starts_with($act, 'own_products.') && $act !== 'own_products.draft' => [404, 'product_not_found'],
            in_array($act, ['order_steps.move', 'order_delivery.record', 'order_cancellation.record', 'order_rider.appoint', 'offline_payment.confirm'], true) => [404, 'order_not_found'],
            default => [403, 'market_not_allowed'],
        };

        $this->assertClosedTo(operator: $this->operator(countries: ['SA']), act: $act, code: $code, status: $status);
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_to_an_employee_whose_role_does_not_hold_that_part_of_the_panel(string $act): void
    {
        DB::table('admin_roles')->insert(['id' => 40, 'name' => 'Reports only', 'module_access' => json_encode(['report']), 'status' => 1]);

        $this->assertClosedTo(operator: $this->operator(adminOverrides: ['admin_role_id' => 40]), act: $act, code: 'panel_permission_missing');
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_until_the_second_factor_was_proved_minutes_ago(string $act): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);
        $operator = $this->operator(countries: self::marketsFor(act: $act), tokenOverrides: ['mfa_method' => 'totp']);

        $this->assertClosedTo(operator: $operator, act: $act, code: 'step_up_required');

        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $operator['token']))->update(['stepped_up_at' => now()]);
        $this->perform(act: $act, token: $operator['token'])->assertOk();
    }

    /** Three minutes after the proof an ordinary act is still open, and one that changes a price, a stock or the theme customers see is not. */
    #[DataProvider('acts')]
    public function test_the_acts_that_weigh_most_ask_for_the_second_factor_again_sooner(string $act): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);
        $this->prepareFor(act: $act);
        $operator = $this->operator(countries: self::marketsFor(act: $act), tokenOverrides: ['mfa_method' => 'totp', 'stepped_up_at' => now()->subMinutes(3)]);
        $before = $this->subjects();

        $answer = $this->perform(act: $act, token: $operator['token']);

        if (in_array('platform_admin.' . $act, DailyManagementRoutes::WEIGHTY, true)) {
            $answer->assertForbidden()->assertJsonPath('errors.0.code', 'step_up_required')->assertJsonPath('errors.0.within_minutes', 2);
            $this->assertSame($before, $this->subjects());
        } else {
            $answer->assertOk();
        }
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_to_everybody_while_the_api_is_switched_off(string $act): void
    {
        $this->prepareFor(act: $act);
        $operator = $this->operator(countries: self::marketsFor(act: $act));
        $before = $this->subjects();
        config(['gcc.platform_admin.enabled' => false]);

        $this->perform(act: $act, token: $operator['token'])->assertNotFound();

        $this->assertSame($before, $this->subjects());
    }

    #[DataProvider('acts')]
    public function test_an_act_is_not_done_when_the_trail_cannot_take_its_line(string $act): void
    {
        $this->prepareFor(act: $act);
        $operator = $this->operator(countries: self::marketsFor(act: $act));
        $before = $this->subjects();
        DB::table('platform_admin_audit_tail')->delete();

        $this->perform(act: $act, token: $operator['token'])->assertStatus(500);

        $this->assertSame($before, $this->subjects());
    }

    public function test_the_acts_of_an_hour_are_counted_together_and_those_of_another_admin_are_not_in_them(): void
    {
        config(['gcc.platform_admin.acts_per_hour' => 2]);
        $busy = $this->operator();
        $other = $this->operator();

        $this->perform(act: 'support_issues.status', token: $busy['token'])->assertOk();
        $this->perform(act: 'banners.words', token: $busy['token'])->assertOk();
        $refused = $this->perform(act: 'own_products.words', token: $busy['token'])->assertStatus(429);

        $this->assertNotNull($refused->headers->get('Retry-After'));
        $this->assertSame('Rose serum', DB::table('products')->where('id', self::OWN_PRODUCT)->value('name'));
        $this->perform(act: 'own_products.words', token: $other['token'])->assertOk();
        $this->read(token: $busy['token'], path: 'own-products')->assertOk();
    }

    /** The two members of the trail that would name what was written: a text in it would be a copy of the shop's words nobody can take back. */
    public function test_no_word_an_operator_wrote_is_in_the_trail(): void
    {
        $operator = $this->operator();
        foreach (['own_products.words', 'banners.words', 'theme_section.words', 'coupon_drafts.write', 'offers.draft', 'theme_versions.keep'] as $act) {
            $this->perform(act: $act, token: $operator['token'])->assertOk();
        }
        $coupon = ['stamp' => $this->stampOf(rows: 'coupons', id: self::COUPON), 'title' => 'Late summer', 'code' => 'LATE1'] + $this->couponOfTheForm();
        $this->send(token: $operator['token'], path: 'coupons/' . self::COUPON, body: $coupon)->assertOk();

        $trail = DB::table('platform_admin_audit_logs')->pluck('context')->implode(' ');
        foreach (['Rose serum, new', 'Better words', 'Glow more', 'Eid offer', 'Before the feast', 'Spring', 'Late summer'] as $word) {
            $this->assertStringNotContainsString($word, $trail);
        }
    }

    /** A code is how a coupon and a product are told apart, and no person's word: what it was and what it is are both on the trail. */
    public function test_the_code_of_a_coupon_and_of_a_product_is_in_the_trail_as_it_was_and_as_it_is(): void
    {
        $token = $this->operator()['token'];
        foreach (['coupon_drafts.write', 'own_products.draft'] as $act) {
            $this->perform(act: $act, token: $token)->assertOk();
        }
        $this->send(token: $token, path: 'coupons/' . self::COUPON, body: ['stamp' => $this->stampOf(rows: 'coupons', id: self::COUPON), 'code' => 'LATE1'] + $this->couponOfTheForm())->assertOk();
        $this->send(token: $token, path: 'own-products/' . self::OWN_PRODUCT . '/details', body: ['code' => 'ROSE77'])->assertOk();

        $codes = fn (string $act): array => array_map(fn (string $side): ?string => json_decode((string) $this->linesOf(act: $act)[0]->context, true)[$side]['code'] ?? null, ['before', 'after']);
        $this->assertSame([null, 'SPRING10'], $codes('coupon_drafts.write'));
        $this->assertSame([null, 'NIGHT1'], $codes('own_products.draft'));
        $this->assertSame(['WINTER5', 'LATE1'], $codes('coupons.change'));
        $this->assertSame(['ROSE700', 'ROSE77'], $codes('own_products.details'));
    }

    /** @param array{admin: array<string, mixed>, token: string} $operator */
    private function assertClosedTo(array $operator, string $act, string $code, int $status = 403): void
    {
        $this->prepareFor(act: $act);
        $before = $this->subjects();

        $this->perform(act: $act, token: $operator['token'])->assertStatus($status)->assertJsonPath('errors.0.code', $code);

        $this->assertSame($before, $this->subjects(), 'a refused act changes nothing');
        $lines = $this->linesOf(act: $act);
        $this->assertCount(1, $lines, 'a refusal is on the trail, once');
        $this->assertArrayNotHasKey('after', json_decode((string) $lines[0]->context, true));
    }

    /** @return list<object> */
    private function linesOf(string $act): array
    {
        return DB::table('platform_admin_audit_logs')->where('action', $act)->orderBy('id')->get()->all();
    }

    private function subjects(): string
    {
        return json_encode(array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), [...DailyManagementRoutes::TABLES, 'support_tickets', 'support_ticket_convs']), JSON_THROW_ON_ERROR);
    }
}
