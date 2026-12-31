<?php

namespace Tests\Feature\Profiles;

use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Commission\CommissionLines;
use App\Services\Profiles\Commission\CommissionRules;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Commission\SecondPerson;
use App\Services\Profiles\ProfileSettings;
use App\Utils\OrderManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** A shop whose people earn something, with two administrators, orders written as the checkout writes them, and the example of the study in it. */
abstract class CommissionTestCase extends ProfilesOfTheWholeShopTestCase
{
    protected const ASKS = 1;
    protected const ANSWERS = 2;

    protected PublicProfile $noor;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        foreach (['order_details', 'orders', 'refund_requests', 'order_status_histories', 'order_edit_histories', 'order_discount_shares', 'approval_decisions', 'approval_requests'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('admins')->where('id', self::ANSWERS)->exists() || DB::table('admins')->insert(['id' => self::ANSWERS, 'name' => 'Second', 'email' => 'second@example.com'] + (array) DB::table('admins')->find(1));
        DB::table('admins')->whereIn('id', [self::ASKS, self::ANSWERS])->update(['admin_role_id' => 1, 'status' => 1]);
        $this->noor = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor']);
        $this->turnOn();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function stage(string $to): void
    {
        app(CommissionStage::class)->turn($to, self::ASKS);
        app(ProfileSettings::class)->forget();
    }

    /** From an agreement to real money, as the owner would go. */
    protected function real(array $rule = []): ProfileCommissionRule
    {
        $rule = $this->agreed($rule);
        $this->stage(CommissionStage::TRIAL);
        $this->stage(CommissionStage::REAL);

        return $rule;
    }

    /** @param array<string, mixed> $values */
    protected function agreed(array $values = [], ?ProfileCommissionRule $insteadOf = null): ProfileCommissionRule
    {
        $rule = app(CommissionRules::class)->propose($values + self::tenPercent(), self::ASKS, $insteadOf);
        $this->secondSays(true);

        return $rule->fresh();
    }

    protected static function tenPercent(): array
    {
        return ['scope' => 'shop', 'scope_id' => 0, 'kind' => 'percent', 'percent' => 10, 'base' => 'paid_goods'];
    }

    /** The other administrator answers what was asked last. */
    protected function secondSays(bool $agrees): void
    {
        app(SecondPerson::class)->answer(ApprovalRequest::query()->where('status', 'pending')->latest('id')->firstOrFail(), $agrees, Admin::query()->findOrFail(self::ANSWERS));
    }

    /**
     * An order as the checkout leaves it.
     *
     * @param list<array{0: float, 1: float, 2: float, 3: float}> $lines quantity, price, discount and tax of each
     * @param array<int, int>|null $credits person => part, or Noor alone
     * @return list<int> the order and the numbers of its lines
     */
    protected function sold(array $lines, float $coupon = 0, ?array $credits = null, array $more = [], string $currency = 'SAR', bool $write = true): array
    {
        $order = max(100500, (int) DB::table('orders')->max('id')) + 1;
        $this->shop->row('orders', WholeShop::CUSTOMER, $more + [
            'id' => $order, 'customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 0, 'order_status' => 'pending', 'payment_status' => 'unpaid', 'discount_amount' => $coupon, 'coupon_code' => $coupon > 0 ? 'NOOR' : null,
            'discount_type' => $coupon > 0 ? 'coupon_discount' : null, 'refer_and_earn_discount' => 0, 'shipping_cost' => 5, 'extra_discount' => 0, 'extra_discount_type' => null, 'seller_is' => 'admin', 'seller_id' => 1, 'order_type' => 'default_type',
            'currency_code' => $currency, 'storefront_country' => 'SA', 'legal_entity_id' => null, 'entity_snapshot' => null,
            'shipping_address_data' => ['contact_person_name' => 'Whoever Bought It', 'phone' => '+966509998877', 'address' => 'The Street Behind The Palms 7'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ids = array_map(fn (array $line): int => $this->line($order, ...$line), $lines);
        foreach ($credits ?? [$this->noor->id => 100] as $profile => $part) {
            DB::table('profile_order_credits')->insert(['order_id' => $order, 'profile_id' => $profile, 'basis' => 'link', 'days' => 30, 'share_percent' => $part, 'created_at' => now()]);
        }
        $write && app(CommissionLines::class)->write($order);

        return [$order, ...$ids];
    }

    protected function line(int $order, float $qty, float $price, float $discount = 0, float $tax = 0, int $product = WholeShop::IN_HOUSE_PRODUCT): int
    {
        $id = (int) DB::table('order_details')->max('id') + 1;
        $this->shop->row('order_details', WholeShop::CUSTOMER, ['id' => $id, 'order_id' => $order, 'product_id' => $product, 'seller_id' => 1, 'seller_is' => 'admin', 'product_details' => [], 'qty' => $qty, 'price' => $price, 'discount' => $discount, 'tax' => $tax, 'included_tax' => 0, 'tax_model' => 'exclude', 'bundle_discount' => 0, 'refund_request' => 0]);

        return $id;
    }

    /** The order of the study: A two at 50 with 10 off, B one at 60, ten in the hundred of tax, a code of 15, delivery 5. */
    protected function theExample(array $more = [], ?array $credits = null, bool $write = true): array
    {
        return $this->sold([[2, 50, 10, 9], [1, 60, 0, 6]], coupon: 15, credits: $credits, more: $more, write: $write);
    }

    protected function refunded(int $order, int $line, ?float $amount = null): int
    {
        $whole = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $line)['total_refundable_amount'];
        $id = (int) DB::table('refund_requests')->max('id') + 1;
        $this->shop->row('refund_requests', WholeShop::CUSTOMER, ['id' => $id, 'order_id' => $order, 'order_details_id' => $line, 'status' => 'refunded', 'amount' => $amount ?? $whole, 'images' => []]);
        app(CommissionLines::class)->afterARefund($id, $order);

        return $id;
    }

    /** One of A is taken off and the discount and tax with it. */
    protected function oneOfATakenOff(int $order, int $a, float $coupon): int
    {
        DB::table('order_details')->where('id', $a)->update(['qty' => 1, 'discount' => 5, 'tax' => 4.5]);
        DB::table('orders')->where('id', $order)->update(['discount_amount' => $coupon]);
        $edit = (int) DB::table('order_edit_histories')->max('id') + 1;
        $this->shop->row('order_edit_histories', WholeShop::CUSTOMER, ['id' => $edit, 'order_id' => $order]);
        app(CommissionLines::class)->afterAnEdit($order, $edit);

        return $edit;
    }

    /** Delivered and paid, and all the days gone by in which the goods might come back. */
    protected function delivered(int $order, int $days = 60): void
    {
        DB::table('orders')->where('id', $order)->update(['order_status' => 'delivered', 'payment_status' => 'paid', 'updated_at' => now()]);
        $this->shop->row('order_status_histories', WholeShop::CUSTOMER, ['order_id' => $order, 'status' => 'delivered', 'created_at' => now()]);
        $this->travel($days)->days();
        app(CommissionLines::class)->followTheOrder($order);
    }

    protected function approvedOf(int $order): int
    {
        return app(CommissionLines::class)->approve(ProfileCommissionLine::query()->where('order_id', $order)->pluck('id')->all(), self::ASKS);
    }

    /** @return list<float> what is left of each line of the order, for one person */
    protected function left(int $order, ?PublicProfile $of = null): array
    {
        return ProfileCommissionLine::query()->where(['order_id' => $order, 'profile_id' => ($of ?? $this->noor)->id])->orderBy('order_details_id')->get()->map(static fn (ProfileCommissionLine $line): float => $line->left())->all();
    }

    protected function owed(?PublicProfile $to = null): float
    {
        return (float) ProfileLedgerEntry::query()->where('profile_id', ($to ?? $this->noor)->id)->latest('id')->value('balance_after');
    }

    /** What is left of every line is the sum of its movements, and what is owed the sum of the entries. */
    protected function assertTheBooksAddUp(): void
    {
        foreach (ProfileCommissionLine::query()->get() as $line) {
            $this->assertEqualsWithDelta($line->left(), (float) $line->movements()->sum('amount_change'), 0.00005, "line $line->id");
            $this->assertEqualsWithDelta($line->baseLeft(), (float) $line->movements()->sum('base_change'), 0.00005, "base of line $line->id");
        }
        foreach (ProfileLedgerEntry::query()->orderBy('id')->get()->groupBy(static fn (ProfileLedgerEntry $entry): string => "$entry->profile_id:$entry->legal_entity_id:$entry->currency") as $chain) {
            $balance = 0.0;
            foreach ($chain as $entry) {
                $this->assertEqualsWithDelta($balance += $entry->change(), $entry->balance_after, 0.00005, "entry $entry->id");
            }
        }
    }
}
