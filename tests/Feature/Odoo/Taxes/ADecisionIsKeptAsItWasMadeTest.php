<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxRule;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxSwitches;
use Illuminate\Support\Collection;
use Tests\Support\BuildsTaxFiles;
use Tests\TestCase;

class ADecisionIsKeptAsItWasMadeTest extends TestCase
{
    use BuildsTaxFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxFiles();
    }

    public function test_a_company_that_has_it_off_gets_no_row_and_no_answer_and_nothing_waits(): void
    {
        $this->taxRule();
        $this->registeredFor();

        $this->assertCount(0, $this->desk()->ask([$this->line()]));
        $this->assertCount(0, $this->giveBack('55'));
        $this->assertNull($this->desk()->heldBecause(self::COMPANY, 'order', '1'));
        $this->assertSame(0, OdooTaxDecision::query()->count());
    }

    public function test_a_switch_of_one_company_opens_nothing_for_another(): void
    {
        $this->taxesAreOn(2);

        $this->assertCount(0, $this->desk()->ask([$this->line()]));
        $this->assertCount(1, $this->desk()->ask([$this->line(['legalEntityId' => 2])]));
        $this->assertFalse(app(TaxSwitches::class)->isOn(TaxSwitches::HOLD, 2));
    }

    public function test_the_same_line_asked_ten_times_is_one_row_and_a_later_rate_does_not_touch_it(): void
    {
        $this->sold();
        OdooTaxRule::query()->update(['rate' => '90']);
        for ($again = 0; $again < 9; $again++) {
            $row = $this->desk()->ask([$this->line()])->sole();
        }

        $this->assertSame(1, OdooTaxDecision::query()->count());
        $this->assertMoney('10', $row->tax);
        $this->assertSame('10.00000000', $row->rule['rate']);
    }

    public function test_half_given_back_is_fifty_and_five_by_the_old_rate(): void
    {
        $this->sold();
        OdooTaxRule::query()->update(['rate' => '90']);

        $half = $this->giveBack('55')->sole();
        $this->assertMoney('50', $half->net);
        $this->assertMoney('5', $half->tax);
        $this->assertSame('10.00000000', $half->rule['rate']);
        $this->assertSame($half->id, $this->giveBack('55')->sole()->id);
        $this->assertSame(2, OdooTaxDecision::query()->count());
    }

    public function test_parts_given_back_one_after_another_add_up_to_the_tax_and_never_to_more(): void
    {
        $this->sold(['amount' => '10', 'decimals' => 3]);
        $parts = ['3.333', '3.333', '3.334'];
        $rows = collect($parts)->map(fn (string $amount, int $index): OdooTaxDecision => $this->giveBack($amount, (string) $index)->sole());

        // 10 / 1.1 leaves 0.909 of tax.
        $this->assertMoney('0.909', $rows->reduce(static fn (string $sum, OdooTaxDecision $row): string => bcadd($sum, $row->tax, 6), '0'));
        $this->assertMoney('9.091', $rows->reduce(static fn (string $sum, OdooTaxDecision $row): string => bcadd($sum, $row->net, 6), '0'));

        $more = $this->giveBack('0.001', 'more')->sole();
        $this->assertSame(TaxTreatment::NotDecided, $more->treatment);
        $this->assertSame('more_than_the_original', $more->missing);
        $this->assertNull($more->tax);
    }

    public function test_what_was_not_decided_when_sold_is_not_decided_when_given_back(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->desk()->ask([$this->line()]);

        $this->assertSame('original_not_decided', $this->giveBack('55')->sole()->missing);
    }

    public function test_an_open_line_is_decided_once_what_was_missing_is_known(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        $this->assertSame('tax_never_asked', $this->desk()->heldBecause(self::COMPANY, 'order', '1'));

        $open = $this->desk()->ask([$this->line()])->sole();
        $this->assertNull($open->tax);
        $this->assertSame('no_rule', $this->desk()->heldBecause(self::COMPANY, 'order', '1'));

        $this->taxRule();
        $this->registeredFor();
        $decided = $this->desk()->ask([$this->line()])->sole();
        $this->assertSame($open->id, $decided->id);
        $this->assertMoney('10', $decided->tax);
        $this->assertNull($this->desk()->heldBecause(self::COMPANY, 'order', '1'));
    }

    public function test_only_the_document_that_is_open_waits(): void
    {
        $this->sold();
        $this->taxesAreOn(self::COMPANY, TaxSwitches::HOLD);
        $this->desk()->ask([$this->line(['id' => '2', 'country' => 'YY'])]);

        $this->assertNull($this->desk()->heldBecause(self::COMPANY, 'order', '1'));
        $this->assertSame('no_rule', $this->desk()->heldBecause(self::COMPANY, 'order', '2'));
    }

    public function test_a_changed_order_comes_with_a_version_and_the_old_answer_is_set_aside_and_kept(): void
    {
        $this->sold(['version' => '1']);
        $this->desk()->ask([$this->line(['version' => '2', 'amount' => '220'])]);

        $this->assertSame(2, OdooTaxDecision::query()->count());
        $standing = OdooTaxDecision::query()->standing()->sole();
        $this->assertSame('2', $standing->ref_version);
        $this->assertMoney('20', $standing->tax);
        $this->assertMoney('10', $this->giveBack('110')->sole()->tax);
    }

    public function test_a_note_given_after_its_days_says_so_and_is_still_worked_out(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->taxRule(['correction_days' => 14]);
        $this->registeredFor();
        $this->desk()->ask([$this->line()]);

        $this->assertFalse($this->giveBack('11', 'a', '2026-06-29')->sole()->facts['is_late']);
        $this->assertTrue($this->giveBack('11', 'b', '2026-06-30')->sole()->facts['is_late']);
    }

    /** @param array<string, mixed> $as */
    private function sold(array $as = []): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->taxRule();
        $this->registeredFor();
        $this->desk()->ask([$this->line($as)]);
    }

    /** @return Collection<int, OdooTaxDecision> */
    private function giveBack(string $amount, string $refund = '7', string $day = '2026-08-01'): Collection
    {
        return $this->desk()->giveBack(
            legalEntityId: self::COMPANY,
            original: new LocalRef(type: 'order', id: '1', line: '1'),
            correction: new LocalRef(type: 'refund', id: $refund, line: '1'),
            amount: $amount,
            taxDate: $day,
        );
    }

    private function desk(): TaxDesk
    {
        return app(TaxDesk::class);
    }
}
