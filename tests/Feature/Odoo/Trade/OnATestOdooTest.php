<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\TradePack;
use App\Models\Odoo\TradeQuestion;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\PreviewRun;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\Trade\Questions\AnswersTradeQuestions;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsTradeWithOdoo;
use Tests\Support\Odoo\OpensOdooScopes;
use Tests\TestCase;

/**
 * The trade against an Odoo that runs, through the engine and both its workers. It needs the laboratory and is left out where there is none:
 *
 *     scripts/odoo-lab/lab.sh where 19.0 > /tmp/odoo.json
 *     ODOO_LAB=/tmp/odoo.json vendor/bin/phpunit tests/Feature/Odoo/Trade/OnATestOdooTest.php
 */
class OnATestOdooTest extends TestCase
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use BuildsTradeWithOdoo;
    use OpensOdooScopes;

    /** @var array<string, mixed> */
    private array $lab = [];

    /** What makes the codes of this run its own: the database there is kept between runs. */
    private string $run = '';

    protected function setUp(): void
    {
        parent::setUp();
        $file = (string) getenv('ODOO_LAB');
        if ($file === '') {
            $this->markTestSkipped('No test Odoo was named in ODOO_LAB.');
        }
        $this->lab = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $this->run = strtoupper(substr(md5((string) microtime(true)), 0, 6));
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        $this->buildTheTrade(isOpen: false);
        $this->buildOdooEngine();
        cache()->flush();
        $isNineteen = $this->lab['release'] === '19.0';
        $account = $this->odooEngineConnection(transport: $isNineteen ? OdooTransport::Json2 : OdooTransport::XmlRpc);
        $user = $this->lab['users']['catalogue'];
        $account->update(['settings' => ['base_url' => $this->lab['base_url'], 'database' => $this->lab['database'], 'login' => $user['login']]]);
        app(ChannelCredentialStore::class)->save($account, ['api_key' => $user['key']]);
        app(ChannelCredentialStore::class)->putRuntime($account, 'transport', ($isNineteen ? OdooTransport::Json2 : OdooTransport::XmlRpc)->value);
        app(ChannelCredentialStore::class)->putRuntime($account, 'uid', (string) $user['id']);
        $this->scope = $this->openOdooScope(account: $account->fresh(), companyId: $this->lab['companies']['north'], country: 'SA');
        $this->setOdooPolicy($this->scope, OdooDomain::Catalogue, SyncDirection::Both);
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::Both, ['settings' => ['every_customer' => true, 'bring_in_suppliers' => false]]);
        $unit = $this->ask('uom.uom', 'search_read', ['domain' => [['name', '=', 'Units']], 'fields' => ['id']])[0]['id'];
        app(LinkBook::class)->tie(scope: $this->scope, local: new LocalRef(type: 'unit', id: 'pc'), remote: new RemoteRef(model: 'uom.uom', id: $unit));
    }

    public function test_an_article_of_four_variants_is_made_once_changed_there_and_heard_here(): void
    {
        $product = $this->lampOfManyKinds();
        $this->renameCodes($product);
        $product = Product::withoutGlobalScopes()->findOrFail(2);
        $product->update(['name' => "Lamp {$this->run}", 'weight_grams' => 1250]);
        $this->tellAll();

        $template = $this->remote('product.template', 2);
        $variants = $this->ask('product.product', 'search_read', ['domain' => [['product_tmpl_id', '=', $template]], 'fields' => ['default_code', 'product_template_attribute_value_ids', 'display_name'], 'order' => 'default_code asc']);
        $this->assertSame(["{$this->run}-0", "{$this->run}-1", "{$this->run}-2", "{$this->run}-3"], array_column($variants, 'default_code'));
        $this->assertStringContainsString('Black, S', $variants[0]['display_name']);
        $this->assertStringContainsString('Dark Red, X-L', $variants[3]['display_name']);

        $product->update(['name' => "Lamp B {$this->run}"]);
        $product->update(['name' => "Lamp {$this->run}"]);
        $product->update(['name' => "Lamp B {$this->run}"]);
        $this->tellAll();
        $this->assertSame("Lamp B {$this->run}", $this->ask('product.template', 'read', ['ids' => [$template], 'fields' => ['name']])[0]['name']);

        $this->hearAll();
        $this->ask('product.template', 'write', ['ids' => [$template], 'vals' => ['weight' => 1.4]]);
        $this->ask('product.product', 'write', ['ids' => [$variants[2]['id']], 'vals' => ['default_code' => "{$this->run}-NEW", 'barcode' => "BAR-{$this->run}"]]);
        $this->hearAll();
        $now = Product::withoutGlobalScopes()->findOrFail(2);
        $this->assertSame(1400, (int) $now->weight_grams);
        $this->assertContains("{$this->run}-NEW", array_column(json_decode($now->variation, true), 'sku'));
        $this->assertSame('Dark Red-S', TradePack::where('barcode', "BAR-{$this->run}")->sole()->line);

        $now->delete();
        $this->tellAll();
        $this->assertFalse($this->ask('product.template', 'search_read', ['domain' => [['id', '=', $template], ['active', 'in', [true, false]]], 'fields' => ['active']])[0]['active']);
    }

    public function test_prices_go_into_a_list_and_come_back(): void
    {
        $list = $this->ask('product.pricelist', 'create', ['vals_list' => [['name' => "Shop {$this->run}", 'currency_id' => $this->currency('SAR'), 'company_id' => $this->scope->companyId]]])[0];
        $this->setOdooPolicy($this->scope, OdooDomain::Prices, SyncDirection::Both, ['settings' => ['prices_are_in' => 'price_list', 'price_list' => $list, 'tax_in_prices' => 'as_in_the_shop'], 'decides' => 'odoo']);
        $product = $this->lamp(extra: ['code' => "P-{$this->run}", 'name' => "Priced {$this->run}", 'unit_price' => 49.95]);
        $product->update(['unit_price' => 51.25, 'name' => "Priced lamp {$this->run}"]);
        $this->tellAll();
        $rules = $this->ask('product.pricelist.item', 'search_read', ['domain' => [['pricelist_id', '=', $list]], 'fields' => ['fixed_price', 'product_id', 'min_quantity']]);
        $this->assertSame([51.25], array_column($rules, 'fixed_price'));

        $this->ask('product.pricelist.item', 'write', ['ids' => [$rules[0]['id']], 'vals' => ['fixed_price' => 47.5]]);
        $this->ask('product.pricelist.item', 'create', ['vals_list' => [['pricelist_id' => $list, 'applied_on' => '0_product_variant', 'product_id' => $rules[0]['product_id'][0], 'min_quantity' => 12, 'compute_price' => 'fixed', 'fixed_price' => 30]]]);
        $this->hearAll();
        $this->assertSame('47.50', number_format((float) DB::table('products')->value('unit_price'), 2));
        $this->assertSame(1, DB::table('odoo_trade_price_rules')->where('use', 'quantity')->count());
    }

    public function test_an_article_that_is_there_is_proposed_tied_by_its_code_and_then_compared(): void
    {
        $category = $this->ask('product.category', 'search_read', ['domain' => [], 'fields' => ['id'], 'limit' => 1])[0]['id'];
        $template = $this->ask('product.template', 'create', ['vals_list' => [['name' => "There {$this->run}", 'default_code' => "T-{$this->run}", 'barcode' => "TB-{$this->run}", 'categ_id' => $category, 'weight' => 0.5]]])[0];
        $this->lamp(extra: ['code' => "T-{$this->run}", 'barcode' => "TB-{$this->run}"]);
        $this->hearAll();
        $question = TradeQuestion::where(['model' => 'product.template', 'remote_id' => $template])->sole();
        $this->assertSame('one_here_has_its_code', $question->reason);

        $this->setOdooPolicy($this->scope, OdooDomain::Catalogue, SyncDirection::Both, ['settings' => ['tie_by_code' => true]]);
        $this->ask('product.template', 'write', ['ids' => [$template], 'vals' => ['weight' => 0.75]]);
        $this->hearAll();
        $this->assertSame($template, $this->remote('product.template', 1));
        $this->assertSame(750, (int) DB::table('products')->value('weight_grams'));
    }

    public function test_a_person_ties_what_no_code_names_and_then_says_which_value_stands(): void
    {
        $category = $this->ask('product.category', 'search_read', ['domain' => [], 'fields' => ['id'], 'limit' => 1])[0]['id'];
        $template = $this->ask('product.template', 'create', ['vals_list' => [['name' => "Hand {$this->run}", 'default_code' => "H-{$this->run}", 'categ_id' => $category, 'weight' => 0.5]]])[0];
        $this->lamp(extra: ['code' => "OURS-{$this->run}", 'weight_grams' => 900]);
        $this->hearAll();
        $answers = app(AnswersTradeQuestions::class);
        $question = TradeQuestion::where(['model' => 'product.template', 'remote_id' => $template])->sole();

        $this->assertNull($answers->tie(scope: $this->scope, question: $question, seen: $question->fingerprint, target: 1, adminId: 1));
        $this->hearAll();
        $conflict = TradeQuestion::where(['model' => 'product.template', 'remote_id' => $template, 'kind' => 'conflict'])->sole();
        $this->assertSame(['shop' => '0.9', 'odoo' => '0.5'], array_map(static fn (string $value): string => rtrim($value, '0'), array_intersect_key($conflict->details['fields']['weight'], ['shop' => 1, 'odoo' => 1])));
        $answers->choose(scope: $this->scope, question: $conflict, seen: $conflict->fingerprint, sides: array_fill_keys(array_keys($conflict->details['fields']), 'odoo'), adminId: 1);
        $this->hearAll();
        $this->assertSame(500, (int) DB::table('products')->value('weight_grams'));
    }

    public function test_customers_addresses_and_suppliers(): void
    {
        DB::table('users')->insert(['id' => 5, 'f_name' => 'Example', 'l_name' => $this->run, 'email' => 'buyer@example.test']);
        User::withoutGlobalScopes()->find(5)->update(['l_name' => "{$this->run} B"]);
        $supplier = Supplier::create(['name' => "Works {$this->run}", 'email' => 'works@example.test', 'status' => 'active']);
        $this->tellAll();
        $partner = $this->remote('res.partner', 5, 'customer');
        $made = $this->ask('res.partner', 'read', ['ids' => [$partner], 'fields' => ['name', 'email', 'customer_rank']])[0];
        $this->assertSame(["Example {$this->run} B", false, 1], [$made['name'], $made['email'], $made['customer_rank']]);

        $this->ask('res.partner', 'write', ['ids' => [$this->remote('res.partner', $supplier->id, 'supplier')], 'vals' => ['phone' => '+966 50 000 0000']]);
        $this->hearAll();
        $this->assertSame('+966 50 000 0000', $supplier->fresh()->phone);
    }

    public function test_the_preview_of_the_catalogue_reads_it_all_and_changes_nothing(): void
    {
        $found = app(PreviewRun::class)->run(scope: $this->scope, domain: OdooDomain::Catalogue);

        $this->assertTrue($found['is_whole']);
        $this->assertGreaterThan(0, $found['results']['needs_tying'] ?? 0);
        $this->assertSame([0, 0], [TradeQuestion::count(), DB::table('products')->count()]);
    }

    private function tellAll(): void
    {
        for ($time = 0; $time < 5 && OdooEvent::where('state', OdooEvent::WAITING)->exists(); $time++) {
            OdooEvent::query()->update(['due_at' => now()]);
            app(TellingRun::class)->run();
        }
        $this->assertSame([], OdooEvent::where('state', '!=', OdooEvent::TOLD)->get(['name', 'state', 'reason'])->toArray(), json_encode(DB::table('odoo_writes')->whereNotIn('state', ['done', 'found'])->get(['name', 'state', 'reason'])));
        $this->assertSame([], TradeQuestion::where('state', TradeQuestion::OPEN)->where('remote_id', 0)->pluck('details', 'reason')->all());
    }

    private function hearAll(): void
    {
        app(HearingRun::class)->run(evenIfNotDue: true);
        // A model of another release is not there, and says so.
        $this->assertSame([], OdooCursor::whereNotNull('reason')->where('reason', '!=', 'odoo_has_no_such_model')->pluck('reason', 'model')->all());
    }

    private function remote(string $model, int $id, string $type = 'product'): int
    {
        return app(LinkBook::class)->remoteOf(scope: $this->scope, local: new LocalRef(type: $type, id: (string) $id), model: $model)?->id ?? 0;
    }

    private function currency(string $code): int
    {
        return $this->ask('res.currency', 'search_read', ['domain' => [['name', '=', $code], ['active', 'in', [true, false]]], 'fields' => ['id']])[0]['id'];
    }

    private function renameCodes(Product $product): void
    {
        $kinds = array_map(fn (array $kind, int $number): array => ['sku' => "{$this->run}-{$number}"] + $kind, json_decode($product->variation, true), [0, 1, 2, 3]);
        DB::table('products')->where('id', $product->id)->update(['variation' => json_encode($kinds), 'code' => $this->run]);
    }

    /** What somebody at the other side does, with the same key and not through our doors. @param array<string, mixed> $given */
    private function ask(string $model, string $method, array $given): mixed
    {
        $context = ['allowed_company_ids' => [$this->scope->companyId ?? $this->lab['companies']['north']]];
        $user = $this->lab['users']['catalogue'];
        if ($this->lab['release'] === '19.0') {
            return Http::withToken($user['key'])->withHeaders(['X-Odoo-Database' => $this->lab['database']])->post("{$this->lab['base_url']}/json/2/{$model}/{$method}", $given + ['context' => $context])->throw()->json();
        }
        [$by, $named] = match ($method) {
            'create' => [[$given['vals_list']], []],
            'write' => [[$given['ids'], $given['vals']], []],
            'read' => [[$given['ids']], ['fields' => $given['fields']]],
            default => [[$given['domain']], array_diff_key($given, ['domain' => true])],
        };
        $answer = Http::post("{$this->lab['base_url']}/jsonrpc", ['jsonrpc' => '2.0', 'method' => 'call', 'params' => [
            'service' => 'object', 'method' => 'execute_kw', 'args' => [$this->lab['database'], $user['id'], $user['key'], $model, $method, $by, $named + ['context' => $context]],
        ]])->throw()->json();

        return $answer['result'] ?? $this->fail(json_encode($answer['error'] ?? $answer));
    }
}
