<?php

namespace Tests\Feature\Pos;

use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsPosSchema;

/**
 * What a till's panel says about the customer at the counter, on a session that has no cart yet.
 *
 * `getCustomerDataFromSessionForPOS` answers the two things every point-of-sale screen's header shows: the customer's name and their row.
 * It reads `SessionKey::CURRENT_USER`, the cart key, which is `walk-in-customer-<n>` or `saved-customer-<id>` -- and which is UNSET until
 * the panel has made its first cart.
 *
 * The method was declared five times. `Admin|Vendor\POS\CartController` carry the hardened reading, with the reason in the code: on a
 * fresh session `Str::contains(null, ...)` is false, so the unhardened version falls into the saved-customer branch and raises "Undefined
 * array key 2" out of `explode(null)[2]` -- the panel cannot load at all. `Admin|Vendor\POS\POSController` were the unhardened reading, and
 * `Admin\POS\POSOrderController` held a third variant that NO route and no other method called.
 *
 * So the fix was made once and left in one of three copies, which is the family this round has closed eight times over. These statements
 * drive every live copy over the four states a session can be in -- no key, a walk-in key, a saved customer, and a saved customer whose row
 * has since been deleted -- so no copy can be hardened alone again.
 */
final class AFreshTillSessionShowsAWalkInCustomerTest extends PosTillTestCase
{
    use BuildsPosSchema;

    private const SAVED_CUSTOMER = 91;

    /** @return array<string, array{0: string, 1: string}> */
    public static function theCopiesAScreenReads(): array
    {
        return [
            'the admin cart screen' => ['App\Http\Controllers\Admin\POS\CartController', self::ADMIN_TILL],
            'the admin till screen' => ['App\Http\Controllers\Admin\POS\POSController', self::ADMIN_TILL],
            'the vendor cart screen' => ['App\Http\Controllers\Vendor\POS\CartController', self::VENDOR_TILL],
            'the vendor till screen' => ['App\Http\Controllers\Vendor\POS\POSController', self::VENDOR_TILL],
        ];
    }

    /** @return array<string, mixed> */
    private function askTheScreenWhoIsAtTheCounter(string $controller, string $till): array
    {
        $this->actingAtTill($till);
        $instance = app($controller);

        return Closure::bind(
            fn (): array => $this->getCustomerDataFromSessionForPOS(),
            $instance,
            $controller,
        )();
    }

    private function givenASavedCustomer(): void
    {
        DB::table('users')->insert([
            'id' => self::SAVED_CUSTOMER,
            'f_name' => 'Noura',
            'l_name' => 'Al Qasim',
            'phone' => '0551234591',
            'email' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[DataProvider('theCopiesAScreenReads')]
    public function test_a_session_with_no_cart_yet_is_a_walk_in_customer(string $controller, string $till): void
    {
        $answer = $this->askTheScreenWhoIsAtTheCounter($controller, $till);

        $this->assertSame('Walk-In Customer', $answer['currentCustomer'], 'a till whose session holds no cart key shows the walk-in customer its panel defaults to');
        $this->assertArrayHasKey('currentCustomerData', $answer);
    }

    #[DataProvider('theCopiesAScreenReads')]
    public function test_a_walk_in_cart_is_a_walk_in_customer(string $controller, string $till): void
    {
        $this->givenCartAtTill($till, []);

        $answer = $this->askTheScreenWhoIsAtTheCounter($controller, $till);

        $this->assertSame('Walk-In Customer', $answer['currentCustomer']);
    }

    #[DataProvider('theCopiesAScreenReads')]
    public function test_a_saved_customers_cart_names_that_customer(string $controller, string $till): void
    {
        $this->givenASavedCustomer();
        $this->givenCartAtTill($till, [], customerId: self::SAVED_CUSTOMER);

        $answer = $this->askTheScreenWhoIsAtTheCounter($controller, $till);

        $this->assertStringContainsString('Noura', (string) $answer['currentCustomer'], 'the header names the customer the cart belongs to');
        $this->assertSame(self::SAVED_CUSTOMER, (int) $answer['currentCustomerData']['id']);
    }

    #[DataProvider('theCopiesAScreenReads')]
    public function test_a_cart_whose_customer_has_been_deleted_does_not_raise(string $controller, string $till): void
    {
        $this->givenCartAtTill($till, [], customerId: self::SAVED_CUSTOMER);

        $answer = $this->askTheScreenWhoIsAtTheCounter($controller, $till);

        $this->assertArrayHasKey('currentCustomer', $answer, 'a cart naming a customer who is gone still answers the screen something');
    }

    /** The third variant answered no screen: no route reached it and nothing called it. */
    public function test_the_read_is_declared_only_where_a_screen_reads_it(): void
    {
        $declaredBy = [];

        foreach ([
            'app/Http/Controllers/Admin/POS/CartController.php',
            'app/Http/Controllers/Admin/POS/POSController.php',
            'app/Http/Controllers/Admin/POS/POSOrderController.php',
            'app/Http/Controllers/Vendor/POS/CartController.php',
            'app/Http/Controllers/Vendor/POS/POSController.php',
            'app/Http/Controllers/Vendor/POS/POSOrderController.php',
        ] as $file) {
            if (str_contains((string) file_get_contents(base_path($file)), 'function getCustomerDataFromSessionForPOS')) {
                $declaredBy[] = $file;
            }
        }

        $this->assertSame([
            'app/Http/Controllers/Admin/POS/CartController.php',
            'app/Http/Controllers/Admin/POS/POSController.php',
            'app/Http/Controllers/Vendor/POS/CartController.php',
            'app/Http/Controllers/Vendor/POS/POSController.php',
        ], $declaredBy, 'the read is declared where no screen calls it');
    }
}
