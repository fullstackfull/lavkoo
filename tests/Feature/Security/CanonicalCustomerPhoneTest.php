<?php

namespace Tests\Feature\Security;

use App\Services\Identity\CustomerPhone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Feature\Payments\APaidOrderIsFiledWithTheHolderOfItsNumberTest;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsRestCustomerAuthSchema;
use Tests\Support\MethodStatements;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * One customer's phone is one identity, in every spelling and in every market (A2-06).
 *
 * Two things were wrong and they are two criteria of that card.
 *
 * A number with NO country code was read as Saudi, which is the fact for a platform serving one country and the wrong answer five times
 * out of six for a platform serving six: a Kuwaiti customer's own eight-digit number would be judged by the Kingdom's pattern at the one
 * place that decides whether they may have an account. It is attached to the market being SERVED now, and to the default storefront where
 * a request names none, so a Saudi installation answers Saudi Arabia exactly as it always has.
 *
 * And a second account for the same number was refused only by an exact string: `unique:users` compares what was typed, so one phone in
 * three spellings was three customers, and whichever row a later sign-in found first decided which account the person got.
 *
 * `gcc.identity.canonical_phone.checked` ships off and the first test is that with it off two spellings still make two accounts, which is
 * what the platform does today. The last tests are a census of the application's code: every WRITE of a customer's phone, one by one and
 * not file by file, asks who holds the number before it writes it, and names the case that walks its real route in every spelling. So a
 * path added later -- in a file of its own or beside a guarded one -- cannot quietly be the unguarded one.
 */
class CanonicalCustomerPhoneTest extends TestCase
{
    use AddsTheCustomerColumns;
    use BuildsRestCustomerAuthSchema;
    use RestoresLanguageFiles;

    private const REGISTER_URI = '/api/v1/auth/register';

    /** What a path does with a number that is held already. */
    private const REFUSES = 'refuses it';

    private const OPENS_THE_HOLDER = 'signs in to the account that holds it, because the person has just typed back a code that was sent to the number';

    private const FILES_THE_ORDER = 'files the order with the account that holds it, because the money has been taken';

    private const NO_ROUTE = 'refuses it, although no route leads there';

    /**
     * Every write of a customer's phone in the application, by the method it stands in: an account that is opened with a number, and a number
     * that is given to an account that is there.
     *
     * Each says what it does with a number that is held already, where the question is asked when that is not in the method itself -- the form
     * request that validates it, or the callers of a helper that only writes -- and the case that walks its real route.
     *
     * @var array<string, array{string, list<string>, array{class-string, string}|null}>
     */
    private const WRITES = [
        // ---- an account is opened ----
        'app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php::register'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'signUpInTheApp']],
        'app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php::registrationWithOTP'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'signUpInTheAppAfterACode']],
        'app/Http/Controllers/RestAPI/v1/auth/SocialAuthController.php::registrationWithSocialMedia'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'signUpInTheAppAfterAProvider']],
        'app/Http/Controllers/RestAPI/v1/OrderController.php::addNewCustomer' => [
            self::REFUSES,
            [
                'app/Http/Controllers/RestAPI/v1/OrderController.php::place_order',
                'app/Http/Controllers/RestAPI/v1/OrderController.php::placeOrderByOfflinePayment',
            ],
            [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'orderInTheAppForCash'],
        ],
        'app/Http/Controllers/Customer/Auth/RegisterController.php::submitRegisterData' => [
            self::REFUSES,
            ['app/Http/Requests/Web/CustomerRegistrationRequest.php::rules'],
            [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'signUpOnTheWebsite'],
        ],
        'app/Http/Controllers/Customer/Auth/SocialAuthController.php::updateSocialLoginConfirmation'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'signUpOnTheWebsiteAfterAProvider']],
        'app/Http/Controllers/Web/WebController.php::getCashOnDeliveryCheckoutComplete'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'orderOnTheWebsiteForCash']],
        'app/Http/Controllers/Web/WebController.php::getOfflinePaymentCheckoutComplete'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'orderOnTheWebsiteOffline']],
        'app/Http/Controllers/Admin/Customer/CustomerController.php::add' => [
            self::REFUSES,
            ['app/Http/Requests/Admin/CustomerRequest.php::rules'],
            [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'addInTheAdminPanel'],
        ],
        'app/Http/Controllers/Vendor/CustomerController.php::add' => [
            self::REFUSES,
            ['app/Http/Requests/Vendor/CustomerRequest.php::rules'],
            [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'addInTheVendorPanel'],
        ],
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php::customer_store'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'addInTheSellerApp']],
        'app/Http/Controllers/Customer/Auth/CustomerAuthController.php::updateInfoSubmit' => [
            self::OPENS_THE_HOLDER,
            [],
            [ACodeOpensTheAccountThatHoldsTheNumberTest::class, 'test_a_code_signs_in_to_the_account_that_holds_the_number_in_every_spelling'],
        ],
        // No route leads to this one today, so its case gives it one of its own.
        'app/Http/Controllers/Customer/Auth/CustomerAuthController.php::firebaseAuthVerifySubmit' => [
            self::OPENS_THE_HOLDER,
            [],
            [
                ACodeOpensTheAccountThatHoldsTheNumberTest::class,
                'test_a_code_a_page_asked_firebase_for_signs_in_to_the_holder_and_one_it_does_not_accept_signs_in_nobody',
            ],
        ],
        'app/Utils/module-helper.php::digital_payment_place_orders' => [
            self::FILES_THE_ORDER,
            [],
            [APaidOrderIsFiledWithTheHolderOfItsNumberTest::class, 'test_a_paid_order_is_filed_with_the_account_that_holds_the_number_in_every_spelling'],
        ],
        'app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php::registration' => [self::NO_ROUTE, [], null],
        // The address it had is answered by the method of the same name in SocialAuthController, which is registered after it.
        'app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php::registrationWithSocialMedia' => [self::NO_ROUTE, [], null],
        'app/Http/Controllers/RestAPI/v1/auth/PassportAuthController.php::register' => [self::NO_ROUTE, [], null],

        // ---- an account that is there is given a number ----
        'app/Http/Controllers/RestAPI/v1/auth/SocialAuthController.php::update_phone'
            => [self::REFUSES, [], [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'giveTheNumberToAnAccountOfAProvider']],
        'app/Http/Controllers/RestAPI/v1/CustomerController.php::update_profile' => [
            self::REFUSES,
            ['app/Http/Requests/API/v1/UpdateProfileApiRequest.php::rules'],
            [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'changeTheProfileInTheApp'],
        ],
        'app/Http/Controllers/Web/UserProfileController.php::getUserProfileUpdate' => [
            self::REFUSES,
            ['app/Http/Requests/Web/CustomerProfileUpdateRequest.php::rules'],
            [ASecondAccountForOneNumberIsRefusedOnEveryPathTest::class, 'changeTheProfileOnTheWebsite'],
        ],
        'app/Http/Controllers/RestAPI/v1/auth/CustomerAPIAuthController.php::verifyProfileInfo' => [
            self::OPENS_THE_HOLDER,
            [],
            [ACodeInTheAppOpensTheAccountThatHoldsTheNumberTest::class, 'test_a_code_for_the_profile_marks_the_holders_number_as_proved_and_nobody_elses'],
        ],
        'app/Http/Controllers/RestAPI/v1/auth/PhoneVerificationController.php::verify_phone' => [self::NO_ROUTE, [], null],
    ];

    /** The writes of a customer's row that carry the word `phone` and no number anybody could hold. */
    private const WRITES_NO_NUMBER = [
        'app/Http/Controllers/RestAPI/v1/auth/SocialAuthController.php::social_login'
            => 'opens an account without a number, for two providers; the number arrives through `update_phone()`, which asks',
        'app/Services/CustomerAccountDeletionService.php::anonymise' => 'a closed account gives its number up and is left with a mark that is no number',
        'database/seeders/GccStagingSeeder.php::createCustomer' => 'the practice customers of a staging server, each with a number of its own',
    ];

    /** The writes of a phone that is not a customer's. */
    private const WRITES_SOMEBODY_ELSES = [
        'app/Http/Controllers/Payment_Methods/MtnCashPaymentController.php::initiate' => 'the wallet a payment is asked from',
        'app/Http/Controllers/RestAPI/v2/seller/SellerController.php::seller_info_update' => 'a seller',
        'app/Http/Controllers/RestAPI/v2/seller/auth/RegisterController.php::store' => 'a seller',
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManController.php::update' => 'a courier',
        'app/Http/Controllers/RestAPI/v3/seller/EmergencyContactController.php::update' => 'an emergency contact of a shop',
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php::seller_info_update' => 'a seller',
        'app/Http/Controllers/RestAPI/v3/seller/auth/RegisterController.php::store' => 'a seller',
        'app/Library/Payer.php::__construct' => 'the payer handed to a gateway, which is not stored',
    ];

    /** The statements that open a customer's account, by the three ways an account is written. */
    private const OPENS_AN_ACCOUNT = '(?<![A-Za-z\\\\])User::(?:query\(\)->)?'
        . '(?:create|createQuietly|forceCreate|insert\w*|firstOrCreate|updateOrCreate|upsert)\('
        . '|customer(?:Repo|Repository)->(?:add|updateOrCreate|firstOrCreate)\('
        . '|table\([\'"]users[\'"]\)->(?:insert\w*|updateOrInsert|upsert)\(';

    /** The statements that write a phone on a row that is there: in an update, or on the model. */
    private const GIVES_A_NUMBER = '->(?:update|updateWhere|updateQuietly|forceFill|fill)\(.*[\'"]phone[\'"]=>'
        . '|->phone=[^=>]'
        . '|\$(?:user|customer|holder)\[[\'"]phone[\'"]\]=[^=>]';

    /** What asks whether somebody holds a number: the rule of a form, the two lookups of a path, and the account a code opens. */
    private const ASKS = 'new OneAccountPerPhone\(|CustomerPhone::takenBy\(|RegisteredCustomer::under\(|OneTimeCodeNumber::accountItOpens\(';

    /**
     * The files that open a customer's account, which the e-mail half of this card is read against as well ({@see CanonicalCustomerEmailTest}).
     *
     * @return list<string>
     */
    public static function filesThatOpenAnAccount(): array
    {
        $opening = array_keys(self::statementsThatMatch(self::OPENS_AN_ACCOUNT, directories: ['app']));

        return array_values(array_unique(array_map(static fn (string $method): string => Str::before($method, '::'), $opening)));
    }

    /**
     * @param list<string> $directories
     * @return array<string, list<int>>
     */
    private static function writesOfAPhone(array $directories): array
    {
        return self::statementsThatMatch(self::OPENS_AN_ACCOUNT . '|' . self::GIVES_A_NUMBER, directories: $directories);
    }

    /**
     * The methods that hold such a statement, and where each one stands among the method's statements.
     *
     * @param list<string> $directories
     * @return array<string, list<int>>
     */
    private static function statementsThatMatch(string $pattern, array $directories): array
    {
        $found = [];

        foreach (MethodStatements::under($directories, mentioning: '/phone|users/i') as $method => $statements) {
            // What a row is looked up BY is not what is written on it.
            $written = preg_replace('/params:.*?,data:/s', 'data:', $statements);
            $found[$method] = array_keys(preg_grep("~{$pattern}~s", $written));
        }

        return array_filter($found);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildRestCustomerAuthSchema();
        Schema::table('users', function (Blueprint $table) {
            $table->integer('referred_by')->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function readTheNumberAsOneIdentity(): void
    {
        config(['gcc.identity.canonical_phone.checked' => true]);
    }

    private function register(string $phone, string $email = 'first@example.test'): TestResponse
    {
        return $this->postJson(self::REGISTER_URI, [
            'f_name' => 'Layla',
            'l_name' => 'Alharbi',
            'email' => $email,
            'phone' => $phone,
            'password' => 'a-long-enough-password',
        ]);
    }

    /** A row that was written before the column was there, or by something that is not this application. */
    private function anAccountStoredAs(string $phone): int
    {
        return (int) DB::table('users')->insertGetId([
            'f_name' => 'Layla', 'email' => 'held@example.test', 'phone' => $phone,
            'password' => bcrypt('irrelevant'), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function accountsHolding(string ...$phones): int
    {
        return DB::table('users')->whereIn('phone', $phones)->count();
    }

    /** @return array<string, array{0: string, 1: string}> a market and one of its numbers, as a customer of that market writes it */
    public static function sixMarketsAndTheirOwnNumbers(): array
    {
        return [
            'Saudi Arabia' => ['SA', '0551234567'],
            'the Emirates' => ['AE', '0501234567'],
            'Kuwait' => ['KW', '51234567'],
            'Qatar' => ['QA', '31234567'],
            'Bahrain' => ['BH', '31234567'],
            'Oman' => ['OM', '91234567'],
        ];
    }

    public function test_as_it_ships_two_spellings_of_one_number_still_make_two_accounts(): void
    {
        $this->assertFalse(CustomerPhone::isChecked(), 'the switch ships off');

        $this->register('0551234567')->assertOk();
        $this->register('+966551234567', email: 'second@example.test')->assertOk();

        $this->assertSame(2, $this->accountsHolding('0551234567', '+966551234567'), 'today the platform keeps both, and that is what off means');
    }

    public function test_a_number_that_names_no_country_belongs_to_the_market_being_served(): void
    {
        $this->assertSame('SA', CustomerPhone::marketOf('0551234567'), 'the default storefront, which is what a Saudi platform answers');
        $this->assertSame('KW', CustomerPhone::marketOf('51234567', servedMarket: 'KW'));
        $this->assertSame('QA', CustomerPhone::marketOf('31234567', servedMarket: 'QA'));
    }

    public function test_a_number_that_names_its_own_country_belongs_to_that_market_whatever_is_being_served(): void
    {
        $this->assertSame('KW', CustomerPhone::marketOf('+96551234567', servedMarket: 'SA'));
        $this->assertSame('SA', CustomerPhone::marketOf('00966551234567', servedMarket: 'KW'));
        $this->assertSame('OM', CustomerPhone::marketOf('96891234567', servedMarket: 'SA'));
    }

    public function test_a_number_of_a_country_the_platform_has_no_plan_for_is_judged_by_nobody(): void
    {
        $this->assertNull(CustomerPhone::canonical('+447911123456'), 'a British mobile belongs to no market of ours');
        $this->assertNull(CustomerPhone::canonical('+12025550123'));
    }

    #[DataProvider('sixMarketsAndTheirOwnNumbers')]
    public function test_each_market_has_one_canonical_spelling_of_its_own_number(string $market, string $national): void
    {
        $canonical = CustomerPhone::canonical($national, servedMarket: $market);

        $this->assertNotNull($canonical, "{$market} can read its own number");

        $bare = ltrim($national, '0');
        foreach (['+' => '+', '00' => '00', 'bare' => ''] as $spelling) {
            $code = substr($canonical, 1, strlen($canonical) - strlen($bare) - 1);
            $this->assertSame(
                $canonical,
                CustomerPhone::canonical($spelling . $code . $bare, servedMarket: $market),
                'every spelling of it reads as the same number',
            );
        }
    }

    public function test_a_second_account_for_the_same_number_in_another_spelling_is_refused(): void
    {
        $this->readTheNumberAsOneIdentity();
        $this->register('0551234567')->assertOk();

        $this->register('+966551234567', email: 'second@example.test')
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'phone');

        $this->assertSame(1, $this->accountsHolding('0551234567', '+966551234567'));
    }

    /**
     * THE KNOWN LIMIT of an account nobody has read yet, pinned so that it is a fact and not a surprise: a number stored WITH SEPARATORS is
     * not one of the spellings searched for, so a second account for it is still possible.
     *
     * It lasts until the canonical column is there and `gcc:identity:backfill-canonical-phone` has filled it, which is the next test. A
     * suffix scan of the table is not the way out of it: on a live one it is slow AND wrong, because the real duplicate may not be among the
     * rows the scan's limit returns.
     */
    public function test_a_number_stored_with_separators_in_it_is_not_found_and_that_is_written_down(): void
    {
        $this->readTheNumberAsOneIdentity();
        $this->anAccountStoredAs('00966 55 123 4567');

        $this->assertNull(app(CustomerPhone::class)->accountHoldingTheSameNumber('0551234567'));
        $this->assertTrue(
            \App\Services\Fulfillment\Support\SaudiPhone::isSameNumber('00966 55 123 4567', '0551234567'),
            'the comparison itself knows they are one number; what is missing is a way to FIND the row',
        );
    }

    /** The other half of it: the column holds the number itself, so what the row was written with does not matter any more. */
    public function test_once_its_number_has_been_read_into_the_column_it_is_found_whatever_it_was_stored_with(): void
    {
        $this->readTheNumberAsOneIdentity();
        $this->addTheCustomerColumns();

        foreach (['00966 55 123 4567', '+966 (55) 123-4567', '055.123.4567', '٠٥٥ ١٢٣ ٤٥٦٧'] as $stored) {
            DB::table('users')->delete();
            $id = $this->anAccountStoredAs($stored);

            $this->assertNull(app(CustomerPhone::class)->accountHoldingTheSameNumber('0551234567'), "{$stored} has not been read yet");

            Artisan::call('gcc:identity:backfill-canonical-phone', ['--write' => true]);

            $this->assertSame($id, app(CustomerPhone::class)->accountHoldingTheSameNumber('0551234567'), "a row stored as {$stored} is found");
        }
    }

    /** A spelling with no separators is found, whichever of the forms a row was written in. */
    public function test_every_contiguous_spelling_of_a_stored_number_is_found(): void
    {
        $this->readTheNumberAsOneIdentity();
        $phones = app(CustomerPhone::class);

        foreach (['0551234567', '551234567', '+966551234567', '00966551234567', '966551234567', '9660551234567'] as $stored) {
            DB::table('users')->where('email', 'held@example.test')->delete();
            $this->anAccountStoredAs($stored);

            $this->assertNotNull($phones->accountHoldingTheSameNumber('+966551234567'), "a row stored as {$stored} is found");
        }
    }

    public function test_another_subscribers_number_is_not_refused(): void
    {
        $this->readTheNumberAsOneIdentity();
        $this->register('0551234567')->assertOk();

        $this->register('0557654321', email: 'second@example.test')->assertOk();

        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_an_account_is_not_a_duplicate_of_itself(): void
    {
        $this->readTheNumberAsOneIdentity();
        $this->register('0551234567')->assertOk();
        $id = (int) DB::table('users')->where('phone', '0551234567')->value('id');

        $phones = app(CustomerPhone::class);

        $this->assertSame($id, $phones->accountHoldingTheSameNumber('+966551234567'));
        $this->assertNull($phones->accountHoldingTheSameNumber('+966551234567', exceptId: $id));
    }

    public function test_a_number_of_a_country_with_no_plan_never_refuses_a_registration(): void
    {
        $this->readTheNumberAsOneIdentity();
        $this->anAccountStoredAs('+447911123456');

        $this->assertNull(
            app(CustomerPhone::class)->accountHoldingTheSameNumber('+447911123456'),
            'a key nobody can compute must not become a refusal: the exact-string rule is still what refuses it',
        );
    }

    public function test_with_the_switch_off_the_search_is_never_made(): void
    {
        $this->anAccountStoredAs('0551234567');

        DB::enableQueryLog();
        $this->register('+966551234567', email: 'second@example.test')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], array_values(array_filter(
            array_column($queries, 'query'),
            static fn (string $sql): bool => str_contains($sql, 'like'),
        )), 'no suffix search is made while the switch is off');
    }

    // ---- the census: every write of a customer's phone ----

    /**
     * Read from the code and not from the comments ({@see MethodStatements}), so what a file SAYS about the rule does not count. A write in
     * none of the lists fails here, in whichever file it stands: guard it and name the case that walks it, or say why it needs no guard.
     */
    public function test_every_write_of_a_phone_is_in_the_census(): void
    {
        $places = self::writesOfAPhone(directories: ['app', 'Modules', 'database/seeders']);
        $listed = array_keys([...self::WRITES, ...self::WRITES_NO_NUMBER, ...self::WRITES_SOMEBODY_ELSES]);

        $this->assertSame([], array_values(array_diff(array_keys($places), $listed)), 'a write of a phone that is in none of the lists');
        $this->assertSame([], array_values(array_diff($listed, array_keys($places))), 'a listed method that writes no phone any more');

        $ofCustomers = array_diff_key($places, self::WRITES_SOMEBODY_ELSES);
        $this->assertSame(
            ['app/Http/Controllers/RestAPI/v1/auth/SocialAuthController.php::social_login' => 2],
            array_filter(array_map('count', $ofCustomers), static fn (int $writes): bool => $writes > 1),
            'a second write inside a method that has one is a path of its own',
        );
    }

    public function test_every_write_of_a_customers_number_asks_who_holds_it_first(): void
    {
        $code = MethodStatements::under(['app'], mentioning: '/phone/');
        $places = self::writesOfAPhone(directories: ['app']);

        foreach (self::WRITES as $write => [, $askers]) {
            if ($askers === []) {
                $this->assertQuestionsBefore($places[$write], $code[$write], $write);
            }
            foreach ($askers as $asker) {
                $calls = is_subclass_of($this->classOf($asker), FormRequest::class)
                    ? $this->placeOfTheFormIn($write, form: $this->classOf($asker), rules: $code[$asker])
                    : array_keys(preg_grep('/(?:self::|static::|\$this->)' . Str::after($write, '::') . '\(/', $code[$asker]));

                $this->assertQuestionsBefore($calls, $code[$asker], "{$asker}, for {$write}");
            }
        }
    }

    public function test_every_write_of_a_customers_number_names_the_case_that_walks_its_route(): void
    {
        $actions = array_map(static fn ($route): string => ltrim($route->getActionName(), '\\'), Route::getRoutes()->getRoutes());

        foreach (self::WRITES as $write => [$answer, , $walkedBy]) {
            $isRouted = in_array($this->classOf($write) . '@' . Str::after($write, '::'), $actions, true);

            if ($answer === self::NO_ROUTE) {
                $this->assertFalse($isRouted, "a route leads to {$write} now, so it needs a case that walks it");
                continue;
            }
            [$class, $case] = $walkedBy;
            $this->assertTrue(
                method_exists($class, $case) && (str_starts_with($case, 'test_') || in_array($case, array_column($class::everyPath(), 0), true)),
                "{$write} is walked by {$class}::{$case}, which is not a case the suite runs",
            );
        }
    }

    /**
     * Each of these places has a question of its own before it: the second write of a method is not covered by the question of the first.
     *
     * @param list<int> $places
     * @param list<string> $statements
     */
    private function assertQuestionsBefore(array $places, array $statements, string $where): void
    {
        $questions = array_keys(preg_grep('~' . self::ASKS . '~', $statements));
        $findsOrCreates = array_keys(preg_grep('~(?:' . self::ASKS . ').*(?:' . self::OPENS_AN_ACCOUNT . ')~s', $statements));

        $this->assertNotSame([], $places, "{$where} is said to ask who holds the number, and nothing leads from it to the write");
        foreach ($places as $earlierWrites => $place) {
            $before = array_filter(
                $questions,
                static fn (int $question): bool => $question < $place || ($question === $place && in_array($place, $findsOrCreates, true)),
            );
            $this->assertGreaterThan($earlierWrites, count($before), "{$where} writes a number before it asks who holds it");
        }
    }

    /**
     * A form request is asked before the method that takes it is entered, so its rules stand before everything the method does.
     *
     * @param list<string> $rules
     * @return list<int>
     */
    private function placeOfTheFormIn(string $write, string $form, array $rules): array
    {
        foreach ((new ReflectionMethod($this->classOf($write), Str::after($write, '::')))->getParameters() as $parameter) {
            if ((string) $parameter->getType() === $form) {
                return [count($rules)];
            }
        }

        return [];
    }

    private function classOf(string $method): string
    {
        return str_replace(['app/', '.php', '/'], ['App\\', '', '\\'], Str::before($method, '::'));
    }
}
