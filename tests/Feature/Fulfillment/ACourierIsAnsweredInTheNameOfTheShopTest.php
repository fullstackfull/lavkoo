<?php

namespace Tests\Feature\Fulfillment;

use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsCourierWebhookWorld;
use Tests\TestCase;

/** Delivery Syria was answered that its report is recorded "in" the platform, by a name no shop goes by but the first (DEF-PORT-221). */
class ACourierIsAnsweredInTheNameOfTheShopTest extends TestCase
{
    use BuildsCourierWebhookWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheTablesTheCourierWebhookReads();
        $this->buildTheTablesOnlyTheCourierWebhookWrites();
        DB::table('business_settings')->insert(['type' => 'company_name', 'value' => 'SY Cosmetics']);
        $this->switchTheCourierIntegrationOn();
    }

    public function test_a_report_that_is_recorded_and_one_of_an_order_nobody_knows_are_both_answered_by_the_shop(): void
    {
        $this->aParcelDispatchedThroughUs(orderId: $this->anOrderTheCourierCarries(status: 'confirmed'));

        $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), $this->courierHeaders())
            ->assertOk()->assertJsonPath('message', 'Order status recorded successfully in SY Cosmetics');
        $this->postJson(self::COURIER_ADDRESS, $this->courierReport(reference: 'NOBODY-KNOWS'), $this->courierHeaders())
            ->assertNotFound()->assertJsonPath('message', 'Order not found in SY Cosmetics');
    }
}
