<?php

namespace Tests\Feature\Security;

use App\Services\Approvals\GuardedAction;
use App\Services\SalesChannels\Support\SalesChannelSetup;
use App\Services\Staff\AdminStepUp;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\CredentialWriteScanner;
use Tests\Support\DrivesASecondApprover;
use Tests\Support\ReadsRouteMiddleware;
use Tests\TestCase;

/**
 * G-14, "credential change ... asks for step-up": every write of a credential in the panel, on one list, each driven at its own address.
 *
 * The list is compared with what {@see CredentialWriteScanner} finds in the route table and the code behind it, in both directions. So a new
 * screen that stores a key and does not ask who is storing it fails here by name, and so does an entry of the list that is no longer true.
 */
class EveryCredentialWriteOfThePanelAsksAgainTest extends TestCase
{
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;
    use DrivesASecondApprover;
    use ReadsRouteMiddleware;

    private const FIRST_ADMIN = 1;

    private const A_MAIL_ACCOUNT = [
        'name' => 'Shop', 'host' => 'mail.example.test', 'driver' => 'smtp', 'port' => '587', 'username' => 'shop', 'email' => 'shop@example.test',
        'encryption' => 'tls', 'password' => 'placeholder',
    ];

    /**
     * The platform's own accounts with somebody else: each asks for the password and, by policy, a second person.
     *
     * @var array<string, array{0: string, 1: array<string, mixed>}> the address it is driven at, and what its form cannot be sent without
     */
    private const OF_THE_PLATFORM = [
        'POST admin/accounting/odoo/key' => ['/admin/accounting/odoo/key', ['api_key' => 'placeholder']],
        'POST admin/accounting/odoo/settings' => ['/admin/accounting/odoo/settings', ['base_url' => 'https://books.example.test']],
        'POST admin/advertising/key' => ['/admin/advertising/key', ['type' => 'meta', 'key' => 'placeholder']],
        'POST admin/fulfillment-providers/{provider}' => ['/admin/fulfillment-providers/m5azn', ['password' => 'placeholder']],
        'POST admin/fulfillment-providers/{provider}/webhook-secret' => ['/admin/fulfillment-providers/m5azn/webhook-secret', []],
        'POST admin/meta-app/store' => ['/admin/meta-app/store', ['app_type' => 'customer', 'platform' => 'android', 'client_token' => 'placeholder']],
        'POST admin/notification-accounts/mail' => ['/admin/notification-accounts/mail', ['country' => 'SA', 'password' => 'placeholder']],
        'POST admin/sales-channels/accounts' => ['/admin/sales-channels/accounts', ['channel' => 'trendyol', 'name' => 'Another', 'secrets' => ['api_key' => 'placeholder']]],
        'POST admin/sales-channels/accounts/{account}' => ['/admin/sales-channels/accounts/1', ['secrets' => ['api_key' => 'placeholder']]],
        'POST admin/sales-channels/accounts/{account}/webhook' => ['/admin/sales-channels/accounts/1/webhook', []],
        'POST admin/settings/authentication' => ['/admin/settings/authentication', ['status' => 0, 'secret_key' => 'placeholder']],
        'POST admin/third-party/ai-setting/store' => ['/admin/third-party/ai-setting/store', ['api_key' => 'placeholder', 'organization_id' => 'placeholder']],
        'POST admin/third-party/delivery-syria' => ['/admin/third-party/delivery-syria', ['secret_token' => 'placeholder']],
        'POST admin/third-party/firebase-configuration/setup' => ['/admin/third-party/firebase-configuration/setup', ['push_notification_key' => 'placeholder']],
        'POST admin/third-party/firebase-configuration/update' => ['/admin/third-party/firebase-configuration/update', ['web_api_key' => 'placeholder']],
        'POST admin/third-party/mail/update' => ['/admin/third-party/mail/update', self::A_MAIL_ACCOUNT],
        'POST admin/third-party/mail/update-sendgrid' => ['/admin/third-party/mail/update-sendgrid', self::A_MAIL_ACCOUNT],
        'POST admin/third-party/map-api' => ['/admin/third-party/map-api', ['map_api_key' => 'placeholder']],
        'POST admin/third-party/payment-method/accounts' => [
            '/admin/third-party/payment-method/accounts',
            ['country' => 'KW', 'gateway' => 'paymob_accept', 'environment' => 'test', 'secrets' => ['secret_key' => 'placeholder']],
        ],
        'POST admin/third-party/payment-method/mtn-cash/activate' => ['/admin/third-party/payment-method/mtn-cash/activate', []],
        'POST admin/third-party/payment-method/mtn-cash/generate-keys' => ['/admin/third-party/payment-method/mtn-cash/generate-keys', []],
        'POST admin/third-party/payment-method/mtn-cash/import-original-keys' => ['/admin/third-party/payment-method/mtn-cash/import-original-keys', []],
        'POST admin/third-party/social-login/update-apple/{service}' => ['/admin/third-party/social-login/update-apple/apple', ['client_secret' => 'placeholder']],
        'POST admin/third-party/social-login/update/{service}' => ['/admin/third-party/social-login/update/google', ['client_secret' => 'placeholder']],
        'POST admin/third-party/storage-connection-settings/s3-credential' => [
            '/admin/third-party/storage-connection-settings/s3-credential',
            ['s3_key' => 'placeholder', 's3_secret' => 'placeholder', 's3_region' => 'me-south-1', 's3_bucket' => 'files', 's3_url' => 'https://files.example.test'],
        ],
        'PUT admin/third-party/addon-sms-set' => [
            '/admin/third-party/addon-sms-set',
            ['gateway' => 'twilio', 'mode' => 'live', 'status' => 1, 'sid' => 'placeholder', 'messaging_service_sid' => 'placeholder', 'token' => 'placeholder',
                'from' => 'Shop', 'otp_template' => 'Your code is #OTP#'],
        ],
        'PUT admin/third-party/payment-method/accounts/{account}' => ['/admin/third-party/payment-method/accounts/1', ['secrets' => ['secret_key' => 'placeholder']]],
        'PUT admin/third-party/payment-method/accounts/{account}/status' => ['/admin/third-party/payment-method/accounts/1/status', ['status' => 1]],
        'PUT admin/third-party/payment-method/accounts/{account}/agreement' => ['/admin/third-party/payment-method/accounts/1/agreement', ['status' => 0, 'currency' => 'KWD']],
        'PUT admin/third-party/payment-method/addon-payment-set' => [
            '/admin/third-party/payment-method/addon-payment-set',
            ['gateway' => 'stripe', 'mode' => 'test', 'status' => 1, 'api_key' => 'placeholder', 'published_key' => 'placeholder', 'gateway_title' => 'Stripe'],
        ],
        'PUT admin/third-party/payment-method/myfatoorah/settings' => ['/admin/third-party/payment-method/myfatoorah/settings', ['test_api_key' => 'placeholder']],
        'PUT admin/zender/settings' => ['/admin/zender/settings', ['base_url' => 'https://sms.example.test', 'type' => 'sms', 'secret' => 'placeholder']],
        'POST admin/fulfillment-providers/who-ships' => ['/admin/fulfillment-providers/who-ships', ['password' => 'placeholder']],
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}' => ['/admin/fulfillment-providers/who-ships/aramex/1', ['password' => 'placeholder']],
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/keys' => ['/admin/fulfillment-providers/who-ships/aramex/1/keys', ['password' => 'placeholder']],
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/terms' => ['/admin/fulfillment-providers/who-ships/aramex/1/needs/terms', ['terms' => 'placeholder']],
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/places/{code?}' => ['/admin/fulfillment-providers/who-ships/aramex/1/needs/places', ['place' => 'placeholder']],
        'POST admin/fulfillment-providers/oto' => ['/admin/fulfillment-providers/oto', ['refresh_token' => 'placeholder']],
        'POST admin/fulfillment-providers/oto/{account}' => ['/admin/fulfillment-providers/oto/1', ['refresh_token' => 'placeholder']],
        'POST admin/accounting/odoo/shops/connections' => ['/admin/accounting/odoo/shops/connections', ['password' => 'placeholder']],
        'POST admin/accounting/odoo/shops/connections/{account}' => ['/admin/accounting/odoo/shops/connections/1', ['password' => 'placeholder']],
        'POST admin/payments/gateways/accounts' => ['/admin/payments/gateways/accounts', ['secret_key' => 'placeholder']],
        'POST admin/payments/gateways/accounts/{account}' => ['/admin/payments/gateways/accounts/1', ['secret_key' => 'placeholder']],
        'POST admin/payments/gateways/accounts/{account}/contract' => ['/admin/payments/gateways/accounts/1/contract', ['secret_key' => 'placeholder']],
    ];

    /**
     * What one person signs in with. It asks for the password, which is what a session left open cannot give, and it waits for nobody: a person
     * whose password is known to somebody else changes it now. An employee's is part of the employee form, which is staff management's.
     *
     * @var array<string, array{0: string, 1: array<string, mixed>}>
     */
    private const OF_ONE_PERSON = [
        'PATCH admin/profile/update/{id}' => ['/admin/profile/update/1', ['password' => 'Chosen#By1Somebody', 'confirm_password' => 'Chosen#By1Somebody']],
        'POST admin/delivery-man/add' => ['/admin/delivery-man/add', ['password' => 'placeholder']],
        'POST admin/delivery-man/update/{id}' => ['/admin/delivery-man/update/1', ['password' => 'placeholder']],
        'POST admin/employee/add' => ['/admin/employee/add', ['password' => 'placeholder']],
        'POST admin/employee/update/{id}' => ['/admin/employee/update/3', ['password' => 'placeholder']],
        'POST admin/profile/update/{id}' => ['/admin/profile/update/1', ['name' => 'Admin', 'email' => 'moved@example.test', 'phone' => '0500000001']],
        'POST admin/vendors/add' => ['/admin/vendors/add', ['password' => 'placeholder']],
    ];

    /**
     * Who may use the app of the platform, and the second factor they prove themselves with. These two ask for the password in their own handler and every
     * time: a proof made minutes ago opens neither, and no policy switches the question off.
     *
     * @var array<string, array{0: string, 1: array<string, mixed>}>
     */
    private const ASKED_EVERY_TIME = [
        'POST admin/settings/phone-access' => ['/admin/settings/phone-access', ['admin_id' => self::FIRST_ADMIN, 'countries' => ['SA'], 'keys' => ['overview']]],
        'POST admin/settings/phone-access/{admin}/second-factor' => ['/admin/settings/phone-access/1/second-factor', []],
    ];

    /**
     * The writes on the lists above that name no credential in their code: the address of the books, the e-mail an administrator signs in with, what a payment
     * provider confirmed for an account, which decides the money the account takes as its credentials do, and the facts of an account of a carrier: whose it is, its
     * terms and the places its parcels leave from.
     */
    private const WRITTEN_DOWN_BY_HAND = [
        'POST admin/accounting/odoo/settings', 'POST admin/profile/update/{id}', 'PUT admin/third-party/payment-method/accounts/{account}/agreement',
        'POST admin/fulfillment-providers/who-ships', 'POST admin/fulfillment-providers/who-ships/{carrier}/{account}', 'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/terms',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/places/{code?}', 'POST admin/payments/gateways/accounts/{account}/contract',
    ];

    /**
     * Writes whose own form is read before a second person is asked, and the form asks tables this world does not make. Each is tried with a whole form in the
     * test it names, and its guards are read here with all the others.
     *
     * @var array<string, class-string>
     */
    private const TRIED_WITH_ITS_OWN_TABLES = [
        'POST admin/payments/gateways/accounts' => \Tests\Feature\PaymentEngine\Panel\AContractIsWrittenAndTestedTest::class,
        'POST admin/payments/gateways/accounts/{account}' => \Tests\Feature\PaymentEngine\Panel\AContractIsWrittenAndTestedTest::class,
    ];

    /**
     * The writes whose code names a credential and that store none, each read by a person. One that comes to store one leaves this list.
     *
     * @var array<string, string>
     */
    private const NAMES_ONE_AND_STORES_NONE = [
        'DELETE admin/customer/delete/{id}' => 'closes an account and empties what it signed in with',
        'GET admin/third-party/storage-connection-settings/index' => 'shows the form, and writes which storage is used when none was ever chosen',
        'POST admin/business-settings/delivery-man-settings/delivery-man-settings/update' => 'chooses by which channel a forgotten password is recovered',
        'POST admin/business-settings/vendor-settings/update-vendor-settings' => 'chooses by which channel a forgotten password is recovered',
        'POST admin/creator-advice/words/{profile}' => 'uses the stored key to write a text, which is shown once and not kept',
        'POST admin/customer-messages/groups/{message}/try-out' => 'uses the stored accounts to send one message to the employee who asks',
        'POST admin/customer/add' => 'sends the customer a link to choose their own password',
        'POST admin/customer/wallet/add-fund' => 'reads the token of a device to send it a message',
        'POST admin/delivery-man/cash-receive/{id}' => 'reads the token of a device to send it a message',
        'POST admin/delivery-man/withdraw-update-status/{id}' => 'reads the token of a device to send it a message',
        'POST admin/developer/try/{id}' => 'sends one request with a token typed for it, which is not kept',
        'POST admin/marketplace/seller-operations/revoke-key' => 'takes a key away from a shop and gives none',
        'POST admin/notification/index' => 'reads the tokens of devices to send them a message',
        'POST admin/operational-costs/returns/lines/{line}/decide' => 'the token is the number of a form, so that one press counts once',
        'POST admin/orders/delivery-syria/dispatch' => 'uses the stored key to send a parcel',
        'POST admin/products/approve-status' => 'reads the token of a device to send it a message',
        'POST admin/products/deny' => 'reads the token of a device to send it a message',
        'POST admin/profiles/members/invite' => 'makes an account with a password nobody knows; the person chooses one behind the link',
        'POST admin/profiles/members/{member}/stop' => 'empties what a member signed in with and gives nothing',
        'POST admin/sales-channels/accounts/{account}/product-group/members' => 'uses the stored key to change a listing',
        'POST admin/sales-channels/orders/{mapping}/dispatch' => 'uses the stored key to send a parcel',
        'POST admin/system-setup/login-settings/customer-config-validation' => 'answers whether a key is stored, and stores nothing',
        'POST admin/third-party/delivery-syria/verify-sync' => 'uses the stored key to read the rates',
        'POST admin/third-party/mail/send' => 'uses the stored account to send one message',
        'POST admin/third-party/send-test-sms' => 'uses the stored key to send one message',
        'POST admin/third-party/storage-connection-settings/update-storage-type' => 'chooses which storage is used, after trying the key that is stored',
        'POST admin/vendors/withdraw-status/{id}' => 'reads the token of a device to send it a message',
        'POST admin/zender/test' => 'uses the stored key to send one message',
        'POST admin/fulfillment-providers/oto/parcels/{id}/book-again' => 'asks for the password and a second person before a parcel is sent again; the number of an offer is all it takes, and no key is kept',
    ];

    private int $asker;

    protected function setUp(): void
    {
        parent::setUp();
        // These two only say that the tables of a page are not made yet, and this world makes none of them.
        $this->withoutMiddleware([\App\Http\Middleware\EnsureOdooEngineMigrated::class, \App\Http\Middleware\ThePaymentPanelIsReady::class]);

        $this->buildSalesChannelSchema();
        $this->letTheAdministratorsIn();
        $this->asker = $this->anotherMaster();
        $this->trendyolAccount();
        SalesChannelSetup::prepare();
    }

    public function test_every_write_of_a_credential_is_on_the_list_and_the_list_says_nothing_untrue(): void
    {
        $found = array_keys((new CredentialWriteScanner())->writes());
        $listed = [...array_keys(self::OF_THE_PLATFORM), ...array_keys(self::OF_ONE_PERSON), ...array_keys(self::ASKED_EVERY_TIME)];

        $this->assertSame([], array_values(array_diff($found, $listed, array_keys(self::NAMES_ONE_AND_STORES_NONE))),
            'These writes of the panel name a credential and are on no list. One that stores it asks for the password, by `admin_step_up` on its route and'
            . ' `<x-k.step-up>` in its form, and joins the list it belongs to; one that does not is written down with the reason.');
        $this->assertSame([], array_values(array_diff($listed, $found, self::WRITTEN_DOWN_BY_HAND)), 'the list names a write that is gone, or that stores no credential any more');
        $this->assertSame([], array_values(array_diff(array_keys(self::NAMES_ONE_AND_STORES_NONE), $found)), 'a reason is kept for a route that needs none');
    }

    public function test_each_of_them_declares_the_guard_and_none_is_opened_with_get(): void
    {
        foreach (array_keys(self::OF_THE_PLATFORM + self::OF_ONE_PERSON) as $write) {
            $this->assertStringStartsNotWith('GET', $write);
            $this->assertContains('admin_step_up', $this->guardsOf(write: $write), "{$write} stores a credential and asks nobody who they are");
        }

        foreach (array_keys(self::OF_THE_PLATFORM) as $write) {
            // The order is the point: nothing is opened in a person's name before that person has said who they are.
            $this->assertSame(['admin_step_up', $this->secondPersonForACredential()], $this->guardsOf(write: $write), $write);
        }

        $declaring = array_filter(Route::getRoutes()->getRoutes(), fn ($route): bool => in_array($this->secondPersonForACredential(), $this->declaredMiddleware(route: $route), true));
        $this->assertCount(count(self::OF_THE_PLATFORM), $declaring, 'a route asks a second person for a credential and is not on the list');
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> */
    public static function everyWrite(): array
    {
        return self::driven(writes: self::OF_THE_PLATFORM + self::OF_ONE_PERSON);
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> */
    public static function everyWriteOfThePlatform(): array
    {
        return self::driven(writes: array_diff_key(self::OF_THE_PLATFORM, self::TRIED_WITH_ITS_OWN_TABLES));
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('everyWrite')]
    public function test_without_the_password_it_stores_nothing(string $method, string $address, array $sent): void
    {
        $this->askForThePasswordAgain();

        $statements = $this->statementsOf(fn () => $this->sent(method: $method, address: $address, sent: $sent)
            ->assertForbidden()->assertJsonPath('code', 'step_up_required'));

        $this->assertSame([], $this->whatWasStoredBy(statements: $statements));
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> */
    public static function everyWriteThatAsksEveryTime(): array
    {
        return self::driven(writes: self::ASKED_EVERY_TIME);
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('everyWriteThatAsksEveryTime')]
    public function test_a_proof_made_a_moment_ago_and_a_policy_that_is_off_open_none_of_these(string $method, string $address, array $sent): void
    {
        config(['gcc.staff.step_up.enabled' => false]);
        $justProved = [AdminStepUp::SESSION_KEY => ['admin' => $this->asker, 'at' => now()->getTimestamp()]];

        foreach ([[], [AdminStepUp::PASSWORD_FIELD => 'another']] as $typed) {
            $statements = $this->statementsOf(fn () => $this->withSession($justProved)->sent(method: $method, address: $address, sent: $sent + $typed)
                ->assertRedirect(route('admin.settings.phone-access.index')));

            $this->assertSame([], $this->whatWasStoredBy(statements: $statements));
        }
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('everyWriteOfThePlatform')]
    public function test_by_policy_it_waits_for_a_second_person_and_stores_nothing(string $method, string $address, array $sent): void
    {
        $this->askForThePasswordAgain();
        $this->theShopSets('second_approver_for_credentials', 1);
        SalesChannelSetup::prepare();

        $statements = $this->statementsOf(fn () => $this->sent(method: $method, address: $address, sent: $sent + $this->theirPassword() + $this->theirReason())
            ->assertForbidden()->assertJsonPath('code', 'second_approver_required'));

        $this->assertSame([], $this->whatWasStoredBy(statements: $statements));
        $request = $this->theLastRequest();
        $this->assertSame(GuardedAction::CredentialChange->workflow(), $request?->workflow, 'it waits as what it is');
        $this->assertStringNotContainsString('placeholder', json_encode($request->getAttributes()), 'and what was typed is not written down where somebody else reads it');
    }

    /**
     * @param array<string, array{0: string, 1: array<string, mixed>}> $writes
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    private static function driven(array $writes): array
    {
        $driven = [];
        foreach ($writes as $write => [$address, $sent]) {
            $driven[$write] = [strstr($write, ' ', true), $address, $sent];
        }

        return $driven;
    }

    /** @param array<string, mixed> $sent */
    private function sent(string $method, string $address, array $sent): TestResponse
    {
        return $this->signedInAs(str_contains($address, '/admin/profile/') ? self::FIRST_ADMIN : $this->asker)
            ->call(method: $method, uri: $address, parameters: $sent, server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    private function secondPersonForACredential(): string
    {
        return 'second_approver:' . GuardedAction::CredentialChange->value;
    }

    /** @return list<string> the two guards of this subject that a write declares, in the order they run */
    private function guardsOf(string $write): array
    {
        [$method, $uri] = explode(' ', $write, 2);
        $route = collect(Route::getRoutes()->getRoutes())->first(static fn ($route): bool => $route->uri() === $uri && in_array($method, $route->methods(), true));
        $this->assertNotNull($route, "{$write} is not a route of this panel");

        return array_values(preg_grep('/^(admin_step_up$|second_approver:)/', $this->declaredMiddleware(route: $route)));
    }
}
