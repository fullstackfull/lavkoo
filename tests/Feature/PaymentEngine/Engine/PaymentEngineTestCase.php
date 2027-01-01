<?php

namespace Tests\Feature\PaymentEngine\Engine;

use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\TestCase;

abstract class PaymentEngineTestCase extends TestCase
{
    use BuildsPaymentEngineWorld;

    protected function setUp(): void
    {
        parent::setUp();
        CountsWhatWasPaidFor::forget();
        $this->buildThePaymentEngineWorld();
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();
        parent::tearDown();
    }
}
