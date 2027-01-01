<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Models\Odoo\OdooScopeRow;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

/**
 * The journeys of a purchase against the laboratory, a real Odoo with invented data (`docs/odoo/lab/README.md`). Left out where none runs:
 *
 *     scripts/odoo-lab/lab.sh where 19.0 > lab.json
 *     ODOO_LAB_WHERE=lab.json vendor/bin/phpunit tests/Feature/Odoo/Purchases/AgainstARealOdooTest.php
 */
class AgainstARealOdooTest extends JourneysOfAPurchaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $file = getenv('ODOO_LAB_WHERE');
        if ($file === false || !is_file($file)) {
            $this->markTestSkipped('No laboratory: see docs/odoo/lab/README.md.');
        }
        OdooScopeRow::query()->delete();
        Http::swap(new Factory());
        $this->standOn(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
    }
}
