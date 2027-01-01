<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxGap;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxMethod;
use App\Enums\Odoo\TaxRegistrationState;
use App\Enums\Odoo\TaxRounding;
use App\Enums\Odoo\TaxRuleState;
use App\Enums\Odoo\TaxTreatment;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\SendingRehearsal;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxProposals;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\TaxWords;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsTaxFiles;

class ThePagesOfTheTaxFileTest extends AdminPagesTestCase
{
    use BuildsTaxFiles;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->buildTaxTables();
        $this->turnLegalEntitiesOn();
        $this->registerEntity('AE');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');
        parent::tearDown();
    }

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    public function test_every_page_opens_with_nothing_in_it_and_writes_nothing(): void
    {
        foreach (['index', 'sources', 'report'] as $page) {
            $this->get(route('admin.accounting.odoo.taxes.' . $page))->assertOk();
        }
        $this->assertSame(0, OdooTaxRule::query()->count());
        $this->assertSame(0, OdooTaxDecision::query()->count());
    }

    public function test_the_pages_say_so_while_the_tables_are_not_there(): void
    {
        Schema::drop('odoo_tax_rules');
        $this->get(route('admin.accounting.odoo.taxes.index'))->assertOk()->assertSee(translate('tax_tables_are_not_there'));
    }

    public function test_an_employee_without_the_module_is_let_nowhere(): void
    {
        $this->actingAs(Admin::query()->findOrFail(4), 'admin');
        $rule = $this->taxRule(['country' => 'AE']);
        $this->get(route('admin.accounting.odoo.taxes.index'));
        $this->post(route('admin.accounting.odoo.taxes.switch', ['entity' => self::COMPANY]), ['ability' => TaxSwitches::DECIDE, 'is_on' => 1]);
        $this->post(route('admin.accounting.odoo.taxes.rule.switch', $rule->id), ['is_on' => 0]);

        $this->assertFalse(app(TaxSwitches::class)->isOn(TaxSwitches::DECIDE, self::COMPANY));
        $this->assertTrue($rule->refresh()->is_on);

        $this->actingAs(Admin::query()->findOrFail(5), 'admin');
        $this->get(route('admin.accounting.odoo.taxes.index'))->assertOk()->assertSee(translate('tax_what_is_on'));
    }

    public function test_a_switch_and_the_answers_are_kept_for_the_company_that_was_named(): void
    {
        $of = ['entity' => self::COMPANY];
        $this->post(route('admin.accounting.odoo.taxes.switch', $of), ['ability' => TaxSwitches::DECIDE, 'is_on' => 1])->assertRedirect();
        $this->get(route('admin.accounting.odoo.taxes.index', $of))->assertOk()->assertSee('<option value="placed" selected', false);
        $this->post(route('admin.accounting.odoo.taxes.answers', $of), ['day' => 'delivered'])->assertRedirect();

        $this->assertTrue(app(TaxSwitches::class)->isOn(TaxSwitches::DECIDE, self::COMPANY));
        $this->assertFalse(app(TaxSwitches::class)->isOn(TaxSwitches::HOLD, self::COMPANY));
        $this->assertSame('delivered', app(TaxPolicies::class)->dayOf(self::COMPANY));
        $this->post(route('admin.accounting.odoo.taxes.switch', ['entity' => 99]), ['ability' => TaxSwitches::DECIDE, 'is_on' => 1])->assertNotFound();
        $this->post(route('admin.accounting.odoo.taxes.switch'), ['ability' => TaxSwitches::DECIDE, 'is_on' => 1])->assertNotFound();
    }

    public function test_a_proposal_goes_the_whole_way_to_a_rule_that_decides(): void
    {
        $of = ['entity' => self::COMPANY];
        $this->post(route('admin.accounting.odoo.taxes.sources.bring-in', $of))->assertRedirect();
        $this->get(route('admin.accounting.odoo.taxes.sources', $of))->assertOk()->assertSee(translate('tax_take_over'));
        $proposal = OdooTaxRule::query()->where(['country' => 'AE', 'code' => 'vat'])->sole();
        $ofAnother = OdooTaxRule::query()->where('country', 'SA')->firstOrFail();

        $this->post(route('admin.accounting.odoo.taxes.adopt', ['proposal' => $ofAnother->id] + $of))->assertNotFound();
        $this->post(route('admin.accounting.odoo.taxes.adopt', ['proposal' => $proposal->id] + $of))->assertRedirect();
        $rule = OdooTaxRule::query()->where('legal_entity_id', self::COMPANY)->sole();
        $page = route('admin.accounting.odoo.taxes.rule', $rule->id);
        $this->get($page)->assertOk()->assertSee(translate('tax_missing_reading'));
        $this->get(route('admin.accounting.odoo.taxes.rule', $proposal->id))->assertNotFound();

        $this->post(route('admin.accounting.odoo.taxes.rule.approve', $rule->id));
        $this->assertNull($rule->refresh()->approved_at);

        $this->post(route('admin.accounting.odoo.taxes.rule.save', $rule->id), $this->written())->assertSessionHasNoErrors();
        $rule->refresh();
        $this->assertSame(['to' => ['home', 'KW']], $rule->conditions);
        $this->assertSame(TaxProposals::READ, $rule->source_reading);
        $this->post(route('admin.accounting.odoo.taxes.rule.approve', $rule->id));
        $this->post(route('admin.accounting.odoo.taxes.rule.switch', $rule->id), ['is_on' => 1]);
        $this->assertTrue($rule->refresh()->decides());
        $this->get($page)->assertOk()->assertSee(translate('tax_rule_is_not_edited'));

        $this->post(route('admin.accounting.odoo.taxes.rule.save', $rule->id), ['title' => 'Changed'] + $this->written());
        $this->assertSame('Ten', $rule->refresh()->title);
        $this->post(route('admin.accounting.odoo.taxes.rule.revise', $rule->id))->assertRedirect();
        $this->assertSame([1, 2], OdooTaxRule::query()->where('legal_entity_id', self::COMPANY)->orderBy('version')->pluck('version')->all());
        $this->post(route('admin.accounting.odoo.taxes.rule.end', $rule->id), ['ends_on' => '2027-12-31']);
        $this->assertSame('2027-12-31', $rule->refresh()->ends_on->format('Y-m-d'));
    }

    public function test_the_number_of_a_registration_is_written_and_never_shown_again(): void
    {
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $this->post(route('admin.accounting.odoo.taxes.registration', ['entity' => self::COMPANY]), ['tax_kind' => 'consumption', 'state' => 'registered', 'number' => 'INVENTED-7', 'begins_on' => '2026-01-01'])->assertSessionHasNoErrors();

        $this->assertSame('INVENTED-7', OdooTaxRegistration::query()->sole()->number);
        $this->get(route('admin.accounting.odoo.taxes.index'))->assertOk()->assertDontSee('INVENTED-7');
    }

    public function test_the_report_and_its_file_show_what_is_open_beside_the_sums(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->registeredFor(['country' => 'AE']);
        $this->taxRule(['country' => 'AE']);
        app(TaxDesk::class)->ask([$this->line(['country' => 'AE', 'currency' => 'AED', 'chargedTax' => '9'])]);
        app(TaxDesk::class)->ask([$this->line(['id' => '2', 'country' => 'AE', 'currency' => 'AED', 'taxDate' => '2020-06-15'])]);
        app(TaxDesk::class)->ask([$this->line(['id' => '3', 'country' => 'YY', 'currency' => 'AED'])]);

        $period = ['entity' => self::COMPANY, 'from' => '2026-06-01', 'until' => '2026-06-30'];
        $this->get(route('admin.accounting.odoo.taxes.report', $period))->assertOk()->assertSee(translate('tax_not_in_the_sums'))->assertSee('100.00')->assertSee('10.00');
        $file = $this->get(route('admin.accounting.odoo.taxes.report.file', $period))->assertOk()->streamedContent();
        $this->assertStringContainsString('not_decided', $file);
        $this->assertStringContainsString('ordinary', $file);
        $this->get(route('admin.accounting.odoo.taxes.index'))->assertOk()->assertSee(translate('tax_gap_no_rule'));
    }

    public function test_a_rehearsal_is_refused_while_it_is_off_and_names_what_is_missing_when_on(): void
    {
        $of = ['entity' => self::COMPANY];
        $this->post(route('admin.accounting.odoo.taxes.sending.rehearse', $of));
        $this->assertToastContains(translate('tax_switch_is_off'));

        $this->post(route('admin.accounting.odoo.taxes.sending', $of), ['sent_by' => 'odoo', 'document_language' => 'ar', 'document_currency' => 'AED'])->assertSessionHasNoErrors();
        $this->taxesAreOn(self::COMPANY, TaxSwitches::REHEARSE);
        $this->post(route('admin.accounting.odoo.taxes.sending.rehearse', $of));
        $this->get(route('admin.accounting.odoo.taxes.index'))->assertOk()->assertSee(translate('tax_sending_no_registration'))->assertDontSee(translate('tax_sending_no_sender'));
    }

    public function test_everything_a_row_can_hold_has_a_word(): void
    {
        $topics = collect(app(TaxProposals::class)->countries())->flatMap(static fn (string $country): array => app(TaxProposals::class)->leadsOf($country));
        $words = [
            'tax_kind_' => array_column(TaxKind::cases(), 'value'), 'tax_direction_' => array_column(TaxDirection::cases(), 'value'),
            'tax_treatment_' => array_column(TaxTreatment::cases(), 'value'), 'tax_state_' => array_column(TaxRuleState::cases(), 'value'),
            'tax_method_' => array_column(TaxMethod::cases(), 'value'), 'tax_rounding_' => array_column(TaxRounding::cases(), 'value'),
            'tax_registration_' => array_column(TaxRegistrationState::cases(), 'value'), 'tax_gap_' => array_column(TaxGap::cases(), 'value'),
            'tax_fact_' => TaxQuestion::FACTS, 'tax_switch_' => TaxSwitches::ALL, 'tax_day_' => TaxPolicies::DAYS, 'tax_side_' => TaxAnswers::SIDES,
            'tax_seat_' => [...TaxAnswers::COLLECTORS, ...TaxAnswers::DEBTORS, TaxAnswers::AS_THE_REST], 'tax_part_' => TaxAnswers::SALE_KINDS,
            'tax_about_' => [TaxAnswers::SELLING_COMPANY, TaxAnswers::COLLECTOR, TaxAnswers::SELLER_GOODS, TaxAnswers::SIDE], 'tax_when_' => ['registered', 'not_registered'],
            'tax_topic_' => $topics->pluck('topic')->unique()->all(), 'tax_reading_' => $topics->pluck('reading')->unique()->all(),
            'tax_differs_' => ['company', 'active', 'use', 'method', 'rate', 'next_base', 'rounding', 'gone'], 'tax_sending_by_' => SendingRehearsal::SENDERS,
        ];
        foreach ($words as $start => $values) {
            foreach ($values as $value) {
                $this->assertNotSame($start . $value, TaxWords::say($start . $value));
            }
        }
        foreach ([...array_map(static fn (string $one): string => "tax_collector_{$one}_means", TaxAnswers::COLLECTORS), ...array_map(static fn (string $one): string => "tax_debtor_{$one}_means", [...TaxAnswers::DEBTORS, TaxAnswers::AS_THE_REST]), ...array_map(static fn (string $one): string => "tax_side_{$one}_means", TaxAnswers::SIDES)] as $meaning) {
            $this->assertNotSame($meaning, TaxWords::say($meaning));
        }
        foreach (['tax_kind', 'tax_direction', 'tax_treatment', 'tax_state', 'tax_method', 'tax_rounding'] as $name) {
            $this->assertNotSame($name, TaxWords::say($name));
        }
        foreach (TaxSwitches::ALL as $ability) {
            $this->assertNotSame("tax_switch_{$ability}_help", TaxWords::say("tax_switch_{$ability}_help"));
        }
    }

    /** @return array<string, mixed> */
    private function written(): array
    {
        return [
            'title' => 'Ten', 'tax_kind' => 'consumption', 'direction' => 'sale', 'treatment' => 'ordinary', 'worked_by' => 'percent', 'rate' => '10', 'rounding' => 'line',
            'sequence' => 20, 'needs_registration' => 1, 'state' => 'documented', 'source_url' => 'https://law.example/tax', 'source_article' => '7', 'is_read' => 1,
            'begins_on' => '2026-01-01', 'last_checked_on' => '2026-05-01', 'checked_by' => 'An accountant with a name', 'conditions' => ['to' => 'home, KW', 'from' => ''],
            'examples' => [['amount' => '110', 'includes_tax' => 1, 'decimals' => 2, 'quantity' => '1', 'tax' => '10'], ['amount' => '100', 'decimals' => 2, 'quantity' => '1', 'tax' => '10'], ['amount' => '', 'tax' => '']],
        ];
    }
}
