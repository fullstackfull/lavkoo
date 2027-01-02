<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontCurrency;
use App\Enums\Markets\CustomerEmail;
use App\Enums\Markets\UnitOfTheCurrency;
use App\Enums\Wallet\MarketBalanceKind;
use App\Models\StorefrontLegalDocument;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Storefront\MultiCountryMode;
use App\Services\Storefront\StorefrontLegalPublisher;
use App\Services\Storefront\StorefrontDefault;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontTaxApproval;
use App\Services\Storefront\StorefrontTaxWriter;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWhatANewMarketNeeds;
use Tests\Support\LaysMarketDrafts;

/**
 * What keeps the storefront screens safe when something goes wrong or someone does too much. A failure of the database is not a refusal of a service, and its message holds the statement
 * and the values bound to it: it must reach neither the toast nor the page, and the step must leave nothing behind. Every route that changes something has a throttle bucket of its own
 * family, and exceeding one answers 429 without touching the others. The routes, the role check, the requests, the services and the exception handler are the real ones.
 */
class AdminStorefrontSafetyTest extends AdminStorefrontScreenTestCase
{
    use BuildsWhatANewMarketNeeds;
    use LaysMarketDrafts;

    private const REASON = 'Decision of the launch meeting';

    private const WORDS = '<p>The terms of Kuwait.</p>';

    /** The throttle bucket of each route that changes something under admin/storefronts: one family for the lifecycle, one for writing a text and one for approving it. */
    private const BUCKET_OF_EACH_STEP = [
        'admin.storefronts.ready' => 'storefront-lifecycle',
        'admin.storefronts.activate' => 'storefront-lifecycle',
        'admin.storefronts.pause' => 'storefront-lifecycle',
        'admin.storefronts.resume' => 'storefront-lifecycle',
        'admin.storefronts.legal-texts.draft' => 'storefront-legal-write',
        'admin.storefronts.legal-texts.new-version' => 'storefront-legal-write',
        'admin.storefronts.legal-texts.edit' => 'storefront-legal-write',
        'admin.storefronts.legal-texts.discard' => 'storefront-legal-write',
        'admin.storefronts.legal-texts.approve' => 'storefront-legal-approve',
        'admin.storefronts.legal-texts.publish' => 'storefront-legal-approve',
        'admin.storefronts.legal-texts.revoke' => 'storefront-legal-approve',
        // Moving the platform's default market, and withdrawing the naming (I2-17). A family of its own rather than part of the lifecycle:
        // these two do not move one market through its states, they change what every visitor who has chosen no market is shown, so they
        // are allowed a tenth of the lifecycle's attempts and carry admin_step_up besides.
        'admin.storefronts.default.change' => 'storefront-default',
        'admin.storefronts.default.withdraw' => 'storefront-default',
        'admin.storefronts.several-countries.on' => 'storefront-default',
        'admin.storefronts.several-countries.off' => 'storefront-default',
        // The register of markets and the setup of one. The legal side of the setup shares the buckets the legal texts have.
        'admin.storefronts.markets.store' => 'storefront-market',
        'admin.storefronts.markets.update' => 'storefront-market',
        'admin.storefronts.markets.warehouse' => 'storefront-market',
        'admin.storefronts.markets.balances' => 'storefront-market',
        'admin.storefronts.markets.retire' => 'storefront-market',
        'admin.storefronts.markets.restore' => 'storefront-market',
        'admin.storefronts.markets.delete' => 'storefront-market',
        'admin.storefronts.markets.confirm' => 'storefront-market',
        'admin.storefronts.markets.confirm.withdraw' => 'storefront-market',
        'admin.storefronts.markets.company' => 'storefront-legal-write',
        'admin.storefronts.markets.tax' => 'storefront-legal-write',
        'admin.storefronts.markets.tax.approve' => 'storefront-legal-approve',
        'admin.storefronts.markets.legal-review' => 'storefront-legal-approve',
        'admin.storefronts.markets.drafts.lay' => 'storefront-market',
        'admin.storefronts.markets.amounts' => 'storefront-market',
        'admin.storefronts.markets.customer-email' => 'storefront-market',
        'admin.storefronts.markets.units' => 'storefront-market',
    ];

    /** The attempts a minute each family allows: the number is part of what keeps a screen from being hammered, so a change of it is a change of this test. */
    private const ATTEMPTS_A_MINUTE = ['storefront-lifecycle' => 30, 'storefront-legal-write' => 60, 'storefront-legal-approve' => 30, 'storefront-default' => 10, 'storefront-market' => 30];

    private const TABLES_THE_SCREENS_WRITE = ['storefront_legal_documents', 'business_settings', 'markets', 'legal_entities', 'system_tax_setups', 'taxes', 'inventory_locations'];

    // ---- a failure of the database is not a refusal ------------------------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function stepsOfBothScreens(): array
    {
        return array_map(static fn (string $route): array => [$route], array_combine(array_keys(self::BUCKET_OF_EACH_STEP), array_keys(self::BUCKET_OF_EACH_STEP)));
    }

    #[DataProvider('stepsOfBothScreens')]
    public function test_a_failure_of_the_database_in_any_step_is_an_error_page_that_shows_neither_the_statement_nor_its_values_and_leaves_nothing_behind(string $route): void
    {
        [$admin, $url, $form] = $this->theRequestOf($route);
        $this->signInAs($admin);
        config(['app.debug' => false, 'logging.default' => 'null']);
        $failure = $this->theDatabaseFailsOnTheNextWriteOfTheStorefrontTables();
        $before = $this->whatIsKept();

        $response = $this->post($url, $form);

        $response->assertStatus(500);
        $this->assertNotNull($failure->exception, 'the step reached the database');
        $valuesOfTheStatement = array_filter($failure->exception->getBindings(), static fn (mixed $value): bool => is_string($value) && strlen($value) >= 12);
        foreach ([$failure->exception->getMessage(), $failure->exception->getSql(), $failure->exception->getPrevious()->getMessage(), 'SQLSTATE', 'Deadlock', ...$valuesOfTheStatement] as $leak) {
            $this->assertStringNotContainsString($leak, $response->getContent(), "the error page shows '{$leak}'");
            $this->assertStringNotContainsString($leak, $this->toasts(), "a toast shows '{$leak}'");
        }
        $this->assertSame('', $this->toasts(), 'a failure of the database is not shown as a refusal');
        $this->assertSame($before, $this->whatIsKept(), 'the step left nothing behind: no row changed and no audit line was written');
    }

    /** What the steps write: the legal texts, the lifecycle records and the audit log. */
    private function whatIsKept(): array
    {
        $rowsOf = static fn ($query): array => $query->get()->map(static fn (object $row): array => (array) $row)->all();

        return [
            $rowsOf(DB::table('storefront_legal_documents')->orderBy('id')),
            $rowsOf(DB::table('business_settings')->where('type', 'like', 'storefront_%')->orderBy('type')),
            $rowsOf(DB::table('audit_logs')->orderBy('id')),
            ...array_map(
                static fn (string $table): array => Schema::hasTable($table) ? $rowsOf(DB::table($table)->orderBy('id')) : [],
                array_values(array_diff(self::TABLES_THE_SCREENS_WRITE, ['storefront_legal_documents', 'business_settings'])),
            ),
        ];
    }

    /**
     * The first insert or update into the tables the screens write fails the way a deadlock does: with the statement, the values bound to it and the driver's words in the message. The
     * object that is returned holds that exception once it was thrown.
     */
    private function theDatabaseFailsOnTheNextWriteOfTheStorefrontTables(): object
    {
        $failure = (object) ['exception' => null];

        DB::beforeExecuting(function (string $statement, array $bindings) use ($failure): void {
            // `delete` as well as insert and update: withdrawing the platform's default REMOVES the business_settings row rather than
            // writing one (StorefrontDefault::withdraw), so while this read only insert and update the armed failure never fired for that
            // route, it answered 302 instead of 500, and the case proved nothing. A route that changes something by deleting is still a
            // route that changes something.
            $isAWrite = preg_match('/^\s*(insert|update|delete)\b/i', $statement) === 1;
            $isOfTheStorefrontTables = array_filter(self::TABLES_THE_SCREENS_WRITE, static fn (string $table): bool => str_contains($statement, $table)) !== [];

            if ($isAWrite && $isOfTheStorefrontTables && $failure->exception === null) {
                $failure->exception = new QueryException(
                    connectionName: 'mysql',
                    sql: $statement,
                    bindings: $bindings,
                    previous: new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'),
                );

                throw $failure->exception;
            }
        });

        return $failure;
    }

    /**
     * The admin, the address and the form of one step, and the state it needs, built the way the screens build it (through the services) before the failure is armed.
     *
     * @return array{int, string, array<string, mixed>}
     */
    private function theRequestOf(string $route): array
    {
        $writer = self::LEGAL_WRITER;
        $approver = self::LEGAL_APPROVER;

        return match ($route) {
            'admin.storefronts.legal-texts.draft' => [$writer, route($route, 'KW'), ['document_type' => 'terms', 'locale' => 'en', 'template' => '<p>TEMPLATE: terms.</p>']],
            'admin.storefronts.legal-texts.edit' => [$writer, route($route, $this->aDraft()->id), ['body' => self::WORDS]],
            'admin.storefronts.legal-texts.discard' => [$writer, route($route, $this->aDraft()->id), ['reason' => 'Wrong template']],
            'admin.storefronts.legal-texts.approve' => [$approver, route($route, $text = $this->anEditedDraft()->id), ['body_hash' => $this->hashOf($text)]],
            'admin.storefronts.legal-texts.publish' => [$approver, route($route, $text = $this->anApprovedText()->id), ['body_hash' => $this->hashOf($text)]],
            'admin.storefronts.legal-texts.revoke' => [$approver, route($route, $this->aPublishedText()->id), ['reason' => 'A clause is wrong']],
            'admin.storefronts.legal-texts.new-version' => [$writer, route($route, $this->aPublishedText()->id), []],
            'admin.storefronts.ready' => [self::LIFECYCLE_ADMIN, route($route, $this->aStorefrontIn(StorefrontLifecycle::DRAFT)), ['reason' => self::REASON]],
            'admin.storefronts.activate' => [self::LIFECYCLE_ADMIN, route($route, $this->aStorefrontIn(StorefrontLifecycle::READY)), ['reason' => self::REASON, 'reference' => 'Minutes of the launch meeting']],
            'admin.storefronts.pause' => [self::LIFECYCLE_ADMIN, route($route, $this->aStorefrontIn(StorefrontLifecycle::ACTIVE)), ['mode' => StorefrontLifecycle::BROWSE_ONLY, 'reason' => self::REASON]],
            'admin.storefronts.resume' => [self::LIFECYCLE_ADMIN, route($route, $this->aStorefrontIn(StorefrontLifecycle::PAUSED)), ['reason' => self::REASON]],
            // The default mover and not the lifecycle admin: these two carry the DEFAULT_STOREFRONT permission of their own, so signing in as
            // the lifecycle admin would be refused before the database was ever reached and the test would prove nothing about a failure.
            'admin.storefronts.default.change' => [self::DEFAULT_MOVER, route($route, $this->aStorefrontIn(StorefrontLifecycle::ACTIVE)), ['reason' => self::REASON]],
            // A default has to BE recorded first, or withdraw answers 'no recorded default storefront' with a redirect and never reaches the
            // database at all -- which is the documented behaviour of that route and would make this case prove nothing. Recorded through
            // the service, which is how this method builds every other step's state.
            'admin.storefronts.default.withdraw' => [self::DEFAULT_MOVER, route($route), $this->withARecordedDefault(['reason' => self::REASON])],
            // The panel's own switch: on from a shop of one country, off from one that the panel, and not the server, turned on.
            'admin.storefronts.several-countries.on' => [self::DEFAULT_MOVER, route($route), $this->whereSeveralCountriesAre(isOn: false, form: ['reason' => self::REASON])],
            'admin.storefronts.several-countries.off' => [self::DEFAULT_MOVER, route($route), $this->whereSeveralCountriesAre(isOn: true, form: ['reason' => self::REASON])],
            default => $this->theRequestOfAStepOfTheRegister(route: $route),
        };
    }

    /**
     * The shop as its server leaves it, with the switch of several countries where the panel put it, and the form handed back so the caller reads as one expression.
     *
     * @param array<string, string> $form
     * @return array<string, string>
     */
    private function whereSeveralCountriesAre(bool $isOn, array $form): array
    {
        foreach (config('gcc.multi_country.turns_on') as $switch) {
            config([$switch => false]);
        }
        config(['gcc.multi_country.turned_on' => []]);

        if ($isOn) {
            app(MultiCountryMode::class)->turnOn(by: 'the safety test', reason: self::REASON);
        }

        return $form;
    }

    /**
     * A shop that prepares a market, whichever shop the test runs in: one that prepares none has no such step.
     *
     * @return array<string, string> the step names no market
     */
    private function whereAMarketIsPrepared(): array
    {
        $this->thisShopPrepares([$this->jordan()]);

        return [];
    }

    /**
     * The steps of the register, on Egypt, which was added to it and has nothing yet.
     *
     * @return array{int, string, array<string, mixed>}
     */
    private function theRequestOfAStepOfTheRegister(string $route): array
    {
        $this->buildWhatANewMarketNeeds();
        $this->withTheAccountsOfTheMarkets();
        $this->addMarket($this->egypt());
        $confirmation = ['confirmed_by' => 'The provider of the test world', 'reference' => 'Contract 7 of the provider', 'confirmed_on' => now()->subDay()->toDateString()];
        [$lifecycle, $writer, $approver] = [self::LIFECYCLE_ADMIN, self::LEGAL_WRITER, self::LEGAL_APPROVER];

        return match (substr($route, strlen('admin.storefronts.markets.'))) {
            'store' => [$lifecycle, route($route), ['country' => 'JO', 'name' => 'Jordan', 'path' => 'jo', 'currency' => 'JOD', 'decimals' => '3', 'timezone' => 'Asia/Amman']],
            'update' => [$lifecycle, route($route, 'EG'), ['parts' => ['identity'], 'name' => 'Arab Republic of Egypt', 'path' => 'eg']],
            'warehouse', 'balances' => [$lifecycle, route($route, 'EG'), []],
            'retire', 'delete' => [$lifecycle, route($route, 'EG'), ['reason' => self::REASON]],
            'restore' => [$lifecycle, route($route, $this->aRetiredEgypt()), ['reason' => self::REASON]],
            'confirm' => [$lifecycle, route($route, ['EG', StorefrontPaymentMethods::CASH_ON_DELIVERY]), $confirmation],
            'confirm.withdraw' => [$lifecycle, route($route, [$this->anEgyptThatTakesCash(), StorefrontPaymentMethods::CASH_ON_DELIVERY]), []],
            'company' => [$writer, route($route, 'EG'), ['legal_name' => 'Example Egypt Trading']],
            'tax' => [$writer, route($route, 'EG'), ['type' => StorefrontTaxWriter::ORDER_WISE, 'rates' => [['name' => 'VAT of the test world', 'rate' => '14']]]],
            'tax.approve' => [$approver, route($route, 'EG'), ['decision' => StorefrontTaxApproval::DECISION_NO_TAX, ...array_diff_key($confirmation, ['confirmed_on' => true])]],
            'legal-review' => [$approver, route($route, $this->anEgyptWithItsTexts()), $confirmation],
            'drafts.lay' => [$lifecycle, route($route, $this->whereAMarketIsPrepared()), []],
            'amounts' => [$lifecycle, route($route, 'EG'), [StorefrontCurrency::STOREFRONT_AMOUNTS[0] => '50']],
            'customer-email' => [$lifecycle, route($route, 'EG'), ['customer_email' => CustomerEmail::cases()[0]->value]],
            'units' => [$lifecycle, route($route, $this->anEgyptWithTwoUnits()), ['unit_of_the_prices' => UnitOfTheCurrency::cases()[0]->value]],
        };
    }

    /** A market whose currency was given a new unit and kept its code, in a shop that prepares one. */
    private function anEgyptWithTwoUnits(): string
    {
        $this->thisShopPrepares([[...$this->draftOfEgypt(), 'currency_has_two_units' => true]]);

        return 'EG';
    }

    private function withTheAccountsOfTheMarkets(): void
    {
        foreach (MarketBalanceKind::cases() as $kind) {
            foreach ([$kind->accountsTable() => 'market', $kind->ledgerTable() => MarketBalanceKind::MARKET_COLUMN] as $table => $market) {
                Schema::create($table, static function (Blueprint $columns) use ($market): void {
                    $columns->id();
                    $columns->string($market, 2)->nullable();
                });
                $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists($table));
            }
        }
        config(['gcc.storefronts.market_accounts.enabled' => true]);
    }

    private function aRetiredEgypt(): string
    {
        app(MarketRegisterWriter::class)->retire(code: 'EG', by: 'the safety test', reason: self::REASON);

        return 'EG';
    }

    private function anEgyptThatTakesCash(): string
    {
        $this->giveItsCashOnDelivery('EG');

        return 'EG';
    }

    private function anEgyptWithItsTexts(): string
    {
        $this->giveItsLegalTexts('EG');

        return 'EG';
    }

    /** Records a default so that withdrawing it has something to withdraw, and hands the form back so the caller reads as one expression. */
    private function withARecordedDefault(array $form): array
    {
        app(StorefrontDefault::class)->change(
            country: $this->aStorefrontIn(StorefrontLifecycle::ACTIVE),
            by: 'the safety test',
            reason: self::REASON,
        );

        return $form;
    }

    private function publisher(): StorefrontLegalPublisher
    {
        return app(StorefrontLegalPublisher::class);
    }

    private function hashOf(int $textId): string
    {
        return (string) StorefrontLegalDocument::query()->findOrFail($textId)->body_hash;
    }

    private function aDraft(): StorefrontLegalDocument
    {
        return $this->publisher()->draftFromTemplate(country: 'KW', documentType: 'terms', locale: 'en', template: '<p>TEMPLATE: terms.</p>', author: self::LEGAL_WRITER);
    }

    private function anEditedDraft(): StorefrontLegalDocument
    {
        $draft = $this->aDraft();

        return $this->publisher()->edit(textId: $draft->id, body: self::WORDS, editor: self::LEGAL_WRITER);
    }

    private function anApprovedText(): StorefrontLegalDocument
    {
        $draft = $this->anEditedDraft();

        return $this->publisher()->approve(textId: $draft->id, approver: self::LEGAL_APPROVER);
    }

    private function aPublishedText(): StorefrontLegalDocument
    {
        $approved = $this->anApprovedText();

        return $this->publisher()->publish(textId: $approved->id, publisher: self::LEGAL_APPROVER);
    }

    /** A storefront in the state a step needs; its address. */
    private function aStorefrontIn(string $state, string $country = 'KW'): string
    {
        $lifecycle = app(StorefrontLifecycle::class);
        $this->meetThePrerequisitesOf($country);
        $stepsToGetThere = [
            fn () => $lifecycle->markReady(country: $country, by: 'The head of the market', reason: self::REASON),
            fn () => $lifecycle->activate(country: $country, by: 'The head of the market', reference: 'Minutes of the launch meeting', reason: self::REASON),
            fn () => $lifecycle->pause(country: $country, mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the market', reason: self::REASON),
        ];

        foreach (array_slice($stepsToGetThere, 0, (int) array_search($state, [StorefrontLifecycle::DRAFT, StorefrontLifecycle::READY, StorefrontLifecycle::ACTIVE, StorefrontLifecycle::PAUSED], true)) as $step) {
            $step();
        }

        return $country;
    }

    // ---- every route that changes something is throttled --------------------------------------------------------------------------------------

    public function test_every_route_that_changes_something_under_the_storefront_screens_has_the_throttle_bucket_of_its_family(): void
    {
        $changing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RegisteredRoute $route): bool => str_starts_with($route->uri(), 'admin/storefronts') && array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()) !== [])
            ->mapWithKeys(fn (RegisteredRoute $route): array => [(string) $route->getName() => $route]);

        $this->assertEqualsCanonicalizing(array_keys(self::BUCKET_OF_EACH_STEP), $changing->keys()->all(), 'a route that changes something was added or removed: name its bucket here');

        foreach ($changing as $name => $route) {
            $throttles = array_values(array_filter($route->gatherMiddleware(), static fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'throttle:')));

            $this->assertCount(1, $throttles, "{$name} has one throttle middleware");
            $bucket = self::BUCKET_OF_EACH_STEP[$name];
            $this->assertSame('throttle:' . self::ATTEMPTS_A_MINUTE[$bucket] . ",1,{$bucket}", $throttles[0], "{$name} allows the attempts a minute of its family, in the bucket of its family");
        }
    }

    public function test_exceeding_a_bucket_answers_429_and_the_other_buckets_are_not_touched(): void
    {
        $this->signInAs(self::MASTER);

        for ($attempt = 1; $attempt <= self::ATTEMPTS_A_MINUTE['storefront-lifecycle']; $attempt++) {
            $this->post(route('admin.storefronts.resume', 'KW'), ['reason' => self::REASON])->assertRedirect();
        }
        $this->assertToastContains('only a paused storefront can be resumed');

        $this->post(route('admin.storefronts.resume', 'KW'), ['reason' => self::REASON])->assertStatus(429);
        $this->post(route('admin.storefronts.pause', 'KW'), ['mode' => StorefrontLifecycle::BROWSE_ONLY, 'reason' => self::REASON])->assertStatus(429);

        $this->post(route('admin.storefronts.legal-texts.draft', 'KW'), ['document_type' => 'terms', 'locale' => 'en', 'template' => '<p>TEMPLATE: terms.</p>'])->assertRedirect();
        $this->assertSame(1, StorefrontLegalDocument::query()->count(), 'the bucket of writing a text is not the bucket of the lifecycle');
    }
}
