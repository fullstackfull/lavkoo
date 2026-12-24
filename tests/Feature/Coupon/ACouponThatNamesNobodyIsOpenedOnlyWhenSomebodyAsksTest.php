<?php

namespace Tests\Feature\Coupon;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;

/**
 * The coupons stored with no answer to "whose is it" are listed, opened and given back by one command (owner-register decision §3.19, m:430),
 * where the decision used to hand over an SQL statement.
 */
class ACouponThatNamesNobodyIsOpenedOnlyWhenSomebodyAsksTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCouponOwnershipWorld();
        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();
        DB::table('coupons')->delete();
    }

    public function test_the_command_lists_and_writes_nothing_until_it_is_told_to(): void
    {
        $this->coupon(id: 1, type: 'first_order', customer: null);
        $this->coupon(id: 2, type: 'discount_on_purchase', customer: null);

        $this->assertSame(0, $this->ask());

        $this->assertStringContainsString('CODE1', $this->output);
        $this->assertStringNotContainsString('CODE2', $this->output);
        $this->assertStringContainsString('1 more name no customer although their form asks for one', $this->output);
        $this->assertNull($this->customerOf(1));
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_only_the_types_that_ask_for_no_customer_are_opened_and_each_leaves_a_line(): void
    {
        $this->coupon(id: 1, type: 'first_order', customer: null);
        $this->coupon(id: 2, type: 'discount_on_purchase', customer: null);
        $this->coupon(id: 3, type: 'free_delivery', customer: null);
        $this->coupon(id: 4, type: 'first_order', customer: 9);

        $this->assertSame(0, $this->ask(['--write' => true, '--reason' => 'the owner asked']));

        $this->assertSame([1 => 0, 2 => null, 3 => null, 4 => 9], $this->everyCustomer());
        $line = DB::table('audit_logs')->get()->sole();
        $this->assertSame(['coupon.opened_to_everybody', '1'], [$line->action, (string) $line->subject_id]);
        $this->assertSame('the owner asked', json_decode($line->context, true)['reason']);

        $this->ask(['--write' => true, '--reason' => 'again']);
        $this->assertSame(1, DB::table('audit_logs')->count(), 'a second run answered a coupon that had its answer');
    }

    public function test_what_it_opened_is_given_back_and_a_coupon_edited_since_is_left_alone(): void
    {
        $this->coupon(id: 1, type: 'first_order', customer: null);
        $this->coupon(id: 2, type: 'first_order', customer: null);
        $this->coupon(id: 3, type: 'first_order', customer: 0);
        $this->travelTo('2026-06-01 10:00:00');
        $this->ask(['--write' => true, '--reason' => 'the owner asked']);
        DB::table('coupons')->where('id', 2)->update(['title' => 'Edited by its seller', 'updated_at' => '2026-06-02 08:00:00']);

        $this->assertSame(0, $this->ask(['--put-back' => true, '--reason' => 'it was a mistake']));

        $this->assertSame([1 => null, 2 => 0, 3 => 0], $this->everyCustomer());
        $this->assertSame('2026-01-05 09:00:00', (string) DB::table('coupons')->where('id', 1)->value('updated_at'));
        $this->assertStringContainsString('1 coupons are as they were. 1 were changed since', $this->output);

        $this->ask(['--put-back' => true, '--reason' => 'twice']);
        $this->assertStringContainsString('0 coupons are as they were', $this->output);

        $this->travelTo('2026-06-03 10:00:00');
        $this->ask(['--write' => true, '--reason' => 'after all']);
        $this->ask(['--put-back' => true, '--reason' => 'and back']);
        $this->assertSame([1 => null, 2 => 0, 3 => 0], $this->everyCustomer(), 'the second round is given back by its own line');
    }

    public function test_it_is_refused_without_a_reason_and_without_a_line_on_the_trail(): void
    {
        $this->coupon(id: 1, type: 'first_order', customer: null);

        $this->assertSame(1, $this->ask(['--write' => true]));
        $this->assertSame(1, $this->ask(['--write' => true, '--put-back' => true, '--reason' => 'both']));
        $this->assertNull($this->customerOf(1));

        Schema::drop('audit_logs');
        $this->assertSame(1, $this->ask(['--write' => true, '--reason' => 'the owner asked']));
        $this->assertNull($this->customerOf(1), 'a coupon was opened and nothing could ever put it back');
    }

    private string $output = '';

    /** @param array<string, mixed> $options */
    private function ask(array $options = []): int
    {
        $code = Artisan::call('coupons:open-to-everybody', $options);
        $this->output = Artisan::output();

        return $code;
    }

    private function coupon(int $id, string $type, ?int $customer): void
    {
        DB::table('coupons')->insert([
            'id' => $id, 'code' => 'CODE' . $id, 'title' => 'Coupon ' . $id, 'coupon_type' => $type, 'customer_id' => $customer,
            'created_at' => '2026-01-05 09:00:00', 'updated_at' => '2026-01-05 09:00:00',
        ]);
    }

    private function customerOf(int $id): ?int
    {
        return $this->everyCustomer()[$id];
    }

    /** @return array<int, int|null> */
    private function everyCustomer(): array
    {
        return DB::table('coupons')->orderBy('id')->pluck('customer_id', 'id')->map(static fn ($customer): ?int => $customer === null ? null : (int) $customer)->all();
    }
}
