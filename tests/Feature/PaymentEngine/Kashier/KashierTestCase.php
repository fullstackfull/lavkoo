<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use Illuminate\Support\Facades\Schema;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\PaysThroughKashier;

abstract class KashierTestCase extends PaymentEngineTestCase
{
    use PaysThroughKashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = $this->aShopWithKashier();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');
        parent::tearDown();
    }
}
