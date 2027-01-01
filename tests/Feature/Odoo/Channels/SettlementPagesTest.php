<?php

namespace Tests\Feature\Odoo\Channels;

use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Requests\Admin\Settlements\StatementFileRequest;
use App\Models\Admin;
use App\Models\ChannelBankUse;
use App\Models\ChannelPayout;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementSource;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\Statements\StatementTemplates;
use App\Services\Platform\PolicyRegistry;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCatalog;

/** The pages from the first file to the last ten that are open, and who may see them. */
class SettlementPagesTest extends SettlementTestCase
{
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCatalog;

    private const PAGES = 'admin.accounting.odoo.settlements.';

    private bool $asksForThePermission = false;

    protected function middlewareToDisable(): array
    {
        return array_diff(parent::middlewareToDisable(), $this->asksForThePermission ? [ModulePermissionMiddleware::class] : []);
    }

    private function at(string $page, mixed ...$of): string
    {
        return route(self::PAGES . $page, $of);
    }

    private function upload(string $content, string $name = 'week.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_from_the_file_to_the_ten_that_are_open(): void
    {
        $this->get($this->at('index'))->assertOk()->assertSee(translate('nobody_sends_statements_yet'));
        $this->post($this->at('bank.open'), ['name' => 'Main bank', 'ending' => '1234', 'currency' => 'SAR', 'storefront_country' => 'SA'])->assertSessionHasNoErrors();
        $this->post($this->at('open'), ['name' => 'Bazaar', 'template' => 'any_marketplace', 'currency' => 'SAR', 'storefront_country' => 'SA', 'bank_account_id' => 1])->assertSessionHasNoErrors();
        $source = ChannelStatementSource::sole();
        $this->get($this->at('source', $source->id))->assertOk()->assertSee('Bazaar');

        $look = $this->post($this->at('preview', $source->id), ['sheet' => $this->upload(self::A_WEEK . "S-1,2027-01-07,Moonlight,,0,SAR\n")])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($look)->assertOk()->assertSee('730')->assertSee(translate('take_this_statement'));
        $this->assertSame(0, ChannelStatement::count());
        $this->post($this->at('take', $source->id, basename($look)));
        $statement = ChannelStatement::sole();

        $page = $this->get($this->at('statement', $statement->id))->assertOk();
        $page->assertSee('730')->assertDontSee(translate('money_state_matched_means'));
        if ($statement->lines()->whereNull('kind')->exists()) {
            $page->assertSee(translate('what_are_these'));
            $this->post($this->at('kind', $statement->id), ['label' => 'Moonlight', 'kind' => 'penalty'])->assertSessionHasNoErrors();
        }
        $this->post($this->at('approve', $statement->id));
        $this->assertNotNull($statement->fresh()->approved_at);
        $this->post($this->at('announce', $statement->id), ['reference' => 'PAY-1', 'amount' => '730', 'on' => '2027-01-10'])->assertSessionHasNoErrors();
        $this->get($this->at('statement', $statement->id))->assertSee(translate('money_state_no_evidence_means'))->assertDontSee(translate('money_state_matched_means'));

        $this->post($this->at('bank.take', 1), ['sheet' => $this->upload("Date,Description,Amount\n2027-01-12,PAY-1,720\n", 'bank.csv')])->assertSessionHasNoErrors();
        $this->get($this->at('bank.account', 1) . '?line=1')->assertOk()->assertSee('PAY-1')->assertSee(translate('the_line_names_it'));
        $this->post($this->at('bank.payout', 1), ['payout' => ChannelPayout::sole()->id, 'amount' => '720'])->assertSessionHasNoErrors();
        $this->assertSame(1, ChannelBankUse::count());
        $this->get($this->at('statement', $statement->id))->assertOk()->assertSee(translate('money_state_partial_means'))->assertSee('10.00');
        $this->get($this->at('index'))->assertOk()->assertSee('10.00')->assertSee('50.00');
        $this->get($this->at('bank.index'))->assertOk()->assertSee('Main bank');
        $this->get($this->at('bank.account', 1))->assertOk();
        $this->post($this->at('bank.take-back', 1));
        $this->get($this->at('statement', $statement->id))->assertDontSee(translate('money_state_partial_means'));
        Http::assertNothingSent();
    }

    public function test_every_door_is_shut_while_the_switches_are_off(): void
    {
        $this->switch();
        $asked = 0;
        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with((string) $route->getName(), self::PAGES)) {
                continue;
            }
            $address = preg_replace(['/\{token\}/', '/\{\w+\}/'], [str_repeat('a', 40), '1'], $route->uri());
            $answer = in_array('GET', $route->methods(), true) ? $this->get($address) : $this->post($address, []);
            $this->assertSame(404, $answer->getStatusCode(), $route->getName());
            $asked++;
        }
        $this->assertSame(28, $asked);
        foreach (['channel_statement_sources', 'channel_statement_files', 'channel_bank_accounts'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        foreach ([ChannelMoney::STATEMENTS, ChannelMoney::BANK, ChannelMoney::COSTS] as $switch) {
            $this->assertFalse((bool) (PolicyRegistry::definition($switch)['default']), $switch);
        }
    }

    public function test_the_bank_stays_shut_where_only_the_statements_are_open(): void
    {
        $this->switch(ChannelMoney::STATEMENTS);
        $this->get($this->at('index'))->assertOk()->assertDontSee($this->at('bank.index'));
        $this->get($this->at('bank.index'))->assertNotFound();
    }

    public function test_only_who_may_see_the_costs_comes_in(): void
    {
        $this->asksForThePermission = true;
        $this->refreshApplication();
        $this->setUp();
        $this->actingAs(Admin::findOrFail(5), 'admin')->get($this->at('index'))->assertOk();
        $this->assertNotSame(200, $this->actingAs(Admin::findOrFail(4), 'admin')->get($this->at('index'))->getStatusCode());
    }

    public function test_an_employee_of_one_country_never_finds_what_is_of_another(): void
    {
        $here = $this->take($this->source(['name' => 'Bazaar of here']), self::A_WEEK);
        $there = $this->take($this->source(['name' => 'Bazaar of there', 'storefront_country' => 'KW', 'currency' => 'KWD']), str_replace('SAR', 'KWD', self::A_WEEK));
        $bank = $this->bank(['name' => 'Bank of there', 'storefront_country' => 'KW', 'currency' => 'KWD']);
        [$line] = $this->bankLines($bank, "2027-01-12,SECRET,720\n");

        $this->buildStorefrontCatalogTables();
        $this->runStorefrontCountryMigration();
        $this->runStaffScopeMigration();
        $this->insertStaffEmployee(id: 30, modules: ['operational_costs']);
        $this->giveCountries(adminId: 30, countries: ['SA']);
        config([StaffCountryScope::SWITCH => true]);
        $this->actingAs(Admin::findOrFail(30), 'admin');

        $this->get($this->at('index'))->assertOk()->assertSee('Bazaar of here')->assertDontSee('Bazaar of there');
        $this->get($this->at('statement', $here->id))->assertOk();
        $this->get($this->at('bank.index'))->assertOk()->assertDontSee('Bank of there');
        foreach ([$this->at('statement', $there->id), $this->at('source', $there->source_id), $this->at('bank.account', $bank->id)] as $page) {
            $this->get($page)->assertNotFound();
        }
        foreach ([$this->at('approve', $there->id), $this->at('take-back', $there->id), $this->at('announce', $there->id), $this->at('bank.payout', $line->id), $this->at('bank.fee', $line->id)] as $door) {
            $this->post($door, ['reference' => 'X', 'amount' => '1', 'payout' => 1, 'statement' => $here->id, 'kind' => 'commission'])->assertNotFound();
        }
        $this->post($this->at('open'), ['name' => 'Mine', 'template' => 'any_marketplace', 'currency' => 'KWD', 'storefront_country' => 'KW'])->assertSessionHasErrors('storefront_country');
        $this->assertSame(2, ChannelStatementSource::withoutGlobalScopes()->count());
        $this->assertNull(ChannelStatement::withoutGlobalScopes()->find($there->id)->approved_at);
        $this->rollBackStaffScopeMigration();
    }

    public function test_a_new_source_of_a_shipping_company_is_not_opened_here(): void
    {
        $this->get($this->at('index'))->assertOk()->assertSee('value="gateway_statement"', false)->assertDontSee('value="carrier_statement"', false);
        $this->post($this->at('open'), ['name' => 'Swift', 'template' => 'carrier_statement', 'currency' => 'SAR', 'storefront_country' => 'SA'])->assertSessionHasErrors('template');
    }

    public function test_three_decimals_stay_three_decimals(): void
    {
        $statement = $this->take($this->source(['storefront_country' => 'KW', 'currency' => 'KWD']), self::HEADER . "K-1,2027-01-04,Sale,1,10.125,KWD\nK-1,2027-01-04,Commission,1,-1.013,KWD\n");
        $this->assertSame('9.112000', $this->figures($statement)->payable()->toStorage());
        $this->get($this->at('statement', $statement->id))->assertOk()->assertSee('9.112')->assertSee('1.013');
    }

    public function test_a_refused_file_says_why_and_a_broken_one_breaks_nothing(): void
    {
        $source = $this->source();
        foreach (["Date,Type,Amount\n2027-01-04,Sale,10\n", "\x00\x01\x02", 'x'] as $content) {
            $look = $this->post($this->at('preview', $source->id), ['sheet' => $this->upload($content)])->headers->get('Location');
            $this->assertLessThan(500, $this->get((string) $look)->getStatusCode());
        }
        $this->post($this->at('preview', $source->id), ['sheet' => UploadedFile::fake()->create('week.php', 2)])->assertSessionHasErrors('sheet');
        $look = $this->post($this->at('preview', $source->id), ['sheet' => $this->upload("Date,Type,Amount\n2027-01-04,Sale,10\n")])->headers->get('Location');
        $next = $this->post($look . '/again', ['number' => 'J-1'])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($next)->assertOk()->assertSee('J-1')->assertSee(translate('take_this_statement'));
        $this->actingAs(Admin::findOrFail(5), 'admin')->get($next)->assertRedirect($this->at('source', $source->id));
    }

    public function test_every_column_a_template_knows_may_be_named_by_a_person(): void
    {
        foreach (app(StatementTemplates::class)->all() as $template) {
            $this->assertSame([], array_values(array_diff(array_keys($template->columns), StatementFileRequest::FIELDS)), $template->key);
            $source = $this->source(['template' => $template->key, 'name' => $template->key]);
            $this->get($this->at('source', $source->id))->assertOk();
        }
    }
}
