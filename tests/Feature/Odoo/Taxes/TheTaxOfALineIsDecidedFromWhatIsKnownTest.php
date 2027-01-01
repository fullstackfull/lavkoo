<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxGap;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxRule;
use App\Services\Odoo\Taxes\Data\TaxAnswer;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\TaxDecider;
use Tests\Support\BuildsTaxFiles;
use Tests\TestCase;

/** Every figure was worked out by hand from an invented tax. */
class TheTaxOfALineIsDecidedFromWhatIsKnownTest extends TestCase
{
    use BuildsTaxFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxFiles();
    }

    public function test_a_hundred_and_ten_with_ten_percent_is_a_hundred_and_ten(): void
    {
        $this->taxRule();
        $this->registeredFor();

        $within = $this->answer($this->line());
        $this->assertSame(TaxTreatment::Ordinary, $within->treatment);
        $this->assertMoney('100', $within->net);
        $this->assertMoney('10', $within->tax);

        $without = $this->answer($this->line(['amount' => '100', 'priceIncludesTax' => false]));
        $this->assertMoney('100', $without->net);
        $this->assertMoney('10', $without->tax);
    }

    public function test_a_country_without_a_file_is_not_decided_and_has_no_amount(): void
    {
        $answer = $this->answer($this->line(['country' => 'YY']));

        $this->assertUndecided(TaxGap::NoRule, $answer);
        $this->assertNull($answer->tax);
        $this->assertNull($answer->net);
    }

    public function test_a_rule_that_is_only_proposed_or_switched_off_or_not_approved_decides_nothing(): void
    {
        $this->registeredFor();
        foreach ([['state' => 'proposed'], ['is_on' => false], ['approved_at' => null], ['legal_entity_id' => OdooTaxRule::REGISTER]] as $as) {
            OdooTaxRule::query()->delete();
            $this->taxRule($as);

            $this->assertUndecided(TaxGap::RuleOnlyProposed, $this->answer($this->line()));
        }
    }

    public function test_exempt_zero_and_outside_are_three_things_and_none_of_them_is_not_decided(): void
    {
        $this->registeredFor();
        foreach (['exempt' => TaxTreatment::Exempt, 'zero_rated' => TaxTreatment::ZeroRated, 'outside_scope' => TaxTreatment::OutsideScope] as $value => $treatment) {
            OdooTaxRule::query()->delete();
            $this->taxRule(['treatment' => $value, 'method' => 'none', 'rate' => null]);

            $answer = $this->answer($this->line());
            $this->assertSame($treatment, $answer->treatment);
            $this->assertMoney('110', $answer->net);
            $this->assertMoney('0', $answer->tax);
        }
    }

    public function test_a_registration_that_begins_in_the_middle_of_a_month_counts_from_its_day(): void
    {
        $this->taxRule();
        $this->registeredFor(['state' => 'not_registered', 'begins_on' => '2026-01-01', 'ends_on' => '2026-06-14']);
        $this->registeredFor(['begins_on' => '2026-06-15']);

        $before = $this->answer($this->line(['taxDate' => '2026-06-14']));
        $this->assertSame(TaxTreatment::NotRegistered, $before->treatment);
        $this->assertMoney('110', $before->net);
        $this->assertMoney('10', $this->answer($this->line(['taxDate' => '2026-06-15']))->tax);
    }

    public function test_a_registration_nobody_confirmed_or_still_checked_is_not_known(): void
    {
        $this->taxRule();
        $this->assertUndecided(TaxGap::RegistrationUnknown, $this->answer($this->line()));

        $this->registeredFor(['confirmed_at' => null]);
        $this->assertUndecided(TaxGap::RegistrationUnknown, $this->answer($this->line()));

        $this->registeredFor(['begins_on' => '2026-02-01', 'state' => 'being_checked']);
        $this->assertUndecided(TaxGap::RegistrationUnknown, $this->answer($this->line()));
    }

    public function test_a_country_that_has_no_such_tax_needs_no_registration(): void
    {
        $this->taxRule(['treatment' => 'outside_scope', 'state' => 'does_not_apply', 'method' => 'none', 'rate' => null, 'reason' => 'no such tax']);

        $this->assertSame(TaxTreatment::OutsideScope, $this->answer($this->line())->treatment);
    }

    public function test_a_rate_changes_on_its_day_and_not_before(): void
    {
        $this->registeredFor();
        $this->taxRule(['ends_on' => '2026-06-30']);
        $this->taxRule(['begins_on' => '2026-07-01', 'rate' => '20']);

        $this->assertMoney('10', $this->answer($this->line(['amount' => '100', 'priceIncludesTax' => false, 'taxDate' => '2026-06-30']))->tax);
        $this->assertMoney('20', $this->answer($this->line(['amount' => '100', 'priceIncludesTax' => false, 'taxDate' => '2026-07-01']))->tax);
    }

    public function test_the_narrower_rule_speaks_and_an_unknown_fact_of_it_keeps_the_line_open(): void
    {
        $this->registeredFor();
        $this->taxRule();
        $this->taxRule(['conditions' => ['goods_class' => ['medicine']], 'treatment' => 'zero_rated', 'method' => 'none', 'rate' => null]);

        $this->assertUndecided(TaxGap::FactMissing, $this->answer($this->line()), 'fact_missing:goods_class');
        $this->assertSame(TaxTreatment::ZeroRated, $this->answer($this->line(['facts' => ['goods_class' => 'medicine']]))->treatment);
        $this->assertSame(TaxTreatment::Ordinary, $this->answer($this->line(['facts' => ['goods_class' => 'cosmetics']]))->treatment);
    }

    public function test_two_rules_that_say_the_same_of_one_line_are_a_conflict(): void
    {
        $this->registeredFor();
        $this->taxRule();
        $this->taxRule(['rate' => '12']);

        $this->assertUndecided(TaxGap::RulesConflict, $this->answer($this->line()));
    }

    public function test_goods_that_leave_the_country_are_told_by_where_they_go(): void
    {
        $this->registeredFor();
        $this->taxRule();
        $this->taxRule(['conditions' => ['to' => ['abroad']], 'treatment' => 'zero_rated', 'method' => 'none', 'rate' => null]);

        $this->assertSame(TaxTreatment::ZeroRated, $this->answer($this->line(['facts' => ['to' => 'YY']]))->treatment);
        $this->assertSame(TaxTreatment::Ordinary, $this->answer($this->line(['facts' => ['to' => 'XX']]))->treatment);
    }

    public function test_a_marketplace_nobody_answered_for_is_open_and_one_that_collects_leaves_us_no_tax(): void
    {
        $this->taxRule();
        $this->registeredFor();

        $this->assertUndecided(TaxGap::CollectorUnknown, $this->answer($this->line(['channel' => 'market'])));
        $this->assertUndecided(TaxGap::CollectedTaxUnknown, $this->answer($this->line(['channel' => 'market', 'collectedBy' => 'platform'])));

        $collected = $this->answer($this->line(['channel' => 'market', 'collectedBy' => 'platform', 'collectedTax' => '10']));
        $this->assertSame(TaxTreatment::CollectedByPlatform, $collected->treatment);
        $this->assertMoney('100', $collected->net);
        $this->assertMoney('0', $collected->tax);

        $ours = $this->answer($this->line(['channel' => 'market', 'collectedBy' => 'company']));
        $this->assertSame(TaxTreatment::Ordinary, $ours->treatment);
    }

    public function test_a_price_that_does_not_say_whether_it_holds_the_tax_is_open(): void
    {
        $this->taxRule();
        $this->registeredFor();

        $this->assertUndecided(TaxGap::PriceSideUnknown, $this->answer($this->line(['priceIncludesTax' => null])));
    }

    public function test_every_missing_thing_of_the_question_has_a_name(): void
    {
        foreach (['legalEntityId' => TaxGap::NoCompany, 'country' => TaxGap::NoCountry, 'taxDate' => TaxGap::NoTaxDate, 'decimals' => TaxGap::NoCurrency] as $what => $gap) {
            $this->assertUndecided($gap, $this->answer($this->line([$what => null])));
        }
    }

    public function test_three_decimals_are_rounded_to_three(): void
    {
        $this->registeredFor();
        $this->taxRule(['rate' => '5']);

        // 1.235 / 1.05 = 1.176190…, so the tax is 0.058809… = 0.059.
        $answer = $this->answer($this->line(['amount' => '1.235', 'decimals' => 3]));
        $this->assertMoney('0.059', $answer->tax);
        $this->assertMoney('1.176', $answer->net);
    }

    public function test_many_lines_are_rounded_each_or_together_as_the_rule_says(): void
    {
        $this->registeredFor();
        $lines = array_map(fn (int $number): TaxQuestion => $this->line(['number' => (string) $number, 'amount' => '0.05', 'priceIncludesTax' => false]), range(1, 10));

        // 0.005 a line rounds up to 0.01 ten times; together it is 0.05.
        $this->taxRule();
        $this->assertMoney('0.10', $this->taxOf($lines));

        OdooTaxRule::query()->update(['rounding' => 'document']);
        $this->assertMoney('0.05', $this->taxOf($lines));
    }

    public function test_a_duty_enters_the_base_of_the_tax_on_the_import(): void
    {
        $this->registeredFor();
        $this->taxRule(['tax_kind' => 'customs', 'direction' => 'import', 'rate' => '5', 'enters_next_base' => true, 'sequence' => 10]);
        $this->taxRule(['direction' => 'import', 'sequence' => 20, 'deductible_percent' => '100']);

        // 5 % of 200 is 10; 10 % of 210 is 21.
        [$customs, $consumption] = $this->answers($this->line(['direction' => TaxDirection::Import, 'amount' => '200', 'priceIncludesTax' => false]));
        $this->assertSame(TaxKind::Customs, $customs->kind);
        $this->assertMoney('10', $customs->tax);
        $this->assertMoney('0', $customs->deductible);
        $this->assertMoney('10', $customs->notDeductible);
        $this->assertMoney('21', $consumption->tax);
        $this->assertMoney('21', $consumption->deductible);
    }

    public function test_an_import_whose_duty_is_not_known_has_no_tax_worked_out_on_half_a_base(): void
    {
        $this->registeredFor();
        $this->taxRule(['direction' => 'import', 'deductible_percent' => '100']);

        [$customs, $consumption] = $this->answers($this->line(['direction' => TaxDirection::Import, 'priceIncludesTax' => false]));
        $this->assertUndecided(TaxGap::NoRule, $customs);
        $this->assertUndecided(TaxGap::OtherTaxNotDecided, $consumption);
    }

    public function test_what_may_be_taken_back_of_a_purchase_is_told_apart(): void
    {
        $this->registeredFor();
        $rule = $this->taxRule(['direction' => 'purchase']);
        $line = $this->line(['direction' => TaxDirection::Purchase]);

        $this->assertUndecided(TaxGap::DeductionUnknown, $this->answer($line));

        $rule->update(['deductible_percent' => '40']);
        $answer = $this->answer($line);
        $this->assertMoney('4', $answer->deductible);
        $this->assertMoney('6', $answer->notDeductible);
    }

    public function test_a_company_that_is_not_registered_pays_the_tax_of_a_purchase_and_takes_nothing_back(): void
    {
        $this->registeredFor(['state' => 'not_registered']);
        $this->taxRule(['direction' => 'purchase', 'deductible_percent' => '100']);

        $answer = $this->answer($this->line(['direction' => TaxDirection::Purchase]));
        $this->assertMoney('10', $answer->tax);
        $this->assertMoney('0', $answer->deductible);
        $this->assertMoney('10', $answer->notDeductible);
    }

    public function test_a_service_from_abroad_meets_the_reverse_charge_and_the_withholding_beside_its_price(): void
    {
        $this->registeredFor();
        $this->taxRule(['direction' => 'purchase', 'conditions' => ['from' => ['abroad'], 'subject' => ['service', 'fee']], 'treatment' => 'reverse_charge', 'deductible_percent' => '100']);
        $line = ['direction' => TaxDirection::Purchase, 'subject' => TaxQuestion::SERVICE, 'amount' => '200', 'priceIncludesTax' => false, 'facts' => ['from' => 'YY']];

        [$consumption, $withholding] = $this->answers($this->line($line));
        $this->assertSame(TaxTreatment::ReverseCharge, $consumption->treatment);
        $this->assertMoney('200', $consumption->net);
        $this->assertMoney('20', $consumption->tax);
        $this->assertMoney('20', $consumption->deductible);
        $this->assertUndecided(TaxGap::NoRule, $withholding);

        $this->taxRule(['tax_kind' => 'withholding', 'direction' => 'purchase', 'rate' => '15']);
        $this->assertMoney('30', $this->answers($this->line($line))[1]->tax);
    }

    public function test_a_service_waits_for_the_country_of_its_supplier_and_is_asked_for_withholding_only_from_abroad(): void
    {
        $this->registeredFor();
        $this->taxRule(['direction' => 'purchase', 'deductible_percent' => '100']);
        $this->taxRule(['tax_kind' => 'withholding', 'direction' => 'purchase', 'rate' => '15']);
        $line = fn (?string $from): TaxQuestion => $this->line(['direction' => TaxDirection::Purchase, 'subject' => TaxQuestion::SERVICE, 'amount' => '200', 'priceIncludesTax' => false, 'facts' => ['from' => $from]]);

        $this->assertUndecided(TaxGap::PartyCountryMissing, $this->answers($line(null))[1]);
        $this->assertCount(1, $this->answers($line('XX')));
        $this->assertMoney('30', $this->answers($line('YY'))[1]->tax);

        $this->taxRule(['direction' => 'purchase', 'conditions' => ['from' => ['abroad']], 'treatment' => 'reverse_charge', 'deductible_percent' => '100']);
        $this->assertUndecided(TaxGap::PartyCountryMissing, $this->answers($line(null))[0]);
    }

    public function test_an_excise_the_company_has_a_rule_for_is_asked_of_every_line_that_could_meet_it(): void
    {
        $this->registeredFor();
        $this->taxRule(['sequence' => 20]);
        $this->assertCount(1, $this->answers($this->line()));

        $this->taxRule(['tax_kind' => 'excise', 'method' => 'fixed', 'rate' => '2', 'rate_currency' => 'XXD', 'sequence' => 10, 'enters_next_base' => true, 'conditions' => ['goods_class' => ['drink']]]);
        $this->assertUndecided(TaxGap::OtherTaxNotDecided, $this->answer($this->line()));

        // Three pieces at 2 are 6; the net is what makes net + 6 + 10 % of (net + 6) = 110, which is 94.
        [$consumption, $excise] = $this->answers($this->line(['quantity' => '3', 'facts' => ['goods_class' => 'drink']]));
        $this->assertMoney('94', $consumption->net);
        $this->assertMoney('10', $consumption->tax);
        $this->assertMoney('6', $excise->tax);
        $this->assertCount(1, $this->answers($this->line(['facts' => ['goods_class' => 'soap']])));
    }

    /** @return list<TaxAnswer> */
    private function answers(TaxQuestion $question): array
    {
        return app(TaxDecider::class)->decide($question);
    }

    private function answer(TaxQuestion $question): TaxAnswer
    {
        return $this->answers($question)[0];
    }

    /** @param list<TaxQuestion> $lines */
    private function taxOf(array $lines): string
    {
        return array_reduce(app(TaxDecider::class)->decideAll($lines), static fn (string $sum, array $answers): string => bcadd($sum, $answers[0]->tax, 6), '0');
    }

    private function assertUndecided(TaxGap $gap, TaxAnswer $answer, ?string $missing = null): void
    {
        $this->assertSame(TaxTreatment::NotDecided, $answer->treatment);
        $this->assertSame($gap, $answer->gap);
        $this->assertNull($answer->tax, 'a tax that is not decided is never an amount');
        if ($missing !== null) {
            $this->assertSame($missing, $answer->missing());
        }
    }
}
