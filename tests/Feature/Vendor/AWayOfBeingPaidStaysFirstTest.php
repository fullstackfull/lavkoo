<?php

namespace Tests\Feature\Vendor;

use App\Http\Controllers\Admin\ThirdParty\WithdrawalMethodController;
use App\Models\WithdrawalMethod;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffReportWorld;
use Tests\TestCase;

/** The way of being paid that is shown first: it can be neither switched off nor unseated by itself, the page is told so, and saving its form leaves it first. */
class AWayOfBeingPaidStaysFirstTest extends TestCase
{
    use BuildsStaffReportWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffReportTables();
        Schema::dropIfExists('withdrawal_methods');
        Schema::create('withdrawal_methods', function (Blueprint $table) {
            $table->id();
            $table->string('method_name');
            $table->text('method_fields');
            foreach (['is_default', 'is_active', 'vendor_status', 'customer_status'] as $column) {
                $table->boolean($column)->default(false);
            }
            $table->timestamps();
        });
        foreach ([['id' => 1, 'is_default' => 1, 'is_active' => 1], ['id' => 2, 'is_default' => 0, 'is_active' => 1], ['id' => 3, 'is_default' => 0, 'is_active' => 0]] as $way) {
            DB::table('withdrawal_methods')->insert($way + [
                'method_name' => 'Way ' . $way['id'], 'vendor_status' => 1,
                'method_fields' => json_encode([['input_type' => 'number', 'input_name' => 'account_number', 'placeholder' => 'As in your bank', 'is_required' => 1]]),
            ]);
        }
    }

    public function test_a_switch_that_changed_nothing_does_not_say_it_did(): void
    {
        $switched = fn (string $action, int $id): array => app(WithdrawalMethodController::class)->{$action}(new Request(['id' => $id]))->getData(true);

        $this->assertTrue($switched('updateStatus', 1)['fail'], 'the first way is not switched off');
        $this->assertTrue($switched('updateDefaultStatus', 1)['fail'], 'nor does it leave its place to nobody');
        $this->assertTrue($switched('updateDefaultStatus', 3)['fail'], 'a way that is not offered is not shown first');
        $this->assertSame([1 => 1, 2 => 0, 3 => 0], $this->first());

        $this->assertFalse($switched('updateDefaultStatus', 2)['fail']);
        $this->assertSame([1 => 0, 2 => 1, 3 => 0], $this->first());
        $this->assertFalse($switched('updateStatus', 1)['fail'], 'and the one before can be switched off now');
    }

    public function test_the_form_of_the_first_way_says_that_it_is_first_although_its_box_is_shut(): void
    {
        $form = fn (int $id): string => view('admin-views.vendor.partials._payout-fields', ['method' => WithdrawalMethod::query()->find($id), 'errors' => new \Illuminate\Support\ViewErrorBag()])->render();

        $this->assertStringContainsString('<input type="hidden" name="is_default" value="1">', $form(1));
        $this->assertStringNotContainsString('<input type="hidden" name="is_default"', $form(2));
        $this->assertStringContainsString('value="account number"', $form(2), 'a line is read as words, as it was written');
    }

    private function first(): array
    {
        return DB::table('withdrawal_methods')->orderBy('id')->pluck('is_default', 'id')->map(static fn ($is): int => (int) $is)->all();
    }
}
