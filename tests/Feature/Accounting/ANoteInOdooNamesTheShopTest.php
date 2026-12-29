<?php

namespace Tests\Feature\Accounting;

use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\OperationalCostEntry;
use App\Services\Accounting\Odoo\OdooDraftBuilder;
use App\Services\OperationalCosts\CostLedger;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesOperationalCostData;
use Tests\TestCase;

/** The note an accountant reads in Odoo said in every shop that the entry is one of the platform's ledger, by the platform's name, which nobody there has heard of (DEF-PORT-220). */
class ANoteInOdooNamesTheShopTest extends TestCase
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use CreatesOperationalCostData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        cache()->flush();
        DB::table('business_settings')->insert(['type' => 'company_name', 'value' => 'Dar Al Ghadir']);
        $this->mapOdooComponent(CostComponent::Shipping->value);
    }

    public function test_the_note_of_an_entry_and_of_what_takes_it_back_names_the_shop(): void
    {
        $charge = $this->recordCost(CostState::Actual, '24.50', CostComponent::Shipping, '2026-11-10', []);
        $reversal = app(CostLedger::class)->reverse($charge, adminId: 1, reason: 'the carrier withdrew the charge');

        $this->assertStringStartsWith("Dar Al Ghadir ledger entry #{$charge->id} (", $this->noteOf($charge));
        $this->assertStringStartsWith("Dar Al Ghadir ledger entry #{$reversal->id} (", $this->noteOf($reversal));
        $this->assertStringContainsString("This entry reverses Dar Al Ghadir ledger entry #{$charge->id},", $this->noteOf($reversal));
        $this->assertStringNotContainsStringIgnoringCase('lavkoo', $this->noteOf($reversal));
    }

    private function noteOf(OperationalCostEntry $entry): string
    {
        return (string) app(OdooDraftBuilder::class)->forCostEntry($entry, $this->odooPreflight())->draft->narration;
    }
}
