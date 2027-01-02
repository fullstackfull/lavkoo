<?php

namespace Tests\Feature\Odoo\Engine;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Routing\Route as Address;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Costs, margins, bills and bank lines stand on these pages. No seller, creator or customer reaches one, whichever part adds the next address. */
class EveryPageOfOdooIsForThePanelAloneTest extends TestCase
{
    /** Odoo itself calls it, with a secret of its own; the answer says nothing. */
    private const FOR_ODOO = ['notices'];

    /** @return array<string, Address> */
    private function addresses(): array
    {
        $ofOdoo = [];
        foreach (Route::getRoutes()->getRoutes() as $address) {
            if (preg_match('/odoo/i', $address->uri() . ' ' . $address->getActionName()) === 1) {
                $ofOdoo[implode('|', $address->methods()) . ' ' . $address->uri()] = $address;
            }
        }

        return $ofOdoo;
    }

    public function test_every_address_asks_for_an_employee_with_the_module(): void
    {
        $addresses = $this->addresses();
        $this->assertGreaterThan(100, count($addresses));

        $open = [];
        foreach ($addresses as $name => $address) {
            $asks = $address->gatherMiddleware();
            if (!in_array('admin', $asks, true) || !in_array('module:operational_costs', $asks, true)) {
                $open[] = $name;
            }
        }
        $this->assertSame([], array_values(array_filter($open, static fn (string $name): bool => preg_match('/' . implode('|', self::FOR_ODOO) . '/', $name) !== 1)));
        $this->assertLessThanOrEqual(count(self::FOR_ODOO), count($open));
    }

    public function test_a_seller_and_a_customer_who_are_signed_in_are_sent_away_from_each(): void
    {
        foreach (['seller' => new Seller(), 'customer' => new User()] as $guard => $person) {
            $person->forceFill(['id' => 7, 'status' => 'approved', 'is_active' => 1]);
            foreach ($this->addresses() as $name => $address) {
                // One that names a row looks for it in the database first, and there is none here. That it asks for an employee is proved above.
                if (!in_array('GET', $address->methods(), true) || $address->parameterNames() !== []) {
                    continue;
                }
                $answer = $this->actingAs($person, $guard)->get('/' . preg_replace('/\{[^}]+\}/', '1', $address->uri()));
                $this->assertContains($answer->getStatusCode(), [302, 401, 403, 404], "$guard reached $name");
            }
        }
    }
}
