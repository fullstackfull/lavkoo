<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Rules\OneAccountPerPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A second account for the same canonical number is refused in every creation path (A2-06).
 *
 * One customer holds a Saudi mobile, stored with a space and a dash in it. Every route of the platform that opens an account, or that gives
 * one its number, is then walked with that number in the ways people type it: with `+966`, with `00966`, with the leading zero and without
 * it, with separators, and in Arabic digits. Each of them refuses, in the sentence it already refuses a taken number with; no account
 * is added, nobody is signed in, nobody but the platform's own staff is told whose the number is, and the account that holds it is left
 * exactly as it was.
 *
 * Every path is walked a second time with a number nobody has, and THERE it does open an account: so what refused it was the number. And a
 * third time with the switch off, where it opens the second account as it does today. A fourth time somebody else takes the number, and then
 * the e-mail address, after the form has asked and before the account is written: the key of the register refuses it, in the same sentence.
 *
 * Which paths there are is not this file's to say: {@see CanonicalCustomerPhoneTest} reads every write of a customer's phone out of the
 * application's code and names the case that covers it. A path where a one-time code proved the number signs in to the holder instead
 * ({@see ACodeOpensTheAccountThatHoldsTheNumberTest}, {@see ACodeInTheAppOpensTheAccountThatHoldsTheNumberTest}), a payment that has already
 * been taken files its order with them ({@see \Tests\Feature\Payments\APaidOrderIsFiledWithTheHolderOfItsNumberTest}), and a checkout that has
 * not reached its payment yet is stopped before it ({@see \Tests\Feature\Checkout\ATakenNumberIsRefusedBeforeThePaymentTest}).
 */
final class ASecondAccountForOneNumberIsRefusedOnEveryPathTest extends CustomerAccountPathsTestCase
{
    private const HOLDER = 71;

    private const HOLDERS_NAME = 'Dana Khalil';

    private const AS_IT_IS_STORED = '055 123-4567';

    private const SPELLINGS = ['+966551234567', '00966551234567', '0551234567', '551234567', '966551234567', '055-123 4567', '٠٥٥١٢٣٤٥٦٧'];

    private const A_NUMBER_NOBODY_HAS = '+966559876543';

    /** A customer who has an account already, opened through a provider, and no number on it. */
    private const WITHOUT_A_NUMBER = 72;

    private const TEMPORARY_TOKEN = 'temporary-token-of-the-account-without-a-number';

    private const GUEST = 7001;

    protected function setUp(): void
    {
        parent::setUp();

        config(['gcc.identity.canonical_phone.checked' => true]);
        (require database_path('migrations/2026_12_28_100200_create_customer_registration_claims_table.php'))->up();
        User::query()->forceCreate([
            'id' => self::HOLDER, 'f_name' => 'Dana', 'l_name' => 'Khalil', 'name' => self::HOLDERS_NAME, 'email' => 'dana@example.test',
            'phone' => self::AS_IT_IS_STORED, 'password' => bcrypt('irrelevant'), 'is_active' => 1,
        ]);
    }

    // ---- the paths, each by the method below that walks it ----

    /** @return array<string, array{string}> */
    public static function everyPathThatOpensAnAccount(): array
    {
        return [
            'the app: sign-up' => ['signUpInTheApp'],
            'the app: sign-up after a code' => ['signUpInTheAppAfterACode'],
            'the app: sign-up after a provider' => ['signUpInTheAppAfterAProvider'],
            'the app: a cash order with an account' => ['orderInTheAppForCash'],
            'the app: an offline order with an account' => ['orderInTheAppOffline'],
            'the app: a cash order with a billing address alone' => ['orderInTheAppForCashWithABillingAddress'],
            'the app: an offline order with a billing address alone' => ['orderInTheAppOfflineWithABillingAddress'],
            'the website: sign-up' => ['signUpOnTheWebsite'],
            'the website: sign-up after a provider' => ['signUpOnTheWebsiteAfterAProvider'],
            'the website: a cash order with an account' => ['orderOnTheWebsiteForCash'],
            'the website: an offline order with an account' => ['orderOnTheWebsiteOffline'],
            'the admin panel: a customer added by the platform\'s staff' => ['addInTheAdminPanel'],
            'the vendor panel: a customer added at the till' => ['addInTheVendorPanel'],
            'the seller app: a customer added at the till' => ['addInTheSellerApp'],
        ];
    }

    #[DataProvider('everyPathThatOpensAnAccount')]
    public function test_a_second_account_for_the_number_is_refused_and_a_first_one_is_opened(string $path): void
    {
        $holder = $this->theHoldersRow();

        foreach (self::SPELLINGS as $typed) {
            $answer = $this->{$path}($typed);

            $this->assertRefusesTheNumber($answer, $typed);
            $this->assertNamesTheHolderToNobodyButTheStaff($answer, isTheStaff: $path === 'addInTheAdminPanel');
            $this->assertFalse(auth('customer')->check(), "{$typed} signed somebody in to an account they have not proved to be theirs");
            $this->assertStringNotContainsString('token', (string) $answer->getContent(), "{$typed} was answered with a token");
            $this->assertSame([self::HOLDER], $this->accounts(), "{$typed} opened a second account");
        }
        $this->assertSame($holder, $this->theHoldersRow(), 'the account that holds the number is left as it was');

        $this->{$path}(self::A_NUMBER_NOBODY_HAS);

        $this->assertCount(2, $this->accounts(), 'the path does open an account, so what it refused above was the number');
    }

    #[DataProvider('everyPathThatOpensAnAccount')]
    public function test_with_the_switch_off_the_second_account_is_opened_as_it_is_today(string $path): void
    {
        config(['gcc.identity.canonical_phone.checked' => false]);

        $this->{$path}('+966551234567');

        $this->assertCount(2, $this->accounts());
    }

    /** The app lets a guest order without an e-mail address, and a customer who has none either does not keep them out. */
    public function test_a_guest_who_types_no_e_mail_address_is_not_taken_for_the_customer_who_has_none(): void
    {
        DB::table('users')->where('id', self::HOLDER)->update(['email' => null]);
        $order = $this->aGuestsOrderWithAnAccount(self::A_NUMBER_NOBODY_HAS);
        DB::table('shipping_addresses')->where('id', $order['address_id'])->update(['email' => null]);

        $this->getJson('/api/v1/customer/order/place?' . http_build_query($order))->assertOk();

        $this->assertCount(2, $this->accounts());
    }

    // ---- an account that is there is given the number ----

    /** @return array<string, array{string, list<string>}> the path, and the spellings its form lets through at all */
    public static function everyPathThatGivesAnAccountItsNumber(): array
    {
        return [
            'the app: the number of an account a provider opened' => [
                'giveTheNumberToAnAccountOfAProvider',
                ['+966551234567', '00966551234567', '966551234567', '055-123 4567', '٠٠٩٦٦٥٥١٢٣٤٥٦٧'],
            ],
            'the app: the profile' => ['changeTheProfileInTheApp', self::SPELLINGS],
            'the website: the profile' => ['changeTheProfileOnTheWebsite', self::SPELLINGS],
        ];
    }

    /** @return array<string, array<int, mixed>> every path this class walks, for the census that asks whether a write has one */
    public static function everyPath(): array
    {
        return [...self::everyPathThatOpensAnAccount(), ...self::everyPathThatGivesAnAccountItsNumber()];
    }

    /** @param list<string> $spellings */
    #[DataProvider('everyPathThatGivesAnAccountItsNumber')]
    public function test_the_number_is_not_given_to_a_second_account_and_a_free_one_is(string $path, array $spellings): void
    {
        $this->anAccountWithoutANumber();
        $holder = $this->theHoldersRow();

        foreach ($spellings as $typed) {
            $answer = $this->{$path}($typed);

            $this->assertRefusesTheNumber($answer, $typed);
            $this->assertNamesTheHolderToNobodyButTheStaff($answer, isTheStaff: false);
            $this->assertSame('', $this->phoneOf(self::WITHOUT_A_NUMBER), "{$typed} was given to a second account");
        }
        $this->assertSame($holder, $this->theHoldersRow(), 'the account that holds the number is left as it was');

        $this->{$path}(self::A_NUMBER_NOBODY_HAS);

        $this->assertSame(self::A_NUMBER_NOBODY_HAS, $this->phoneOf(self::WITHOUT_A_NUMBER), 'and a number nobody has is written');
    }

    #[DataProvider('everyPathThatGivesAnAccountItsNumber')]
    public function test_with_the_switch_off_the_number_is_given_to_a_second_account_as_it_is_today(string $path): void
    {
        config(['gcc.identity.canonical_phone.checked' => false]);
        $this->anAccountWithoutANumber();

        $this->{$path}('+966551234567');

        $this->assertSame('+966551234567', $this->phoneOf(self::WITHOUT_A_NUMBER));
    }

    /** No market of the platform can read a British number, so the string is all there is to compare: it is refused as it was typed, and no other is. */
    public function test_a_number_no_market_can_read_is_compared_as_the_string_it_is(): void
    {
        $this->anAccountWithoutANumber();
        User::query()->findOrFail(self::HOLDER)->update(['phone' => '+447911123456']);

        $this->assertRefusesTheNumber($this->giveTheNumberToAnAccountOfAProvider('+447911123456'), '+447911123456');
        $this->assertSame('', $this->phoneOf(self::WITHOUT_A_NUMBER));

        $this->giveTheNumberToAnAccountOfAProvider('+447911123457')->assertOk();
        $this->assertSame('+447911123457', $this->phoneOf(self::WITHOUT_A_NUMBER));
    }

    /** A profile that is saved again is not a new claim to its number, however the customer spells it this time. */
    public function test_the_holder_saves_their_own_number_in_any_spelling(): void
    {
        // The website's form asks for at least four digits and counts the Latin ones alone, so it takes no number in Arabic digits.
        $spellingsOf = ['changeTheProfileInTheApp' => self::SPELLINGS, 'changeTheProfileOnTheWebsite' => preg_grep('/[0-9]/', self::SPELLINGS)];

        foreach ($spellingsOf as $path => $spellings) {
            foreach ($spellings as $typed) {
                $this->{$path}($typed, self::HOLDER);

                $this->assertSame($typed, $this->phoneOf(self::HOLDER), "{$path} kept the holder out of their own profile");
            }
        }
    }

    // ---- somebody else is quicker than the form ----

    /** @return array<string, array{string, string}> */
    public static function everyPathAndEachIdentity(): array
    {
        $cases = [];
        foreach (self::everyPathThatOpensAnAccount() as $name => [$path]) {
            $cases["{$name}, the number"] = [$path, 'phone'];
            $cases["{$name}, the address"] = [$path, 'email'];
        }
        foreach (self::everyPathThatGivesAnAccountItsNumber() as $name => [$path]) {
            $cases["{$name}, the number"] = [$path, 'phone'];
        }

        return $cases;
    }

    #[DataProvider('everyPathAndEachIdentity')]
    public function test_whoever_is_second_at_one_moment_is_refused_by_the_key(string $path, string $kind): void
    {
        config(['gcc.identity.canonical_email.checked' => true]);
        $this->anAccountWithoutANumber();
        $before = DB::table('users')->orderBy('id')->get(['id', 'email', 'phone'])->all();
        $taken = $this->somebodyElseTakes($kind, justBeforeTheNextWriteOf: self::A_NUMBER_NOBODY_HAS);

        $answer = $this->{$path}(self::A_NUMBER_NOBODY_HAS);

        $this->assertTrue($taken(), 'the path wrote no account, so nothing was measured');
        $this->assertStringContainsString(OneAccountPerPhone::alreadyRegistered(), $this->whatWasSaid($answer));
        $this->assertStringNotContainsString('Rival', $this->whatWasSaid($answer));
        $this->assertFalse(auth('customer')->id() !== null && !in_array(auth('customer')->id(), [self::WITHOUT_A_NUMBER], true));
        $this->assertEquals($before, DB::table('users')->orderBy('id')->get(['id', 'email', 'phone'])->all(), 'nothing of the second account is kept');
    }

    /**
     * Another request stores the same identity after the form asked and before this one writes. It is written over the same connection, so the
     * refusal takes it back with the rest; what is measured is that the key refused.
     *
     * @return callable(): bool whether it came to that
     */
    private function somebodyElseTakes(string $kind, string $justBeforeTheNextWriteOf): callable
    {
        $happened = false;
        DB::connection()->beforeExecuting(function (string $query, array $bindings) use (&$happened, $kind, $justBeforeTheNextWriteOf): void {
            $isTheAccount = preg_match('/^(insert into|update) .users. /i', $query) === 1 && in_array($justBeforeTheNextWriteOf, $bindings, true)
                && preg_match('/set .canonical_phone. = \? where/i', $query) !== 1;

            if ($happened || !$isTheAccount) {
                return;
            }

            $happened = true;
            $address = $kind === 'email' ? (string) collect($bindings)->first(static fn (mixed $value): bool => is_string($value) && str_contains($value, '@')) : 'rival@example.test';
            $number = $kind === 'phone' ? $justBeforeTheNextWriteOf : '+966500000009';
            $rival = DB::table('users')->insertGetId(['f_name' => 'Rival', 'email' => $address, 'phone' => $number, 'password' => 'irrelevant']);
            DB::table('customer_registration_claims')->insert([
                ['identity' => "email:{$address}", 'user_id' => $rival], ['identity' => "phone:{$number}", 'user_id' => $rival],
            ]);
        });

        return static function () use (&$happened): bool {
            return $happened;
        };
    }

    // ---- what the app sends ----

    private function signUpInTheApp(string $phone): TestResponse
    {
        return $this->postJson('/api/v1/auth/register', [
            'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => $this->anotherAddress(), 'phone' => $phone,
            'password' => 'a-long-enough-password',
        ]);
    }

    private function signUpInTheAppAfterACode(string $phone): TestResponse
    {
        return $this->postJson('/api/v1/auth/registration-with-otp', ['name' => 'Huda', 'email' => $this->anotherAddress(), 'phone' => $phone]);
    }

    private function signUpInTheAppAfterAProvider(string $phone): TestResponse
    {
        return $this->postJson('/api/v1/auth/registration-with-social-media', ['name' => 'Huda', 'email' => $this->anotherAddress(), 'phone' => $phone]);
    }

    private function orderInTheAppForCash(string $phone): TestResponse
    {
        return $this->getJson('/api/v1/customer/order/place?' . http_build_query($this->aGuestsOrderWithAnAccount($phone)));
    }

    private function orderInTheAppOffline(string $phone): TestResponse
    {
        return $this->postJson('/api/v1/customer/order/place-by-offline-payment', $this->aGuestsOrderWithAnAccount($phone) + ['method_id' => 1]);
    }

    private function orderInTheAppForCashWithABillingAddress(string $phone): TestResponse
    {
        return $this->getJson('/api/v1/customer/order/place?' . http_build_query($this->aGuestsOrderWithAnAccount($phone, address: 'billing_address_id')));
    }

    private function orderInTheAppOfflineWithABillingAddress(string $phone): TestResponse
    {
        $order = $this->aGuestsOrderWithAnAccount($phone, address: 'billing_address_id');

        return $this->postJson('/api/v1/customer/order/place-by-offline-payment', $order + ['method_id' => 1]);
    }

    /** @return array<string, mixed> a guest with one product in the cart and an address of their own, who asks for an account while ordering */
    private function aGuestsOrderWithAnAccount(string $phone, string $address = 'address_id'): array
    {
        DB::table('carts')->delete();
        $this->putOneProductInTheCart(callerId: self::GUEST, isGuest: true);
        $typed = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['email' => $this->anotherAddress(), 'phone' => $phone]);

        return ['guest_id' => self::GUEST, 'is_check_create_account' => 1, 'password' => 'a-long-enough-password', $address => $typed->id];
    }

    private function giveTheNumberToAnAccountOfAProvider(string $phone): TestResponse
    {
        return $this->postJson('/api/v1/auth/update-phone', ['temporary_token' => self::TEMPORARY_TOKEN, 'phone' => $phone]);
    }

    private function changeTheProfileInTheApp(string $phone, int $account = self::WITHOUT_A_NUMBER): TestResponse
    {
        return $this->asCustomer(User::query()->findOrFail($account))->putJson('/api/v1/customer/update-profile', $this->theProfileOf($account, $phone));
    }

    // ---- what the website sends ----

    private function changeTheProfileOnTheWebsite(string $phone, int $account = self::WITHOUT_A_NUMBER): TestResponse
    {
        $this->flushSession();

        return $this->actingAs(User::query()->findOrFail($account), 'customer')->from('/user-account')
            ->post(route('user-update'), $this->theProfileOf($account, $phone));
    }

    /** @return array<string, string> */
    private function theProfileOf(int $account, string $phone): array
    {
        return ['f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => "customer{$account}@example.test", 'phone' => $phone, 'current_password' => 'irrelevant'];
    }

    private function signUpOnTheWebsite(string $phone): TestResponse
    {
        return $this->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/customer/auth/sign-up', [
            'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => $this->anotherAddress(), 'phone' => $phone,
            'password' => 'a-long-enough-password', 'con_password' => 'a-long-enough-password',
        ]);
    }

    /** The page after a provider's sign-in, where the visitor types a number the provider has said nothing about. */
    private function signUpOnTheWebsiteAfterAProvider(string $phone): TestResponse
    {
        $address = $this->anotherAddress();
        $pending = [
            'name' => 'Huda', 'f_name' => 'Huda', 'l_name' => '', 'email' => $address, 'phone' => '',
            'login_medium' => 'google', 'social_id' => 'google-uid-1',
        ];
        $this->flushSession();
        $this->app['auth']->guard('customer')->logout();

        return $this->withSession(['social_login_new_customer' => $pending])->from('/')
            ->post(route('customer.auth.social-login-confirmation.update'), ['identity' => base64_encode($address), 'phone' => $phone, 'name' => 'Huda']);
    }

    private function orderOnTheWebsiteForCash(string $phone): TestResponse
    {
        return $this->orderOnTheWebsite($phone, route('checkout-complete'), 'cash_on_delivery');
    }

    private function orderOnTheWebsiteOffline(string $phone): TestResponse
    {
        return $this->orderOnTheWebsite($phone, route('offline-payment-checkout-complete'), 'offline_payment');
    }

    /** The last step of a guest who ticked "create an account" at the step before it: what they typed there waits in the session. */
    private function orderOnTheWebsite(string $phone, string $route, string $method): TestResponse
    {
        DB::table('carts')->delete();
        $this->flushSession();
        $this->putOneProductInTheCart(callerId: self::GUEST, isGuest: true);
        $address = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['phone' => $phone]);

        return $this->withSession([
            'guest_id' => self::GUEST, 'address_id' => $address->id, 'billing_address_id' => $address->id,
            'newCustomerRegister' => [
                'name' => 'Huda', 'l_name' => '', 'email' => $this->anotherAddress(), 'phone' => $phone,
                'password' => 'a-long-enough-password', 'referral_code' => null,
            ],
        ])->from('/checkout-payment')->post($route, ['payment_method' => $method]);
    }

    // ---- what is read back ----

    private function anAccountWithoutANumber(): void
    {
        User::query()->forceCreate([
            'id' => self::WITHOUT_A_NUMBER, 'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => 'huda@example.test', 'phone' => '',
            'password' => bcrypt('irrelevant'), 'is_active' => 1, 'temporary_token' => self::TEMPORARY_TOKEN,
        ]);
    }

    private function phoneOf(int $account): string
    {
        return (string) DB::table('users')->where('id', $account)->value('phone');
    }

    /** @return list<int> */
    private function accounts(): array
    {
        return DB::table('users')->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /** @return array<string, mixed> */
    private function theHoldersRow(): array
    {
        return (array) DB::table('users')->where('id', self::HOLDER)->first();
    }

    private function assertRefusesTheNumber(TestResponse $answer, string $typed): void
    {
        $said = $this->whatWasSaid($answer);
        $sentences = array_map(translate(...), [OneAccountPerPhone::ALREADY_REGISTERED, OneAccountPerPhone::MESSAGE, 'Phone_already_exists']);
        $itsNumber = array_filter($sentences, static fn (string $sentence): bool => str_contains($said, $sentence));

        $this->assertNotSame([], $itsNumber, "{$typed} was not refused for its number: " . substr($said, 0, 300));
    }

    private function assertNamesTheHolderToNobodyButTheStaff(TestResponse $answer, bool $isTheStaff): void
    {
        $said = $this->whatWasSaid($answer);

        $this->assertSame($isTheStaff, str_contains($said, self::HOLDERS_NAME . ' (#' . self::HOLDER . ')'), $said);
        $this->assertStringNotContainsString('dana@example.test', $said);
        if (!$isTheStaff) {
            $this->assertStringNotContainsString('Dana', $said);
        }
    }

    /** An app is told in its answer, and a browser in the message or beside the field of the next page. */
    private function whatWasSaid(TestResponse $answer): string
    {
        $isJson = str_contains((string) $answer->headers->get('content-type'), 'application/json');
        $onTheNextPage = [session('toastr::messages', []), session('errors')?->all() ?? []];

        return (string) json_encode($isJson ? $answer->json() : $onTheNextPage, JSON_UNESCAPED_UNICODE);
    }
}
