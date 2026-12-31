<?php

namespace Tests\Feature\Payments;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Profiles\ProfilesOfTheWholeShopTestCase;

/** A new shop has no row for Paymera or MTN Cash. Where it sells in a money they take, the page offers their form and the first save makes the row. */
class AGatewayNobodySetUpIsSetUpFromThePanelTest extends ProfilesOfTheWholeShopTestCase
{
    private const PAGE = '/admin/third-party/payment-method';

    protected function setUp(): void
    {
        parent::setUp();
        $this->startSession();
        DB::table('addon_settings')->whereIn('key_name', ['paymera', 'mtn_cash'])->delete();
    }

    public function test_the_form_is_offered_where_the_money_fits_and_looking_stores_nothing(): void
    {
        $this->asTheOwner()->get(self::PAGE)->assertOk()->assertDontSee('id="mtn_cash-form"', false);

        $this->sellInPounds();
        $page = $this->asTheOwner()->get(self::PAGE)->assertOk();

        foreach (['paymera' => ['terminal_id', 'username', 'token'], 'mtn_cash' => ['serial', 'api_url', 'terminal_id', 'activation_code']] as $gateway => $fields) {
            $page->assertSee("id=\"$gateway-form\"", false);
            foreach ($fields as $field) {
                $page->assertSee("id=\"gateway-key-$gateway-$field\"", false);
            }
        }
        $this->assertSame(0, Setting::query()->whereIn('key_name', ['paymera', 'mtn_cash'])->count());
    }

    public function test_the_first_save_makes_one_row_and_the_second_keeps_it(): void
    {
        $this->sellInPounds();
        $form = ['gateway' => 'paymera', 'mode' => 'test', 'status' => 1, 'gateway_title' => 'Paymera', 'terminal_id' => '14', 'username' => 'the-shop', 'token' => 'a-token'];

        foreach (['14', '15'] as $terminal) {
            $this->asTheOwner()->put(route('admin.third-party.payment-method.addon-payment-set'), ['terminal_id' => $terminal] + $form)->assertRedirect()->assertSessionHasNoErrors();
        }

        $row = Setting::query()->where('key_name', 'paymera')->sole();
        $this->assertSame(1, $row->is_active);
        $this->assertSame('payment_config', $row->settings_type);
        $this->assertSame('15', $row->live_values['terminal_id']);
    }

    public function test_it_is_not_switched_on_before_its_keys_are_there(): void
    {
        $this->sellInPounds();

        $this->asTheOwner()->post(route('admin.third-party.payment-method.payment-status'), ['key_name' => 'mtn_cash', 'status' => 1])->assertRedirect();

        $this->assertSame(0, Setting::query()->where('key_name', 'mtn_cash')->count());
    }

    private function sellInPounds(): void
    {
        DB::table('currencies')->where('code', 'SYP')->exists()
            ? DB::table('currencies')->where('code', 'SYP')->update(['status' => 1])
            : DB::table('currencies')->insert(['name' => 'Syrian Pound', 'symbol' => 'SYP', 'code' => 'SYP', 'exchange_rate' => '13000', 'status' => 1]);
        cache()->flush();
    }
}
