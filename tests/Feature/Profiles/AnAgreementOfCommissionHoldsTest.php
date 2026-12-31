<?php

namespace Tests\Feature\Profiles;

use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionMovement;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\ProfileStatement;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Commission\CommissionLines;
use App\Services\Profiles\Commission\CommissionRound;
use App\Services\Profiles\Commission\CommissionRules;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Commission\CommissionStatements;
use App\Services\Profiles\Commission\SecondPerson;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSheets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PDOException;
use Tests\Support\PublicAnswers\WholeShop;

/** Nothing is earned before the owner has it on and a second person agreed, a trial never becomes money, and nobody agrees to what they asked for. */
class AnAgreementOfCommissionHoldsTest extends CommissionTestCase
{
    public function test_a_shop_starts_with_everything_off_and_asks_none_of_the_new_tables(): void
    {
        $this->agreed();
        app(CommissionStage::class)->now();
        DB::enableQueryLog();
        [$order, $a] = $this->theExample();
        $this->oneOfATakenOff($order, $a, 10.5);
        $this->refunded($order, $a);
        $this->assertNull(app(CommissionRound::class)->run());
        $this->assertSame([], preg_grep('/profile_commission|profile_ledger|profile_statements/', array_column(DB::getQueryLog(), 'query')));
        $this->assertSame([0, 0], [ProfileCommissionLine::query()->count(), ProfileLedgerEntry::query()->count()]);
    }

    public function test_without_an_agreement_nobody_earns_anything(): void
    {
        $this->stage(CommissionStage::TRIAL);
        $this->theExample();
        $this->assertSame(0, ProfileCommissionLine::query()->count());
    }

    public function test_real_follows_a_trial_and_an_agreement_and_a_trial_never_becomes_money(): void
    {
        $this->assertRefused(fn () => $this->stage(CommissionStage::REAL));
        $this->stage(CommissionStage::TRIAL);
        $this->assertRefused(fn () => $this->stage(CommissionStage::REAL));
        $this->agreed();
        [$trial] = $this->theExample();
        $this->assertTrue(ProfileCommissionLine::query()->first()->is_trial);
        $this->delivered($trial);
        $this->assertSame(['ready', 'ready'], ProfileCommissionLine::query()->pluck('status')->all());
        $this->assertRefused(fn () => $this->approvedOf($trial));

        $this->stage(CommissionStage::REAL);
        $this->assertSame(0, $this->approvedOf($trial));
        [$real] = $this->theExample();
        $this->assertFalse(ProfileCommissionLine::query()->where('order_id', $real)->first()->is_trial);
        $this->assertSame(0, ProfileLedgerEntry::query()->count());

        $this->stage(CommissionStage::OFF);
        $this->assertSame(CommissionStage::OFF, app(CommissionStage::class)->now());
        $this->theExample();
        $this->assertSame(4, ProfileCommissionLine::query()->count());
    }

    public function test_a_draft_of_the_settings_never_turns_it_on_or_off(): void
    {
        $this->real();
        $this->turnOn(['commission.trial' => null, 'commission.real' => null]);
        $this->assertSame(CommissionStage::REAL, app(CommissionStage::class)->now());
        $sheets = app(ProfileSheets::class);
        $this->assertNotNull($sheets->find('store')->live['commission.real']);
    }

    public function test_an_agreement_counts_from_the_word_of_another_person_and_is_never_edited(): void
    {
        $this->stage(CommissionStage::TRIAL);
        $rule = app(CommissionRules::class)->propose(self::tenPercent(), self::ASKS);
        $this->theExample();
        $this->assertSame(0, ProfileCommissionLine::query()->count());
        $asked = ApprovalRequest::query()->sole();
        $this->assertRefused(fn () => app(SecondPerson::class)->answer($asked, true, Admin::query()->findOrFail(self::ASKS)));
        $this->secondSays(true);
        $this->assertSame(self::ANSWERS, $rule->fresh()->approved_by * 1);

        [$before] = $this->theExample();
        $this->travel(1)->minutes();
        $this->agreed(['percent' => 20], $rule->fresh());
        [$after] = $this->theExample();
        $this->assertSame([[8.1, 5.4], [16.2, 10.8]], [$this->left($before), $this->left($after)]);
        $this->assertSame([1, 2], ProfileCommissionRule::query()->pluck('version')->all());
        foreach ([fn () => $rule->fresh()->update(['percent' => 50]), fn () => $rule->fresh()->delete()] as $act) {
            try {
                $act();
                $this->fail('An agreement was changed.');
            } catch (LogicException) {
                $this->assertSame(10.0, $rule->fresh()->percent);
            }
        }

        app(CommissionRules::class)->propose(['percent' => 90] + self::tenPercent(), self::ASKS, $rule->fresh());
        $this->assertRefused(fn () => app(CommissionRules::class)->propose(['percent' => 80] + self::tenPercent(), self::ASKS, $rule->fresh()));
        $this->secondSays(false);
        [$refused] = $this->theExample();
        $this->assertSame([16.2, 10.8], $this->left($refused));
    }

    public function test_the_narrowest_agreement_wins_and_the_one_with_a_person_before_that_of_all(): void
    {
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['brand_id' => 7, 'category_id' => 3, 'sub_category_id' => 4, 'sub_sub_category_id' => 0]);
        $this->stage(CommissionStage::TRIAL);
        $earns = fn (): float => $this->left($this->sold([[1, 100]])[0])[0];
        $says = fn (array $rule): ProfileCommissionRule => $this->agreed($rule);

        $says(['percent' => 1]);
        $this->assertSame(1.0, $earns());
        $says(['percent' => 2, 'scope' => 'type', 'scope_id' => $this->noor->type_id]);
        $this->assertSame(2.0, $earns());
        $says(['percent' => 3, 'scope' => 'category', 'scope_id' => 3]);
        $this->assertSame(3.0, $earns());
        $says(['percent' => 4, 'scope' => 'category', 'scope_id' => 4]);
        $this->assertSame(4.0, $earns());
        $says(['percent' => 5, 'scope' => 'brand', 'scope_id' => 7]);
        $this->assertSame(5.0, $earns());
        $says(['percent' => 6, 'scope' => 'product', 'scope_id' => WholeShop::IN_HOUSE_PRODUCT]);
        $this->assertSame(6.0, $earns());
        $says(['percent' => 7, 'scope' => 'profile', 'profile_id' => $this->noor->id]);
        $this->assertSame(7.0, $earns());
        $list = $this->noor->collections()->create(['kind' => 'picks', 'title' => 'Picks'])->id;
        DB::table('profile_collection_products')->insert(['collection_id' => $list, 'product_id' => WholeShop::IN_HOUSE_PRODUCT]);
        $says(['percent' => 8, 'scope' => 'list', 'scope_id' => $list, 'profile_id' => $this->noor->id]);
        $this->assertSame(8.0, $earns());
        $says(['percent' => 50, 'scope' => 'product', 'scope_id' => WholeShop::PRODUCT, 'profile_id' => $this->noor->id]);
        $says(['percent' => 50, 'storefront_country' => 'KW', 'profile_id' => $this->noor->id, 'scope' => 'profile']);
        $says(['percent' => 50, 'starts_at' => now()->addDay(), 'profile_id' => $this->noor->id, 'scope' => 'profile']);
        $says(['percent' => 50, 'ends_at' => now()->subDay(), 'profile_id' => $this->noor->id, 'scope' => 'profile']);
        $this->assertSame(8.0, $earns());
        $says(['kind' => 'none', 'scope' => 'product', 'scope_id' => WholeShop::IN_HOUSE_PRODUCT, 'profile_id' => $this->noor->id]);
        $this->assertSame([], $this->left($this->sold([[1, 100]])[0]), 'an agreement on nothing is an agreement');
    }

    public function test_the_kinds_of_an_agreement_their_bounds_and_what_they_are_taken_of(): void
    {
        $this->stage(CommissionStage::TRIAL);
        $rule = null;
        $earns = function (array $values) use (&$rule): array {
            $this->travel(1)->minutes();
            $rule = $this->agreed($values, $rule);

            return $this->left($this->theExample()[0]);
        };
        $this->assertSame([4.0, 2.0], $earns(['kind' => 'each', 'percent' => 0, 'fixed_amount' => 2, 'currency' => 'SAR']));
        $this->assertSame([6.0, 4.0], $earns(['kind' => 'order', 'percent' => 0, 'fixed_amount' => 10, 'currency' => 'SAR']));
        $this->assertSame([14.1, 9.4], $earns(['kind' => 'mixed', 'fixed_amount' => 10, 'currency' => 'SAR']));
        $this->assertSame([8.0, 6.0], $earns(['min_amount' => 6, 'max_amount' => 8, 'currency' => 'SAR']));
        $this->assertSame([81.0, 54.0], $earns(['kind' => 'each', 'fixed_amount' => 500, 'currency' => 'SAR']), 'never more than the goods');
        $this->assertSame([9.0, 6.0], $earns(['base' => 'before_coupon']));
        $this->assertSame([9.0, 6.0], $earns(['base' => 'with_tax']));
        $this->assertSame([0.0, 0.0], $earns(['kind' => 'order', 'fixed_amount' => 10, 'currency' => 'KWD']));
        $this->assertSame(['other_currency', 'nothing'], array_values(ProfileCommissionLine::query()->latest('id')->first()->only(['notice', 'status'])));
    }

    public function test_steps_are_reached_by_what_was_approved_in_the_month(): void
    {
        $this->real(['kind' => 'steps', 'percent' => 0, 'currency' => 'SAR', 'steps' => [['from' => 0, 'percent' => 5], ['from' => 100, 'percent' => 8]]]);
        [$first] = $this->sold([[1, 100]]);
        $this->assertSame([5.0], $this->left($first));
        $this->delivered($first);
        $this->approvedOf($first);
        [$second] = $this->sold([[1, 100]]);
        $this->assertSame([[5.0], [8.0]], [$this->left($first), $this->left($second)]);
    }

    public function test_nobody_earns_by_their_own_goods_and_what_a_stopped_person_brought_waits(): void
    {
        $this->real();
        $this->noor->update(['seller_id' => WholeShop::SHOP_ID]);
        $this->assertSame([], $this->left($this->theExample(['seller_is' => 'seller', 'seller_id' => WholeShop::SHOP_ID])[0]));
        $this->assertCount(2, $this->left($this->theExample(['seller_is' => 'seller', 'seller_id' => WholeShop::OTHER_SHOP_ID])[0]));

        $this->noor->update(['status' => PublicProfile::SUSPENDED]);
        [$order] = $this->theExample();
        $this->delivered($order);
        $this->assertSame([['held', 'person_stopped']], ProfileCommissionLine::query()->where('order_id', $order)->get()->map(static fn (ProfileCommissionLine $line): array => [$line->status, $line->held_for])->unique()->values()->all());
        $this->assertSame(0, $this->approvedOf($order));
    }

    public function test_a_line_is_ready_when_the_days_are_over_and_nobody_wants_to_send_it_back(): void
    {
        $this->real();
        [$order, $a] = $this->theExample();
        $state = static fn (): array => ProfileCommissionLine::query()->orderBy('id')->pluck('status')->all();
        $this->delivered($order, days: 1);
        $this->assertSame(['waiting', 'waiting'], $state());
        $this->shop->row('refund_requests', WholeShop::CUSTOMER, ['id' => 900, 'order_id' => $order, 'order_details_id' => $a, 'status' => 'pending', 'amount' => 1, 'images' => []]);
        $this->travel(60)->days();
        app(CommissionLines::class)->followTheOrder($order);
        $this->assertSame(['held', 'ready'], $state());

        $lines = app(CommissionLines::class);
        $second = ProfileCommissionLine::query()->latest('id')->first()->id;
        $lines->hold($second, 'Looks odd', self::ASKS);
        $lines->followTheOrder($order);
        $this->assertSame(['held', 'held'], $state());
        $lines->letGo($second, self::ASKS);
        $this->assertSame(['held', 'ready'], $state());
        $lines->refuse($second, 'Not agreed', self::ASKS);
        $lines->followTheOrder($order);
        $this->assertSame(['held', 'refused'], $state());
        $this->assertSame(0, $this->approvedOf($order));
        $this->assertTheBooksAddUp();
    }

    public function test_a_statement_needs_another_person_twice_and_moves_no_money(): void
    {
        $this->real();
        [$order] = $this->theExample();
        $this->delivered($order);
        $this->approvedOf($order);
        $wallets = fn (): array => array_map(static fn (string $table): array => DB::table($table)->get()->all(), ['seller_wallets', 'admin_wallets', 'vendor_ledger_entries', 'wallet_transactions', 'order_transactions']);
        $before = $wallets();
        $statements = app(CommissionStatements::class);

        $statement = $statements->draw($this->noor, 'SAR', 0, self::ASKS);
        $this->assertRefused(fn () => $statements->draw($this->noor, 'SAR', 0, self::ASKS));
        $this->assertRefused(fn () => $statements->writeThatItWasPaid($statement->fresh(), now(), 'x', self::ASKS));
        $this->assertRefused(fn () => app(SecondPerson::class)->answer(ApprovalRequest::query()->latest('id')->first(), true, Admin::query()->findOrFail(self::ASKS)));
        $this->secondSays(true);
        $statements->writeThatItWasPaid($statement->fresh(), now(), 'By the bank', self::ASKS);
        $this->assertSame(['approved', 13.5], [$statement->fresh()->status, $this->owed()]);
        $this->secondSays(false);
        $this->assertNull($statement->fresh()->paid_on);
        $statements->writeThatItWasPaid($statement->fresh(), now(), 'By the bank', self::ASKS);
        $this->secondSays(true);
        $this->assertSame(['paid', 0.0], [$statement->fresh()->status, $this->owed()]);
        $statements->paymentDecided($statement->id, true, self::ANSWERS);
        $this->assertSame(1, ProfileLedgerEntry::query()->where('type', 'paid')->count());
        $this->assertEquals($before, $wallets());
        $this->assertRefused(fn () => $statements->cancel($statement->fresh()));
    }

    public function test_goods_that_come_back_after_a_statement_was_drawn_make_it_say_too_much(): void
    {
        $this->real();
        [$order, , $b] = $this->theExample();
        $this->delivered($order);
        $this->approvedOf($order);
        $statements = app(CommissionStatements::class);
        $statement = $statements->draw($this->noor, 'SAR', 0, self::ASKS);
        $this->assertFalse($statements->saysTooMuch($statement));
        $this->refunded($order, $b);
        $this->assertTrue($statements->saysTooMuch($statement));
        $statements->cancel($statement);
        $this->assertSame(0, ApprovalRequest::query()->where('status', 'pending')->count());
        $this->assertSame(8.1, $statements->draw($this->noor, 'SAR', 0, self::ASKS)->to_pay);
        $this->assertSame(['cancelled', 'draft'], ProfileStatement::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_an_amount_entered_by_hand_waits_for_another_person(): void
    {
        $this->real();
        $statements = app(CommissionStatements::class);
        $statements->enter($this->noor, 'campaign_fee', 300, 'SAR', 'The film of March', self::ASKS);
        $this->assertSame(0.0, $this->owed());
        $this->secondSays(true);
        $statements->enter($this->noor, 'correction', -50, 'SAR', 'Counted twice', self::ASKS);
        $this->secondSays(true);
        $statements->enter($this->noor, 'bonus', 1000, 'SAR', 'No', self::ASKS);
        $this->secondSays(false);
        $this->assertSame(250.0, $this->owed());
        $this->assertSame(250.0, $statements->draw($this->noor, 'SAR', 0, self::ASKS)->fees);
    }

    public function test_the_nightly_round_writes_what_a_door_missed_and_says_what_it_cannot_explain(): void
    {
        $this->real();
        [$missed] = $this->theExample(write: false);
        [$cancelled] = $this->theExample();
        [$returned, , $b] = $this->theExample();
        [$changed, $a] = $this->theExample();
        DB::table('orders')->where('id', $cancelled)->update(['order_status' => 'canceled']);
        $this->shop->row('refund_requests', WholeShop::CUSTOMER, ['id' => 901, 'order_id' => $returned, 'order_details_id' => $b, 'status' => 'refunded', 'amount' => 60, 'images' => []]);
        DB::table('order_details')->where('id', $a)->update(['price' => 500]);

        $did = app(CommissionRound::class)->run();
        $this->assertSame([2, 2, 1], [$did['written'], $did['cancelled'], $did['refunded']]);
        $this->assertSame([[8.1, 5.4], [0.0, 0.0], [8.1, 0.0], [8.1, 5.4]], array_map($this->left(...), [$missed, $cancelled, $returned, $changed]));
        $this->assertCount(2, $did['differences']);
        $this->assertStringContainsString("order $changed", $did['differences'][0]);

        DB::table('order_details')->where('id', $a)->update(['price' => 50]);
        $again = app(CommissionRound::class)->run();
        $this->assertSame([0, 0, 0, 0, []], [$again['written'], $again['cancelled'], $again['refunded'], $again['counted'], $again['differences']]);
        DB::table('profile_commission_lines')->where('order_id', $missed)->limit(1)->update(['amount' => 99]);
        $this->assertNotSame([], app(CommissionRound::class)->run()['differences']);
    }

    public function test_the_migration_goes_back_while_nothing_is_kept_and_never_after(): void
    {
        $migration = require database_path('migrations/2027_05_04_100000_give_people_a_commission_and_books_of_their_own.php');
        $migration->down();
        $this->assertSame([false, false], [Schema::hasTable('profile_commission_lines'), Schema::hasColumn('profile_order_credits', 'share_percent')]);
        $migration->up();
        $migration->up();
        $this->real();
        $this->theExample();
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_a_wait_that_grew_too_long_costs_the_order_nothing_and_a_deadlock_takes_all_of_it(): void
    {
        $this->real();
        $says = null;
        $seen = 0;
        // Each line is read once it stands, so the second time the first one is whole and the second one half.
        ProfileCommissionLine::retrieved(static function () use (&$says, &$seen): void {
            $says !== null && ++$seen === 2 && throw new PDOException($says);
        });
        $note = static fn (int $order): bool => (bool) DB::table('orders')->where('id', $order)->update(['order_note' => 'Written with the order']);

        $says = 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction';
        [$order] = DB::transaction(function () use ($note): array {
            $sold = $this->theExample();
            $note($sold[0]);

            return $sold;
        });
        $this->assertSame([2, 'Written with the order'], [$seen, DB::table('orders')->where('id', $order)->value('order_note')]);
        $this->assertSame([0, 0], [ProfileCommissionLine::query()->count(), ProfileCommissionMovement::query()->count()], 'the first line went back with the second');
        $says = null;
        $this->assertGreaterThan(0, app(CommissionRound::class)->run()['written'], 'the nightly round writes it');

        [$says, $seen] = ['SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction', 0];
        $this->expectExceptionMessage('Deadlock found');
        DB::transaction(fn (): array => $this->theExample());
    }

    private function assertRefused(callable $act): void
    {
        try {
            $act();
        } catch (ProfileRefusedException $refused) {
            $this->assertNotSame('', $refused->getMessage());

            return;
        }
        $this->fail('It was let through.');
    }
}
