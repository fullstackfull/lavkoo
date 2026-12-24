<?php

namespace Tests\Feature\Payments;

use App\Exceptions\GatewayAccountRefusedException;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\LegalEntity;
use App\Models\PaymentGatewayAccount;
use App\Services\AuditLogger;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAccountWriter;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The account of a country at a gateway belongs to the company registered for that country (D2-07, D2-08), and one writer holds it to that: the command
 * at the server's prompt, driven here, and the page of the panel, driven by TheGatewayAccountsOfTheCompaniesTest, both come through it.
 *
 * A credential typed into an account that will be refused has been handed over for nothing, so the company is settled before anything is asked for.
 */
class AGatewayAccountBelongsToTheCompanyOfItsCountryTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;
    use RestoresLanguageFiles;

    private const COMMAND = 'gcc:payment-account:upsert';

    private const AUDIT_TRAIL = '2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php';

    private const TYPED = 'typed-at-the-prompt-canary';

    private const HELD = 'held-by-the-account-canary';

    private const ALL_OF_THEM = ['secret_key' => self::HELD, 'public_key' => 'held-public', 'integration_id' => '2222', 'hmac' => 'held-hmac'];

    private LegalEntity $kuwait;

    private LegalEntity $saudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->installTheCompanyAndAccountTables();
        // A refusal says its reason in the reader's language, and which language that is asks for the shop's settings.
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type', 50);
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        $this->turnCompanyAccountsOn();
        $this->kuwait = $this->aCompanyIn('KW');
        $this->saudi = $this->aCompanyIn('SA');
        AuditLogger::forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');
        $this->dropTheCompanyAndAccountTables();
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    /* ---------------------------------------------------------------------------- the company of the account */

    public function test_an_account_is_filed_under_the_company_registered_for_its_country_which_nobody_has_to_name(): void
    {
        $this->upsert(country: 'kw', options: ['--label' => 'Kuwait, test', '--secrets' => 'secret_key'])
            ->expectsQuestion('secret_key (hidden; leave empty to keep the stored one)', self::TYPED)
            ->expectsOutputToContain('for KW (test), inactive. Credentials held: secret_key.')
            ->assertSuccessful();

        $account = PaymentGatewayAccount::query()->sole();
        $this->assertSame((int) $this->kuwait->id, $account->legal_entity_id);
        $this->assertSame(['KW', self::PAYMOB, 'test', 'Kuwait, test'], [$account->storefront_country, $account->gateway, $account->environment, $account->label]);
        $this->assertSame(self::TYPED, app(GatewayAccountSecrets::class)->read(account: $account, name: 'secret_key'));
        $this->assertNotSame('', (string) $account->webhook_path_token);

        $this->upsert(country: 'KW', options: ['--company' => (string) $this->kuwait->id])->assertSuccessful();
        $this->assertSame((int) $this->kuwait->id, PaymentGatewayAccount::query()->sole()->legal_entity_id, 'and naming that company says the same thing');
    }

    /** No question is expected by these commands, so one that asked for a credential first would fail here. */
    public function test_any_other_company_is_refused_before_a_credential_is_asked_for(): void
    {
        $stored = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::HELD], company: (int) $this->kuwait->id);
        $before = $this->rows();

        foreach ([(string) $this->saudi->id, '999', 'the Saudi one'] as $named) {
            $this->upsert(country: 'KW', options: ['--company' => $named, '--secrets' => 'secret_key'])
                ->expectsOutputToContain("which is company {$this->kuwait->id}. A gateway account belongs to the company of its country.")
                ->assertFailed();
        }
        $this->upsert(country: 'KW', environment: 'live', options: ['--company' => (string) $this->saudi->id, '--secrets' => 'secret_key'])->assertFailed();

        $this->assertSame($before, $this->rows(), 'neither the stored account nor a new one was written');
        $this->assertSame(self::HELD, app(GatewayAccountSecrets::class)->read(account: $stored->refresh(), name: 'secret_key'));
    }

    /** Nothing is registered for the country yet, so there is nothing to compare with: the account names no company, and a company that is named cannot be confirmed. */
    public function test_a_country_with_no_registered_company_has_an_account_that_names_none(): void
    {
        $this->upsert(country: 'QA')->assertSuccessful();
        $account = PaymentGatewayAccount::query()->sole();
        $this->assertNull($account->legal_entity_id);

        $this->upsert(country: 'QA', options: ['--company' => (string) $this->kuwait->id])
            ->expectsOutputToContain('cannot be confirmed as the company of QA')
            ->assertFailed();
        $this->assertNull($account->refresh()->legal_entity_id);

        $qatar = $this->aCompanyIn('QA');
        $this->upsert(country: 'QA')->assertSuccessful();
        $this->assertSame((int) $qatar->id, $account->refresh()->legal_entity_id, 'and it is filed under the company once there is one');
    }

    /** An account filed before this rule existed is moved by nobody but the person who names its company, and until then all it takes is being stopped. */
    public function test_an_account_filed_under_another_countrys_company_can_be_stopped_and_nothing_else_until_its_own_is_named(): void
    {
        $account = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::HELD], company: (int) $this->saudi->id);

        foreach ([['--label' => 'New'], ['--new-webhook-token' => true], ['--activate' => true], ['--secrets' => 'secret_key'], ['--deactivate' => true, '--label' => 'New']] as $options) {
            $this->upsert(country: 'KW', options: $options)
                ->expectsOutputToContain("This account is filed under company {$this->saudi->id}")
                ->assertFailed();
        }
        $this->assertTrue($account->refresh()->status);

        $this->upsert(country: 'KW', options: ['--deactivate' => true])->assertSuccessful();
        $this->assertFalse($account->refresh()->status, 'stopping it is how the mistake is contained');
        $this->assertSame((int) $this->saudi->id, $account->legal_entity_id, 'and moves it nowhere');

        $this->upsert(country: 'KW', options: ['--company' => (string) $this->kuwait->id])->assertSuccessful();
        $this->assertSame((int) $this->kuwait->id, $account->refresh()->legal_entity_id);
        $this->assertSame(self::HELD, app(GatewayAccountSecrets::class)->read(account: $account, name: 'secret_key'), 'what it holds is what payments already taken need');
    }

    /* ------------------------------------------------------------------------------------ what it can do */

    public function test_an_account_is_switched_on_with_every_credential_a_payment_needs_and_the_refusal_names_what_is_missing(): void
    {
        $this->upsert(country: 'KW', options: ['--activate' => true])
            ->expectsOutputToContain('Missing: secret_key, public_key, integration_id, hmac.')
            ->assertFailed();
        $this->upsert(country: 'KW', options: ['--activate' => true, '--secrets' => 'webhook_secret'])
            ->expectsQuestion($this->question('webhook_secret'), self::TYPED)
            ->expectsOutputToContain('Missing: secret_key, public_key, integration_id, hmac.')
            ->assertFailed();
        $this->assertSame([], $this->rows(), 'nor is an account opened that way, and what authenticates the gateway to us asks it for nothing');

        foreach (self::ALL_OF_THEM as $missing => $value) {
            $account = $this->anAccountFor(country: 'KW', secrets: array_diff_key(self::ALL_OF_THEM, [$missing => null]) + ['merchant_id' => '77'], active: false, company: (int) $this->kuwait->id);

            $this->upsert(country: 'KW', options: ['--activate' => true, '--label' => 'New'])->expectsOutputToContain("Missing: {$missing}.")->assertFailed();
            $this->assertSame([false, 'KW paymob_accept test'], [$account->refresh()->status, $account->label], "without its {$missing} it stays off, and nothing else of the refused write is kept");

            $this->upsert(country: 'KW', options: ['--activate' => true, '--secrets' => $missing])
                ->expectsQuestion($this->question($missing), $value)
                ->expectsOutputToContain('for KW (test), active.')
                ->assertSuccessful();
            $this->assertTrue($account->refresh()->status, 'one that is given in the same breath counts as held');
            $account->delete();
        }
    }

    /** The rule is about being switched on. An account that is on already takes payments or does not, and changing its name decides nothing about that. */
    public function test_an_account_that_is_on_is_changed_and_stopped_whatever_it_lacks(): void
    {
        $account = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::HELD], company: (int) $this->kuwait->id);

        $this->upsert(country: 'KW', options: ['--activate' => true, '--label' => 'Renamed'])->assertSuccessful();
        $this->assertSame(['Renamed', true], [$account->refresh()->label, $account->status]);

        $this->upsert(country: 'KW', options: ['--deactivate' => true])->assertSuccessful();
        $this->upsert(country: 'KW', options: ['--activate' => true])->expectsOutputToContain('Missing: public_key, integration_id, hmac.')->assertFailed();
        $this->assertFalse($account->refresh()->status);
    }

    /**
     * What the list of needed credentials is worth: over the gateway's own routes a payment of an account that holds them all is started and settled, and
     * without any one of them it is not.
     */
    public function test_the_credentials_asked_for_are_those_a_payment_is_started_and_settled_with(): void
    {
        Schema::drop('business_settings');
        $this->buildWalletTopUpWorld();
        $this->thePlatformPaymobRow();
        $this->aCurrency(code: 'KWD', rate: 0.307);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['client_secret' => 'a-client-secret'])]);
        $this->assertSame(array_keys(self::ALL_OF_THEM), GatewayAccountSecrets::NEEDED_FOR_A_PAYMENT[self::PAYMOB]);

        foreach ([null, ...array_keys(self::ALL_OF_THEM)] as $number => $missing) {
            $account = $this->anAccountFor(country: 'KW', secrets: array_diff_key(self::ALL_OF_THEM, [(string) $missing => null]), company: (int) $this->kuwait->id);

            $this->assertSame($missing === null, $this->aPaymentIsStartedAndSettled(transaction: (string) (700100 + $number)), $missing === null ? 'with all of them' : "without {$missing}");
            $account->delete();
        }
    }

    public function test_every_gateway_that_may_have_accounts_says_what_a_payment_needs(): void
    {
        $this->assertSame([], array_diff([...$this->shippedGatewayList, 'fatoorah'], array_keys(GatewayAccountSecrets::NEEDED_FOR_A_PAYMENT)));
        foreach (GatewayAccountSecrets::NEEDED_FOR_A_PAYMENT as $gateway => $needed) {
            $this->assertNotSame([], $needed, $gateway);
            $this->assertSame([], array_diff($needed, GatewayAccountSecrets::NAMES), "{$gateway} needs what an account can hold");
        }

        config(['gcc.storefronts.payment_accounts.gateways' => [self::PAYMOB, 'a_new_gateway']]);
        $this->forgetWhatWasRemembered();
        try {
            app(GatewayAccountWriter::class)->write(
                account: app(GatewayAccountWriter::class)->accountOf(country: 'KW', gateway: 'a_new_gateway', environment: 'test'),
                secrets: self::ALL_OF_THEM,
                active: true,
            );
            $this->fail('a gateway nobody has said this of was switched on');
        } catch (GatewayAccountRefusedException $refusal) {
            $this->assertSame(['api_key', 'merchant_id'], $refusal->missingCredentials, 'until somebody does, it needs every credential an account can hold');
        }
    }

    public function test_an_empty_answer_keeps_the_stored_credential_and_what_is_not_asked_for_stays(): void
    {
        $account = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::HELD, 'public_key' => 'pk'], company: (int) $this->kuwait->id, webhookToken: 'the-address-in-use');

        $this->upsert(country: 'KW', options: ['--secrets' => 'secret_key', '--label' => 'Renamed'])
            ->expectsQuestion('secret_key (hidden; leave empty to keep the stored one)', '')
            ->assertSuccessful();

        $secrets = app(GatewayAccountSecrets::class);
        $this->assertSame([self::HELD, 'pk'], [$secrets->read(account: $account->refresh(), name: 'secret_key'), $secrets->read(account: $account, name: 'public_key')]);
        $this->assertSame(['Renamed', 'the-address-in-use', true], [$account->label, $account->webhook_path_token, $account->status]);

        $this->upsert(country: 'KW', options: ['--new-webhook-token' => true])->assertSuccessful();
        $this->assertNotSame('the-address-in-use', $account->refresh()->webhook_path_token);
    }

    /** The command reads the account and then waits for a secret to be typed, and in that time somebody else may have saved the same account. */
    public function test_a_write_adds_to_what_the_account_holds_by_then_and_puts_nothing_older_back(): void
    {
        $theirs = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => 'the older one'], company: (int) $this->saudi->id);
        $readBefore = PaymentGatewayAccount::query()->sole();
        $writer = app(GatewayAccountWriter::class);

        $writer->write(account: $theirs, company: (int) $this->kuwait->id, label: 'Theirs', secrets: ['secret_key' => self::HELD], active: false);
        $statements = [];
        DB::listen(static function (QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });
        $writer->write(account: $readBefore, secrets: ['hmac' => self::TYPED]);

        $account = PaymentGatewayAccount::query()->sole();
        $secrets = app(GatewayAccountSecrets::class);
        $this->assertSame(
            [self::HELD, self::TYPED],
            [$secrets->read(account: $account, name: 'secret_key'), $secrets->read(account: $account, name: 'hmac')],
        );
        $this->assertSame([(int) $this->kuwait->id, 'Theirs', false], [$account->legal_entity_id, $account->label, $account->status]);

        // SQLite has no row locks, so the statement that takes one is seen on MySQL and MariaDB only.
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $locks = array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'payment_gateway_accounts') && str_ends_with($sql, 'for update'));
            $this->assertCount(1, $locks, 'the row is read under a lock, so two writes at the same moment follow one another');
        }
    }

    public function test_a_country_gateway_or_mode_that_has_no_account_is_refused_with_its_reason(): void
    {
        foreach ([
            ['country' => 'EG', 'gateway' => self::PAYMOB, 'environment' => 'test', 'said' => 'EG is not one of the configured storefront countries.'],
            ['country' => 'KW', 'gateway' => 'stripe', 'environment' => 'test', 'said' => 'stripe is not one of the gateways that may be configured per company'],
            ['country' => 'KW', 'gateway' => self::PAYMOB, 'environment' => 'sandbox', 'said' => 'The environment is test or live.'],
        ] as $asked) {
            $this->artisan(self::COMMAND, ['country' => $asked['country'], 'gateway' => $asked['gateway'], 'environment' => $asked['environment'], '--secrets' => 'secret_key'])
                ->expectsOutputToContain($asked['said'])
                ->assertFailed();
        }
        $this->assertSame([], $this->rows());

        Schema::drop('payment_gateway_accounts');
        $this->forgetWhatWasRemembered();
        $this->upsert(country: 'KW', options: ['--secrets' => 'secret_key'])->expectsOutputToContain('Run the migrations first.')->assertFailed();
    }

    /** Two people ask for the first account of one country at the same moment: the table keeps the first and the second is told that it is there. */
    public function test_the_second_of_two_who_open_the_same_account_is_told_that_it_is_there(): void
    {
        $theirsArrives = true;
        // It is stored after the second has looked and found none, and before anything of the second is written.
        DB::connection()->beforeStartingTransaction(static function (Connection $connection) use (&$theirsArrives): void {
            if ($theirsArrives) {
                $theirsArrives = false;
                $connection->table('payment_gateway_accounts')->insert([
                    'storefront_country' => 'KW',
                    'gateway' => self::PAYMOB,
                    'environment' => 'test',
                    'label' => 'Theirs',
                    'status' => false,
                ]);
            }
        });

        try {
            app(GatewayAccountWriter::class)->open(country: 'KW', gateway: self::PAYMOB, environment: 'test', label: 'Mine', secrets: ['secret_key' => self::TYPED]);
            $this->fail('the second account should have been refused');
        } catch (GatewayAccountRefusedException $refusal) {
            $this->assertSame(translate('this_country_already_has_an_account_for_this_gateway_and_mode'), $refusal->shown);
        }
        $this->assertSame(['Theirs'], PaymentGatewayAccount::query()->pluck('label')->all());

        DB::table('payment_gateway_accounts')->delete();
        $theirsArrives = true;
        $this->upsert(country: 'KW', options: ['--label' => 'Mine'])->expectsOutputToContain('KW already has a test account for ' . self::PAYMOB)->assertFailed();
        $this->assertSame(['Theirs'], PaymentGatewayAccount::query()->pluck('label')->all(), 'and so is the second at the prompt of the server');
    }

    /* ----------------------------------------------------------------------------------- what is left of it */

    /** The line says which market's account it was and that nobody was signed in, and holds no credential in any form. */
    public function test_a_change_made_at_the_prompt_leaves_one_line_that_names_the_market_and_no_credential(): void
    {
        Schema::dropIfExists('audit_logs');
        (require database_path('migrations/' . self::AUDIT_TRAIL))->up();
        AuditLogger::forget();

        $this->upsert(country: 'KW', options: ['--secrets' => 'secret_key', '--label' => 'Kuwait'])
            ->expectsQuestion('secret_key (hidden; leave empty to keep the stored one)', self::TYPED)
            ->doesntExpectOutputToContain(self::TYPED)
            ->assertSuccessful();

        $line = DB::table('audit_logs')->sole();
        $this->assertSame(['payment.gateway_account_created', 'KW', (int) $this->kuwait->id], [$line->action, $line->storefront_country, (int) $line->legal_entity_id]);
        $this->assertStringNotContainsString(self::TYPED, json_encode($line));
        $this->assertStringNotContainsString((string) PaymentGatewayAccount::query()->sole()->getRawOriginal('credentials'), json_encode($line));

        Schema::drop('audit_logs');
    }

    /** What the panel shows of a refusal is looked up by its key, so a key nobody wrote the text of would be shown as itself. */
    public function test_every_reason_the_writer_gives_has_its_text_in_every_language_of_the_panel(): void
    {
        preg_match_all("/shown: translate\('([a-z_]+)'\)/", (string) file_get_contents(app_path('Services/Payments/GatewayAccountWriter.php')), $found);
        $keys = array_values(array_unique($found[1]));
        $this->assertGreaterThanOrEqual(6, count($keys));

        foreach (['en', 'sa', 'ae', 'bd', 'es', 'in', 'ks'] as $locale) {
            $words = array_merge(require resource_path("lang/{$locale}/messages.php"), require resource_path("lang/{$locale}/new-messages.php"));
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $words, "{$locale} has no text for {$key}");
                $this->assertNotSame(str_replace('_', ' ', $key), $words[$key], "{$locale} shows {$key} as it is spelled");
            }
        }
    }

    /* ----------------------------------------------------------------------------------------------- helpers */

    private function question(string $credential): string
    {
        return "{$credential} (hidden; leave empty to keep the stored one)";
    }

    /** One payment of Kuwait through Paymob's own start and return, signed as Paymob signs it for a company whose signing secret is the one above. */
    private function aPaymentIsStartedAndSettled(string $transaction): bool
    {
        $payment = $this->aPaymentStartedIn(country: 'KW', currency: 'KWD', amount: 12.5);
        $this->assertNotNull($this->theRecordOf($payment)?->accountId, 'it is taken through the account of Kuwait');

        $started = str_contains((string) $this->get('/payment/paymob/pay?payment_id=' . $payment->id)->headers->get('Location'), 'unifiedcheckout');
        if ($started) {
            $this->withSession(['payment_id' => $payment->id])->get($this->aSignedReturn(
                transaction: $transaction,
                amount: 12.5,
                secret: self::ALL_OF_THEM['hmac'],
                currency: 'KWD',
            ));
        }

        return $started && (bool) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid');
    }

    /** @param array<string, string|bool> $options */
    private function upsert(string $country, string $environment = 'test', array $options = []): PendingCommand
    {
        $this->forgetWhatWasRemembered();

        return $this->artisan(self::COMMAND, ['country' => $country, 'gateway' => self::PAYMOB, 'environment' => $environment] + $options);
    }

    /** @return list<array<string, mixed>> every stored account, as it is stored */
    private function rows(): array
    {
        return DB::table('payment_gateway_accounts')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }
}
