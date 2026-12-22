<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Rules\OneAccountPerPhone;
use App\Services\Staff\StaffCustomerVisibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An employee who adds a customer whose number is taken is refused, and is shown WHOSE it is only inside the countries they hold (A2-06, GCC-14c).
 *
 * The refusal is the same for everybody. What is added to it is the account, for the person at the platform's own desk who is serving that
 * customer. A customer belongs to no country, so what ties one to an employee's is an order of their own placed there: one placed by a guest
 * whose id happens to be the customer's number is nobody's order, and an order of another country ties them to that country alone.
 *
 * Employee 9 works on the people screens and is held to the countries a case gives them; employee 1 is the master admin. Products: 1 SA, 2 KW.
 */
final class AnEmployeeIsShownWhoseNumberItIsOnlyInsideTheirCountriesTest extends TestCase
{
    use AddsTheCustomerColumns;
    use BuildsStaffReportWorld;
    use RestoresLanguageFiles;

    private const THE_HOLDER = 1;

    private const THE_ACCOUNT = 'Dana Khalil (#1)';

    private const MASTER_ADMIN = 1;

    private const EMPLOYEE = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Event::fake();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildStaffReportTables();
        $this->primeTaxSystemCache();
        $this->addTheCustomerColumns();
        config(['gcc.identity.canonical_phone.checked' => true]);

        DB::table('users')->where('id', self::THE_HOLDER)->update(['f_name' => 'Dana', 'l_name' => 'Khalil', 'phone' => '0551234567']);
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');
        $this->switchStaffScopesOn();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** What the add-a-customer form of the admin panel answers for the holder's number, typed another way. */
    private function whatIsSaidTo(int $employee): string
    {
        $answer = $this->signInAsStaff(adminId: $employee)->postJson(route('admin.customer.add'), [
            'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => 'huda@example.test', 'phone' => '+966 55 123 4567',
        ])->assertStatus(422);

        $this->assertSame(1, DB::table('users')->count(), 'the account is not opened, whoever asks');
        $this->assertSame('phone', $answer->json('errors.0.error_code'));

        return $answer->json('errors.0.message');
    }

    private function assertIsShownTheAccount(bool $shown, int $employee): void
    {
        $refusal = OneAccountPerPhone::alreadyRegistered();

        $this->assertSame($shown ? $refusal . ': ' . self::THE_ACCOUNT : $refusal, $this->whatIsSaidTo($employee));
    }

    public function test_the_master_admin_is_shown_the_account_whatever_it_ordered(): void
    {
        $this->assertIsShownTheAccount(true, employee: self::MASTER_ADMIN);
    }

    public function test_an_employee_who_is_held_to_no_country_is_shown_it_as_the_customer_list_shows_it(): void
    {
        $this->assertIsShownTheAccount(true, employee: self::EMPLOYEE);
    }

    public function test_an_employee_is_shown_a_customer_who_ordered_in_a_country_they_hold(): void
    {
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['SA']);
        $this->insertStaffOrder(id: 101, products: [1]);

        $this->assertIsShownTheAccount(true, employee: self::EMPLOYEE);
    }

    public function test_an_employee_is_told_no_more_than_that_the_number_is_taken_when_the_customer_belongs_to_another_country(): void
    {
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['KW']);
        $this->insertStaffOrder(id: 101, products: [1]);
        $this->insertStaffOrder(id: 102, products: [1, 2]);

        $this->assertIsShownTheAccount(false, employee: self::EMPLOYEE);
    }

    public function test_an_order_of_a_guest_with_the_customers_number_as_their_id_ties_nobody_to_a_country(): void
    {
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['SA']);
        $this->insertStaffOrder(id: 101, products: [1], extra: ['is_guest' => 1]);

        $this->assertIsShownTheAccount(false, employee: self::EMPLOYEE);
    }

    public function test_a_customer_who_has_ordered_nothing_is_nobodys_until_they_do(): void
    {
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['SA', 'KW']);

        $this->assertIsShownTheAccount(false, employee: self::EMPLOYEE);
    }

    public function test_nobody_signed_in_is_shown_nobody(): void
    {
        $this->assertNull(app(StaffCustomerVisibility::class)->labelOf(customerId: self::THE_HOLDER, employee: null));
    }
}
