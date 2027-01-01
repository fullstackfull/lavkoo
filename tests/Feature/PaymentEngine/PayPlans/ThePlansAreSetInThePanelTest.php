<?php

namespace Tests\Feature\PaymentEngine\PayPlans;

use App\Enums\Payments\PaymentMethodKind;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PayPlanDraft;
use App\Models\PayPlanMark;
use App\Models\PayPlanPaper;
use App\Models\PayPlanVersion;
use App\Services\Payments\Bnpl\Plans\WidgetDemand;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\PayPlans\Data\PlanDraft;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Desk\PlanDesk;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakePlans;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\Support\Payments\ShowsPayPlans;
use Tests\TestCase;

/** The settings of the plans by the forms of the pages: a draft, a difference, a version, and who may do it. The companies are invented. */
class ThePlansAreSetInThePanelTest extends TestCase
{
    use OpensThePaymentPagesOnTheEngine;
    use ShowsPayPlans;

    private const HALVES = 'halves_trial';

    private const THIRDS = 'thirds_trial';

    private const PLANS = '/admin/payments/plans';

    private const OF_HALVES = '/admin/payments/gateways/' . self::HALVES . '/plans';

    private const ANOTHER_PERSON = 32;

    private const EVERYTHING_OPEN = ['market' => 'AE', 'product' => '1', 'cart' => '0', 'offers' => 'any'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOnTheEngine(known: array_map(
            static fn (string $key): FakeConnector => new FakeConnector(['key' => $key, 'words' => $key, 'methods' => [PaymentMethodKind::PAY_LATER]]),
            [self::HALVES, self::THIRDS],
        ));
        $this->installTheTablesOfThePlans();
        $this->layGoodsDown();
        $this->plansComeFrom();
        $this->pays(gateway: self::HALVES, market: 'AE', currency: 'AED');
        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class]);
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    #[Test]
    public function every_page_opens_and_says_what_stands(): void
    {
        $index = $this->inside($this->get(self::PLANS . '?market=AE')->assertOk()->getContent());
        $this->assertStringContainsString('name="places[' . self::HALVES . ']"', $index);
        $this->assertStringContainsString('name="places[' . self::THIRDS . ']"', $index);

        $paying = $this->inside($this->get(self::OF_HALVES . '?market=AE')->assertOk()->getContent());
        $this->assertStringContainsString(self::OF_HALVES . '/propose', $paying, 'a company that takes payments and was not decided about is proposed');
        $notPaying = $this->inside($this->get(self::OF_HALVES . '?market=SA')->assertOk()->getContent());
        $this->assertStringNotContainsString('/propose', $notPaying);

        $this->get(self::PLANS . '/preview?market=AE')->assertOk();
        $this->get('/admin/payments/gateways/cash_on_delivery/plans')->assertNotFound();
        $this->assertSame(0, PayPlanDraft::query()->count() + PayPlanVersion::query()->count(), 'looking writes nothing');
    }

    #[Test]
    public function a_lender_that_another_gateway_carries_is_set_up_by_its_own_name(): void
    {
        $valu = 'pay_later:valu';
        $this->assertStringNotContainsString($valu, $this->inside($this->get(self::PLANS . '?market=AE')->assertOk()->getContent()), 'nobody carries it');
        $assignment = PaymentAccountAssignment::query()->where(['market' => 'AE'])->sole();
        foreach (['valu' => 'pay_later', '' => 'bank_instalments'] as $programme => $kind) {
            PaymentAccountWay::query()->create([
                ...$assignment->only(['account_id', 'market', 'company_id', 'currency']), 'kind' => $kind, 'programme' => $programme, 'plan' => '', 'pays' => true, 'shows' => true,
            ]);
        }
        $assignment->forceFill(['methods' => ['pay_later', 'bank_instalments']])->save();

        $index = $this->inside($this->get(self::PLANS . '?market=AE')->assertOk()->getContent());
        $this->assertStringContainsString('name="places[' . $valu . ']"', $index);
        $this->assertStringContainsString('valU', $index);

        $ofValu = "/admin/payments/gateways/{$valu}/plans";
        $this->assertStringContainsString('/propose', $this->inside($this->get($ofValu . '?market=AE')->assertOk()->getContent()));
        $this->post($ofValu, ['cart' => '1'] + self::EVERYTHING_OPEN)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(self::PLANS . '/order', ['market' => 'AE', 'places' => [$valu => 2, self::HALVES => 1, 'nobody' => 3]])->assertSessionHasNoErrors()->assertRedirect();
        $this->publish();

        $this->assertSame([self::HALVES, $valu], $this->inForce()->order);
        $this->assertTrue($this->inForce()->shows(gateway: $valu, place: 'cart'));
        $this->get('/admin/payments/gateways/pay_later:/plans')->assertNotFound();
        $this->get(self::PLANS . '/preview?market=AE&provider=' . $valu)->assertOk()->assertSessionHasNoErrors();
        $this->get(self::PLANS . '/preview?market=XX')->assertSessionHasErrors('market');
    }

    #[Test]
    public function the_proposal_waits_in_the_draft_and_counts_when_it_is_published(): void
    {
        $this->post(self::OF_HALVES . '/propose', ['market' => 'AE', 'show' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, PayPlanDraft::query()->count());
        $this->assertFalse($this->inForce()->shows(gateway: self::HALVES, place: 'product'));
        $this->assertStringContainsString('name="seen"', $this->get(self::PLANS . '?market=AE')->assertOk()->getContent());

        $this->publish(words: 'the first');

        $this->assertTrue($this->inForce()->shows(gateway: self::HALVES, place: 'product'));
        $this->assertFalse($this->inForce()->shows(gateway: self::HALVES, place: 'cart'));
        $this->assertSame([0, 1], [PayPlanDraft::query()->count(), PayPlanVersion::query()->count()]);
        $line = DB::table('audit_logs')->where('action', 'payments.pay_plans_published')->sole();
        $this->assertSame('AE', $line->country ?? 'AE');
        $this->get(self::PLANS . '/versions/1?market=AE')->assertOk()->assertSee('the first');
    }

    #[Test]
    public function to_leave_it_hidden_is_a_decision_and_is_not_proposed_again(): void
    {
        $this->post(self::OF_HALVES . '/propose', ['market' => 'AE', 'show' => '0'])->assertRedirect();
        $this->publish();

        $this->assertTrue($this->inForce()->isDecided(gateway: self::HALVES));
        $this->assertFalse($this->inForce()->shows(gateway: self::HALVES, place: 'product'));
        $this->assertStringNotContainsString('/propose', $this->inside($this->get(self::OF_HALVES . '?market=AE')->getContent()));
    }

    #[Test]
    public function the_conditions_are_kept_as_they_are_written(): void
    {
        $this->post(self::OF_HALVES, [
            'cart' => '1', 'min' => '50.50', 'max' => '900', 'from' => '2027-09-01', 'until' => '2027-09-30', 'offers' => 'never',
            'only' => ['categories' => [7]], 'never' => ['products' => '41، 42', 'sellers' => '0, 5'],
        ] + self::EVERYTHING_OPEN)->assertSessionHasNoErrors()->assertRedirect();
        $this->publish();

        $says = $this->inForce()->of(gateway: self::HALVES);
        $this->assertSame(['50.50', '900', '2027-09-01', '2027-09-30', 'never'], [$says['min'], $says['max'], $says['from'], $says['until'], $says['offers']]);
        $this->assertSame([[7], [41, 42], [0, 5]], [$says['only']['categories'], $says['never']['products'], $says['never']['sellers']]);
        $this->get(self::OF_HALVES . '?market=AE')->assertOk()->assertSee('Rose soap');
    }

    #[Test]
    public function what_makes_no_sense_is_refused_and_nothing_is_kept(): void
    {
        foreach ([
            'min' => ['min' => '10.005'],
            'max' => ['min' => '100', 'max' => '50'],
            'until' => ['from' => '2027-09-02', 'until' => '2027-09-01'],
            'only.products' => ['only' => ['products' => '41, 99999']],
            'offers' => ['offers' => 'sometimes'],
        ] as $field => $says) {
            $this->post(self::OF_HALVES, $says + self::EVERYTHING_OPEN)->assertSessionHasErrors($field);
        }
        $this->assertSame(0, PayPlanDraft::query()->count());
    }

    #[Test]
    public function the_order_of_the_companies_is_the_one_that_was_written(): void
    {
        $this->post(self::PLANS . '/order', ['market' => 'AE', 'places' => [self::HALVES => 2, self::THIRDS => 1, 'not_a_company' => 1]])->assertSessionHasNoErrors();
        $this->publish();

        $this->assertSame([self::THIRDS, self::HALVES], $this->inForce()->order);
        $this->assertSame([], $this->inForce(market: 'SA')->order, 'another market keeps its own');
    }

    #[Test]
    public function a_draft_that_was_overtaken_is_not_published_until_it_is_brought_over(): void
    {
        $this->post(self::OF_HALVES, ['min' => '20'] + self::EVERYTHING_OPEN);
        $seen = $this->draft()->fingerprint();
        $this->marketShows('AE', [self::HALVES => ['max' => '500', 'product' => false], self::THIRDS => ['product' => true]]);

        $this->post(self::PLANS . '/draft/publish', ['market' => 'AE', 'seen' => $seen])->assertRedirect();
        $this->assertSame(1, PayPlanVersion::query()->count(), 'nothing of theirs is written over');

        $this->post(self::PLANS . '/draft/bring-over', ['market' => 'AE'])->assertRedirect();
        $this->publish();
        $says = $this->inForce()->of(gateway: self::HALVES);
        $this->assertSame(['20', '500', true], [$says['min'], $says['max'], $says['product']]);
        $this->assertTrue($this->inForce()->shows(gateway: self::THIRDS, place: 'product'));
    }

    #[Test]
    public function what_another_window_wrote_since_is_not_published_with_it(): void
    {
        $this->post(self::OF_HALVES, self::EVERYTHING_OPEN);
        $seen = $this->draft()->fingerprint();
        $this->post(self::OF_HALVES, ['cart' => '1'] + self::EVERYTHING_OPEN);

        $this->post(self::PLANS . '/draft/publish', ['market' => 'AE', 'seen' => $seen])->assertRedirect();
        $this->assertSame(0, PayPlanVersion::query()->count());
    }

    #[Test]
    public function a_version_is_gone_back_to_through_the_draft(): void
    {
        $this->marketShows('AE', [self::HALVES => ['product' => true]]);
        $this->marketShows('AE', [self::HALVES => ['product' => false]]);

        $this->post(self::PLANS . '/versions/1/back', ['market' => 'AE'])->assertRedirect();
        $this->assertFalse($this->inForce()->shows(gateway: self::HALVES, place: 'product'));
        $this->publish();
        $this->assertTrue($this->inForce()->shows(gateway: self::HALVES, place: 'product'));
        $this->assertSame(3, PayPlanVersion::query()->count());
    }

    #[Test]
    public function a_widget_the_contract_demands_cannot_be_hidden_or_narrowed_while_the_company_takes_payments(): void
    {
        $this->plansComeFrom(new FakePlans(self::HALVES, static fn () => null, demand: new WidgetDemand(words: 'trial', source: 'https://provider.example/contract', readOn: '2027-01-01')));
        $this->marketShows('AE', [self::HALVES => ['product' => true]]);
        $this->assertStringContainsString('https://provider.example/contract', $this->get(self::OF_HALVES . '?market=AE')->assertOk()->getContent());

        foreach ([['product' => '0'], ['min' => '100']] as $says) {
            $this->post(self::OF_HALVES, $says + self::EVERYTHING_OPEN)->assertRedirect();
            $this->assertStringNotContainsString('name="seen"', $this->get(self::PLANS . '?market=AE')->getContent());
            $this->post(self::PLANS . '/draft/publish', ['market' => 'AE', 'seen' => $this->draft()->fingerprint()])->assertRedirect();
            $this->assertSame(1, PayPlanVersion::query()->count());
        }

        DB::table('payment_gateway_offers')->delete();
        DB::table('payment_account_assignments')->delete();
        $this->forgetWhatWasRemembered();
        $this->publish();
        $this->assertSame(2, PayPlanVersion::query()->count(), 'a company that takes no payments demands nothing');
    }

    #[Test]
    public function a_paper_counts_when_another_person_approved_it(): void
    {
        $says = ['market' => 'AE', 'product' => 'Four', 'payments' => 4, 'gap_unit' => 'month', 'gap_count' => 1, 'fees' => '0', 'valid_from' => now()->toDateString(), 'valid_until' => now()->addMonth()->toDateString(), 'source' => 'Mail 12'];
        $this->post(self::OF_HALVES . '/papers', ['fees' => '0.001'] + $says)->assertSessionHasErrors('fees');
        $this->post(self::OF_HALVES . '/papers', $says)->assertSessionHasNoErrors();
        $paper = PayPlanPaper::query()->sole();
        $this->assertSame(['AED', self::LAYLA], [$paper->currency, $paper->written_by]);

        $this->post(self::OF_HALVES . "/papers/$paper->id/approve");
        $this->assertSame(0, PayPlanPaper::query()->inForce()->count(), 'nobody approves their own paper');

        $this->insertStaffEmployee(id: self::ANOTHER_PERSON, modules: array_keys(May::all()));
        $this->signInAsStaff(adminId: self::ANOTHER_PERSON);
        $this->post(self::OF_HALVES . "/papers/$paper->id/approve");
        $this->assertSame(1, PayPlanPaper::query()->inForce()->count());
        $this->get(self::OF_HALVES . '?market=AE')->assertOk()->assertSee('Mail 12');

        $this->post(self::OF_HALVES . "/papers/$paper->id/revoke");
        $this->assertSame(0, PayPlanPaper::query()->inForce()->count());
    }

    #[Test]
    public function a_logo_is_taken_only_with_where_it_is_from(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('logo.png', 200, 80);
        $this->post(self::OF_HALVES . '/mark', ['light' => $file])->assertSessionHasErrors('source');
        $this->post(self::OF_HALVES . '/mark', ['source' => 'https://provider.example/press'])->assertSessionHasErrors('light');
        $this->post(self::OF_HALVES . '/mark', ['light' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'), 'source' => 'x'])->assertSessionHasErrors('light');

        $this->post(self::OF_HALVES . '/mark', ['light' => $file, 'source' => 'https://provider.example/press'])->assertSessionHasNoErrors();
        $this->assertSame('https://provider.example/press', PayPlanMark::query()->sole()->source);
    }

    #[Test]
    public function an_employee_of_one_market_writes_in_no_other(): void
    {
        $this->signInAsStaff(adminId: self::NOUR);

        $this->get(self::PLANS . '?market=AE')->assertNotFound();
        $this->post(self::OF_HALVES . '/propose', ['market' => 'AE', 'show' => '1'])->assertNotFound();
        $this->post(self::OF_HALVES . '/mark', ['source' => 'x', 'light' => UploadedFile::fake()->image('a.png')])->assertForbidden();
        $this->post(self::OF_HALVES . '/propose', ['market' => 'KW', 'show' => '1'])->assertRedirect();
        $this->assertSame(['KW'], PayPlanDraft::query()->pluck('market')->all());
    }

    #[Test]
    public function without_the_tables_and_without_the_panel_there_is_no_page(): void
    {
        $this->turnThePanel(on: false);
        $this->get(self::PLANS)->assertRedirect(route('admin.payments.gateways.index'));
        $this->turnThePanel(on: true);
        array_map(Schema::dropIfExists(...), ['pay_plan_marks', 'pay_plan_papers', 'pay_plan_drafts', 'pay_plan_versions']);
        $this->forgetWhatWasRemembered();
        $this->get(self::PLANS)->assertNotFound();
    }

    private function pays(string $gateway, string $market, string $currency): void
    {
        $account = $this->aMerchant(company: $this->companyOf($market), country: $market, gateway: $gateway);
        $this->isOffered(market: $market, gateway: $gateway);
        $this->anAssignment(account: $account, market: $market, company: $this->companyOf($market), currency: $currency, instead: ['methods' => [PaymentMethodKind::PAY_LATER->value]]);
    }

    private function publish(?string $words = null): void
    {
        $this->post(self::PLANS . '/draft/publish', ['market' => 'AE', 'seen' => $this->draft()->fingerprint(), 'words' => $words])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function draft(): PlanDraft
    {
        return $this->app->make(PlanDesk::class)->draft(market: $this->app->make(MarketsOfTheShop::class)->find(market: 'AE'));
    }

    private function inForce(string $market = 'AE'): PlanSettings
    {
        return PlanSettings::fromArray(PayPlanVersion::query()->where('market', $market)->orderByDesc('number')->first()?->content);
    }

    private function layGoodsDown(): void
    {
        foreach (['categories', 'products', 'sellers', 'shops', 'translations'] as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, static function (Blueprint $blueprint) use ($table): void {
                $blueprint->id();
                $blueprint->string('name')->nullable();
                match ($table) {
                    'categories' => $blueprint->integer('position')->nullable(),
                    'shops' => [$blueprint->integer('seller_id')->nullable(), $blueprint->string('author_type')->nullable()],
                    'translations' => [$blueprint->string('translationable_type')->nullable(), $blueprint->integer('translationable_id')->nullable(), $blueprint->string('locale')->nullable(), $blueprint->string('key')->nullable(), $blueprint->text('value')->nullable()],
                    'products' => $blueprint->char('storefront_country', 2)->nullable(),
                    default => null,
                };
                $blueprint->softDeletes();
                $blueprint->timestamps();
            });
        }
        DB::table('categories')->insert(['id' => 7, 'name' => 'Soap']);
        DB::table('products')->insert([['id' => 41, 'name' => 'Rose soap'], ['id' => 42, 'name' => 'Mint soap']]);
        DB::table('sellers')->insert(['id' => 5]);
        DB::table('shops')->insert(['seller_id' => 5, 'name' => 'Trial shop']);
    }
}
