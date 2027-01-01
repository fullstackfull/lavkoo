<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Models\Admin;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxSendingSetting;
use App\Services\Odoo\Taxes\SendingRehearsal;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxFile;
use App\Services\Odoo\Taxes\TaxFinancialEvents;
use App\Services\Odoo\Taxes\TaxProposals;
use App\Services\Odoo\Taxes\TaxReport;
use App\Services\Odoo\Taxes\TaxRuleWatch;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Data\LocalRef;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsTaxFiles;
use Tests\TestCase;

class ATaxFileIsWrittenByAPersonTest extends TestCase
{
    use BuildsTaxFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxFiles();
        Http::preventStrayRequests();
    }

    public function test_the_register_brings_in_proposals_that_are_off_and_decide_nothing(): void
    {
        $brought = app(TaxProposals::class)->bringIn();
        $this->assertSame($brought, app(TaxProposals::class)->bringIn());

        $this->assertGreaterThan(0, $brought);
        $this->assertSame($brought, OdooTaxRule::query()->where(['legal_entity_id' => 0, 'state' => 'proposed', 'is_on' => false])->whereNull('approved_at')->whereNotNull('source_url')->count());

        $this->taxesAreOn(self::COMPANY);
        $this->registeredFor(['country' => 'SA']);
        $row = app(TaxDesk::class)->ask([$this->line(['country' => 'SA'])])->sole();
        $this->assertSame('rule_only_proposed', $row->missing);
        $this->assertNull($row->tax);
    }

    public function test_no_page_was_read_and_the_register_says_so_of_every_lead(): void
    {
        foreach (app(TaxProposals::class)->countries() as $country) {
            foreach (app(TaxProposals::class)->leadsOf($country) as $lead) {
                $this->assertNotSame(TaxProposals::READ, $lead['reading']);
            }
        }
    }

    public function test_a_proposal_is_approved_only_with_everything_a_person_has_to_bring(): void
    {
        $entity = $this->registerEntity('AE');
        $file = app(TaxFile::class);
        $rule = $file->adopt($this->taxRule(['legal_entity_id' => 0, 'state' => 'proposed', 'begins_on' => null, 'approved_at' => null, 'is_on' => false]), $entity);
        $this->assertSame($entity->id, $rule->legal_entity_id);
        $this->assertFalse($rule->is_on);
        $this->assertFalse($file->switch($rule, true));

        foreach (['tax_missing_state', 'tax_missing_source', 'tax_missing_reading', 'tax_missing_first_day', 'tax_missing_check'] as $missing) {
            $this->assertContains($missing, $file->approve($rule, $this->admin()));
        }

        $file->change($rule, ['state' => 'documented', 'source_url' => 'https://law.example/tax', 'source_article' => '7', 'source_reading' => 'read', 'begins_on' => '2026-01-01', 'last_checked_on' => '2026-05-01', 'checked_by' => 'ChatGPT']);
        $this->assertSame(['tax_missing_person'], $file->approve($rule, $this->admin()));

        $file->change($rule, ['checked_by' => 'An accountant with a name']);
        $this->assertSame(['tax_proof_examples_missing'], $file->approve($rule, $this->admin()));

        $within = ['amount' => '110', 'includes_tax' => true, 'tax' => '10'];
        $file->change($rule, ['examples' => [$within, ['amount' => '100', 'includes_tax' => false, 'tax' => '11']]]);
        $this->assertSame(['tax_proof_example_differs'], $file->approve($rule, $this->admin()));

        $file->change($rule, ['examples' => [$within, ['amount' => '100', 'includes_tax' => false, 'tax' => '10']]]);
        $this->assertSame([], $file->approve($rule, $this->admin()));
        $this->assertTrue($file->switch($rule, true));
        $this->assertFalse($file->change($rule, ['rate' => '99']), 'an approved rule is not edited');

        $next = $file->revise($rule);
        $this->assertSame([2, false, null], [$next->version, $next->is_on, $next->approved_at]);
    }

    public function test_a_rule_does_not_end_before_a_day_it_already_decided(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->registeredFor();
        $rule = $this->taxRule();
        app(TaxDesk::class)->ask([$this->line()]);

        $this->assertFalse(app(TaxFile::class)->end($rule, '2026-06-14'));
        $this->assertTrue(app(TaxFile::class)->end($rule, '2026-06-15'));
    }

    public function test_a_new_registration_ends_the_one_before_it_and_its_number_is_not_readable_in_the_table_or_the_trail(): void
    {
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $entity = $this->registerEntity('AE');
        $file = app(TaxFile::class);
        $file->register($entity, ['tax_kind' => 'consumption', 'state' => 'not_registered', 'begins_on' => '2026-01-01'], $this->admin());
        $file->register($entity, ['tax_kind' => 'consumption', 'state' => 'registered', 'begins_on' => '2026-06-15', 'number' => 'INVENTED-1'], $this->admin());

        $this->assertSame('2026-06-14', OdooTaxRegistration::query()->orderBy('begins_on')->first()->ends_on->format('Y-m-d'));
        $this->assertSame('INVENTED-1', OdooTaxRegistration::query()->orderByDesc('begins_on')->first()->number);
        $this->assertStringNotContainsString('INVENTED', (string) DB::table('odoo_tax_registrations')->orderByDesc('begins_on')->value('number'));
        $this->assertStringNotContainsString('INVENTED', DB::table('audit_logs')->pluck('after')->implode(' '));
    }

    public function test_the_report_takes_corrections_off_counts_open_lines_apart_and_shows_what_was_charged(): void
    {
        $this->taxesAreOn(self::COMPANY);
        $this->registeredFor();
        $this->taxRule();
        $desk = app(TaxDesk::class);
        $desk->ask([$this->line(['chargedTax' => '9.5'])]);
        $desk->ask([$this->line(['id' => '2', 'currency' => 'XXK', 'decimals' => 3])]);
        $desk->ask([$this->line(['id' => '3', 'country' => 'YY'])]);
        $desk->giveBack(legalEntityId: self::COMPANY, original: new LocalRef('order', '1', '1'), correction: new LocalRef('refund', '9', '1'), amount: '55', taxDate: '2026-06-20');

        $report = app(TaxReport::class)->of(legalEntityId: self::COMPANY, from: '2026-06-01', until: '2026-06-30');
        $this->assertSame(['XXD', 'XXK'], array_column($report['rows'], 'currency'));
        $this->assertMoney('50', $report['rows'][0]['net']);
        $this->assertMoney('5', $report['rows'][0]['tax']);
        $this->assertMoney('5', $report['rows'][0]['corrected_tax']);
        $this->assertMoney('10', $report['rows'][1]['tax']);
        $this->assertSame([['no_rule', 1, 1]], array_map(static fn (array $row): array => [$row['missing'], $row['lines'], $row['documents']], $report['open']));
        $this->assertMoney('-0.5', $report['charged'][0]['difference']);
        $this->assertSame(1, $report['charged'][1]['unknown']);
        $this->assertSame([], app(TaxReport::class)->of(legalEntityId: 2, from: '2026-06-01', until: '2026-06-30')['rows']);
    }

    public function test_the_watch_names_what_ends_with_nothing_after_it_and_what_was_not_checked(): void
    {
        Carbon::setTestNow('2026-06-15');
        $this->taxRule(['ends_on' => '2026-06-30', 'last_checked_on' => '2026-06-01']);
        $this->assertSame(['tax_watch_ends_with_nothing_after'], app(TaxRuleWatch::class)->of(self::COMPANY)->pluck('about')->all());

        $this->taxRule(['begins_on' => '2026-07-01', 'last_checked_on' => '2025-01-01']);
        $this->assertSame(['tax_watch_begins_soon', 'tax_watch_check_is_old'], app(TaxRuleWatch::class)->of(self::COMPANY)->pluck('about')->all());
        Carbon::setTestNow();
    }

    public function test_a_rehearsal_sends_nothing_and_says_what_is_missing(): void
    {
        $entity = $this->registerEntity('AE');
        $this->assertNull(app(SendingRehearsal::class)->tryOut($entity));
        $this->assertSame(0, OdooTaxSendingSetting::query()->count());

        $this->taxesAreOn($entity->id, TaxSwitches::REHEARSE);
        $missing = app(SendingRehearsal::class)->tryOut($entity);
        $this->assertContains('tax_sending_no_registration', $missing);
        $this->assertContains('tax_sending_no_sender', $missing);
        $this->assertFalse(OdooTaxSendingSetting::query()->sole()->last_trial['sent']);
    }

    public function test_every_event_of_a_tax_says_why_it_is_decided_so(): void
    {
        $kinds = app(TaxFinancialEvents::class)->kinds();
        $this->assertCount(count($kinds), array_unique(array_column($kinds, 'code')));
        foreach ($kinds as $kind) {
            $this->assertNotSame('', $kind->why);
        }
    }

    public function test_the_tables_are_not_taken_back_while_they_hold_what_a_person_confirmed(): void
    {
        $rules = require database_path('migrations/2027_07_08_100000_create_the_tax_rules_of_every_company.php');
        $decisions = require database_path('migrations/2027_07_08_100100_create_the_tax_decisions_of_every_line.php');
        $rules->up();
        $decisions->up();
        $this->taxesAreOn(self::COMPANY);
        $this->taxRule();
        app(TaxDesk::class)->ask([$this->line()]);

        foreach ([$rules, $decisions] as $migration) {
            try {
                $migration->down();
                $this->fail('it was taken back');
            } catch (\RuntimeException $refused) {
                $this->assertStringContainsString('holds', $refused->getMessage());
            }
        }
        OdooTaxRule::query()->delete();
        OdooTaxDecision::query()->delete();
        $decisions->down();
        $rules->down();
        $this->assertFalse(TaxFile::isReady());
    }

    private function admin(): Admin
    {
        return (new Admin())->forceFill(['id' => 1, 'name' => 'A person']);
    }
}
