<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\TaxModule\app\Http\Requests\TaxUpdateRequest;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/** Every market set up from the panel brings a "VAT" of its own. The rate of each can be changed; no tax can take the name of another. */
class ATaxKeepsItsNameAndChangesItsRateTest extends TestCase
{
    use BuildsTaxReportWorld;

    public function test_the_rate_of_one_of_two_taxes_of_one_name_is_changed(): void
    {
        $this->buildTaxReportWorld();
        $kuwait = DB::table('taxes')->insertGetId(['name' => 'VAT', 'tax_rate' => 5, 'is_active' => 1]);

        $this->assertSame([], $this->refusedFor(['id' => $kuwait, 'name' => 'VAT', 'tax_rate' => 6]));
        $this->assertSame(['name'], $this->refusedFor(['id' => $kuwait, 'name' => DB::table('taxes')->where('id', self::MUNICIPALITY_FEE)->value('name'), 'tax_rate' => 6]));
        $this->assertSame(['name'], $this->refusedFor(['id' => 0, 'name' => 'VAT', 'tax_rate' => 6]));
    }

    /** @return list<string> the fields the form is sent back for */
    private function refusedFor(array $form): array
    {
        return Validator::make(data: $form, rules: TaxUpdateRequest::create(uri: '/', method: 'POST', parameters: $form)->rules())->errors()->keys();
    }
}
