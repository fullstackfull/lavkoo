<?php

namespace Tests\Feature\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingSubject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\CustomerAccountPathsTestCase;
use Tests\Support\BuildsMarketingConsentSchema;
use Tests\Support\BuildsTheTableOfTheCodes;
use Tests\Support\ReadsTheMarketingBoxes;

/**
 * "Registration and the account page show and store the choices in the website and the app" (A2-13), walked whole on this server's side.
 *
 * Every door a customer registers through and both account pages are taken by their real routes. On the website the page is opened first, the boxes
 * are read out of the HTML it answered with, and what is posted is that form with some of its boxes ticked: a box that is not drawn is not
 * posted here either. The app draws its own boxes, so its doors are posted the fields `GET /api/v1/config` names. Then the stored rows are read:
 * the channel, the purposes, the market, where it was said, and, for a page of this server, the wording the customer had in front of them.
 *
 * The home market is set to Kuwait, which is not the default one, so a row that says so took it from the shop.
 */
final class EveryDoorAsksForTheMarketingChoiceAndTheAccountPageKeepsItTest extends CustomerAccountPathsTestCase
{
    use BuildsMarketingConsentSchema;
    use BuildsTheTableOfTheCodes;
    use ReadsTheMarketingBoxes;

    private const PHONE = '+96550001234';

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', [
            'firebase_otp_verification' => null, 'ref_earning_status' => 0, 'social_login_text' => false,
            'customer_login_options' => ['manual_login' => 1, 'social_login' => 0], 'customer_social_login_options' => [],
        ]);
        $this->createTheTableOfTheCodes();
        $this->runConsentMigration();
        DB::table('login_setups')->insert([
            'key' => 'login_options', 'value' => json_encode(['otp_login' => 1, 'manual_login' => 1, 'social_login' => 1]),
        ]);
        $this->theShopAsksAboutItsChannels();
        cache()->flush();
    }

    // ---- the doors: each opens its page, if it has one here, and posts it ----

    /** @return array<string, array{string}> */
    public static function doorsOfTheWebsite(): array
    {
        return [
            'the sign-up form' => ['signUpForm'],
            'the form after a code' => ['formAfterACode'],
            'the form after a provider' => ['formAfterAProvider'],
        ];
    }

    /** @return array<string, array{string, array<string, string>}> the route, and what it needs besides the boxes */
    public static function doorsOfTheApp(): array
    {
        $person = ['email' => 'huda@example.test', 'phone' => self::PHONE];

        return [
            'sign-up' => ['/api/v1/auth/register', $person + ['f_name' => 'Huda', 'l_name' => 'Alqahtani', 'password' => 'a-long-enough-password']],
            'after a code' => ['/api/v1/auth/registration-with-otp', $person + ['name' => 'Huda']],
            'after a provider' => ['/api/v1/auth/registration-with-social-media', $person + ['name' => 'Huda']],
        ];
    }

    #[DataProvider('doorsOfTheWebsite')]
    public function test_a_registration_form_of_the_website_shows_one_empty_box_per_channel_and_stores_the_answers(string $door): void
    {
        [$page, $post] = $this->{$door}();
        $boxes = $this->boxesOn($page);

        $this->assertSame(array_fill_keys(self::CHANNELS, false), array_map(static fn (array $box): bool => $box['ticked'], $boxes));

        $post($this->answersOf($boxes, ticked: self::TICKED));

        $this->assertAnswersAreStored(
            customer: $this->theOnlyCustomer(),
            source: MarketingConsent::SOURCE_REGISTRATION,
            sentences: array_map(static fn (array $box): string => $box['sentence'], $boxes),
        );
    }

    #[DataProvider('doorsOfTheWebsite')]
    public function test_a_registration_form_of_the_website_shows_no_box_and_stores_nothing_while_the_shop_does_not_ask(string $door): void
    {
        config(['marketing.consent.ask_on_the_forms' => false]);
        [$page, $post] = $this->{$door}();

        $this->assertSame([], $this->boxesOn($page));

        $post([]);

        $this->theOnlyCustomer();
        $this->assertSame(0, CustomerMarketingConsent::query()->count());
    }

    /** @param array<string, string> $person */
    #[DataProvider('doorsOfTheApp')]
    public function test_a_registration_of_the_app_stores_the_answers_it_carries(string $route, array $person): void
    {
        $this->postJson($route, $person + $this->answersOfTheApp(ticked: self::TICKED))->assertOk();

        // The app draws words of its own, so a row of its form claims none of this server's.
        $this->assertAnswersAreStored(customer: $this->theOnlyCustomer(), source: MarketingConsent::SOURCE_REGISTRATION, sentences: null);
    }

    /** @param array<string, string> $person */
    #[DataProvider('doorsOfTheApp')]
    public function test_a_registration_of_a_build_that_shows_no_box_stores_no_answer(string $route, array $person): void
    {
        $this->postJson($route, $person)->assertOk();

        $this->theOnlyCustomer();
        $this->assertSame(0, CustomerMarketingConsent::query()->count(), 'a question nobody was asked was filed as an answer');
    }

    /** The form after a provider's sign-in shows an address the visitor has proved nothing about yet, so it says nothing of the account that holds it. */
    public function test_the_form_after_a_provider_does_not_show_what_an_earlier_customer_of_the_address_chose(): void
    {
        $earlier = $this->aCustomer(email: 'huda@example.test');
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $earlier->id, input: $this->answersOfTheApp(ticked: self::CHANNELS));

        [$page] = $this->formAfterAProvider();

        $this->assertSame(array_fill_keys(self::CHANNELS, false), array_map(static fn (array $box): bool => $box['ticked'], $this->boxesOn($page)));
    }

    /** The code has proved the account, so the form after it shows what that account holds, and leaving it as it is changes nothing. */
    public function test_the_form_after_a_code_shows_what_the_account_of_the_number_holds(): void
    {
        $holder = $this->aCustomer(email: null, attributes: ['phone' => self::PHONE, 'name' => null, 'f_name' => null, 'l_name' => null]);
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $holder->id, input: $this->answersOfTheApp(ticked: self::TICKED));
        $before = CustomerMarketingConsent::query()->count();

        [$page, $post] = $this->formAfterACode();
        $boxes = $this->boxesOn($page);
        $this->assertSame(self::TICKED, array_keys(array_filter($boxes, static fn (array $box): bool => $box['ticked'])));

        $post($this->answersOf($boxes, ticked: self::TICKED));

        $this->assertSame($before, CustomerMarketingConsent::query()->count(), 'a form left as it was wrote a row');
    }

    // ---- the account page ----

    public function test_the_account_page_of_the_website_shows_what_is_held_and_stores_a_change_of_it(): void
    {
        $customer = $this->aCustomer(email: 'huda@example.test');
        $this->actingAs($customer, 'customer');

        $boxes = $this->boxesOn($this->get(route('user-account'))->assertOk());
        $this->assertSame(array_fill_keys(self::CHANNELS, false), array_map(static fn (array $box): bool => $box['ticked'], $boxes));

        $this->post(route('user-update'), $this->profileOf($customer) + $this->answersOf($boxes, ticked: self::TICKED))->assertRedirect();
        $this->assertAnswersAreStored(
            customer: $customer,
            source: MarketingConsent::SOURCE_ACCOUNT_PAGE,
            sentences: array_map(static fn (array $box): string => $box['sentence'], $boxes),
        );

        $boxes = $this->boxesOn($this->get(route('user-account'))->assertOk());
        $this->assertSame(
            [MarketingConsent::CHANNEL_EMAIL => true, MarketingConsent::CHANNEL_WHATSAPP => false, MarketingConsent::CHANNEL_PUSH => true],
            array_map(static fn (array $box): bool => $box['ticked'], $boxes),
        );

        $this->post(route('user-update'), $this->profileOf($customer) + $this->answersOf($boxes, ticked: [MarketingConsent::CHANNEL_PUSH]))->assertRedirect();
        $this->assertSame([self::WITHDRAWN, self::WITHDRAWN, self::GRANTED], $this->answersInForce($customer));
    }

    public function test_the_account_page_of_the_website_shows_no_box_while_the_shop_does_not_ask(): void
    {
        config(['marketing.consent.ask_on_the_forms' => false]);
        $this->actingAs($this->aCustomer(email: 'huda@example.test'), 'customer');

        $this->assertSame([], $this->boxesOn($this->get(route('user-account'))->assertOk()));
    }

    public function test_the_account_page_of_the_app_answers_what_is_held_and_stores_a_change_of_it(): void
    {
        $customer = $this->aCustomer(email: 'huda@example.test');

        $this->asCustomer($customer)->putJson('/api/v1/customer/update-profile', $this->profileOf($customer) + $this->answersOfTheApp(ticked: self::TICKED))
            ->assertOk();
        $this->assertAnswersAreStored(customer: $customer, source: MarketingConsent::SOURCE_ACCOUNT_PAGE, sentences: null);

        $this->assertSame(
            [MarketingConsent::CHANNEL_EMAIL => true, MarketingConsent::CHANNEL_WHATSAPP => false, MarketingConsent::CHANNEL_PUSH => true],
            app(MarketingConsentChoice::class)->apiHeldBy(customerId: (int) $customer->id)['marketing_consent'],
        );

        $this->asCustomer($customer)->putJson('/api/v1/customer/update-profile', $this->profileOf($customer) + $this->answersOfTheApp(ticked: []))
            ->assertOk();
        $this->assertSame([self::WITHDRAWN, self::WITHDRAWN, self::WITHDRAWN], $this->answersInForce($customer));
    }

    /** @return array<string, array{string}> */
    public static function accountPages(): array
    {
        return ['the website' => ['website'], 'the app' => ['app']];
    }

    #[DataProvider('accountPages')]
    public function test_a_customer_who_only_changes_their_name_keeps_the_consent_they_gave(string $page): void
    {
        $customer = $this->aCustomer(email: 'huda@example.test');
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $customer->id, input: $this->answersOfTheApp(ticked: self::TICKED));
        $before = CustomerMarketingConsent::query()->get()->toArray();
        $edited = ['f_name' => 'Noura'] + $this->profileOf($customer);

        $page === 'website'
            ? $this->actingAs($customer, 'customer')->post(route('user-update'), $edited)->assertRedirect()
            : $this->asCustomer($customer)->putJson('/api/v1/customer/update-profile', $edited)->assertOk();

        $this->assertSame('Noura', User::query()->findOrFail($customer->id)->f_name, 'nothing was saved, so nothing was kept either');
        $this->assertSame($before, CustomerMarketingConsent::query()->get()->toArray());
        $this->assertSame([self::GRANTED, self::WITHDRAWN, self::GRANTED], $this->answersInForce($customer));
    }

    // ---- the pages, opened the way a customer comes to them ----

    /** @return array{TestResponse, callable(array<string, string>): TestResponse} */
    private function signUpForm(): array
    {
        return [
            $this->get(route('customer.auth.sign-up'))->assertOk(),
            fn (array $answers): TestResponse => $this->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/customer/auth/sign-up', $answers + [
                'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => 'huda@example.test', 'phone' => self::PHONE,
                'password' => 'a-long-enough-password', 'con_password' => 'a-long-enough-password',
            ]),
        ];
    }

    /** @return array{TestResponse, callable(array<string, string>): TestResponse} */
    private function formAfterACode(): array
    {
        $identity = base64_encode(self::PHONE);
        $this->post('/customer/auth/login', ['login_type' => 'otp-login', 'phone' => self::PHONE])->assertRedirect();
        $this->post('/customer/auth/login/verify-account/submit', [
            'identity' => $identity, 'type' => base64_encode('phone_verification'), 'token' => '123456',
        ])->assertRedirect(route('customer.auth.login.update-info', ['identity' => $identity]));

        return [
            $this->get(route('customer.auth.login.update-info', ['identity' => $identity]))->assertOk(),
            fn (array $answers): TestResponse => $this->post('/customer/auth/login/update-info', $answers + ['identity' => $identity, 'name' => 'Huda']),
        ];
    }

    /** @return array{TestResponse, callable(array<string, string>): TestResponse} */
    private function formAfterAProvider(): array
    {
        $identity = base64_encode('huda@example.test');
        $this->withSession(['social_login_new_customer' => [
            'name' => 'Huda', 'f_name' => 'Huda', 'l_name' => '', 'email' => 'huda@example.test', 'phone' => '',
            'login_medium' => 'google', 'social_id' => 'google-uid-1',
        ]]);

        return [
            $this->get(route('customer.auth.social-login-confirmation', ['identity' => $identity]))->assertOk(),
            fn (array $answers): TestResponse => $this->from('/')->post(
                route('customer.auth.social-login-confirmation.update'),
                $answers + ['identity' => $identity, 'phone' => self::PHONE, 'name' => 'Huda'],
            ),
        ];
    }

    /** @return list<string> the newest decision of every channel, in the order the forms ask */
    private function answersInForce(User $customer): array
    {
        $subject = MarketingSubject::forCustomer(customerId: (int) $customer->id);

        return array_map(static fn (string $channel): string => (string) CustomerMarketingConsent::latestAnswerAboutTheChannel(
            subjectHash: $subject,
            market: self::MARKET,
            channel: $channel,
        )?->decision, self::CHANNELS);
    }

    private function theOnlyCustomer(): User
    {
        return User::query()->sole();
    }

    /** @param array<string, mixed> $attributes */
    private function aCustomer(?string $email, array $attributes = []): User
    {
        return User::query()->forceCreate($attributes + [
            'name' => 'Huda Alqahtani', 'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => $email, 'phone' => '+96550009999',
            'password' => bcrypt('irrelevant'), 'is_active' => 1,
        ])->refresh();
    }

    /** @return array<string, string> */
    private function profileOf(User $customer): array
    {
        return ['f_name' => 'Huda', 'l_name' => 'Alqahtani', 'phone' => (string) $customer->phone, 'email' => (string) $customer->email];
    }
}
