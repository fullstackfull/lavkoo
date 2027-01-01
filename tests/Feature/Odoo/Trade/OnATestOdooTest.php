<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradeQuestion;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Engine\PreviewRun;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\Odoo\OpensOdooScopes;

/**
 * The trade against an Odoo that runs, through the engine and both its workers. It needs the laboratory and is left out where there is none:
 *
 *     scripts/odoo-lab/lab.sh where 19.0 > /tmp/odoo.json
 *     ODOO_LAB=/tmp/odoo.json vendor/bin/phpunit tests/Feature/Odoo/Trade/OnATestOdooTest.php
 */
class OnATestOdooTest extends JourneysOfTheTrade
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use OpensOdooScopes;

    /** @var array<string, mixed> */
    private array $lab = [];

    protected function setUp(): void
    {
        parent::setUp();
        $file = (string) getenv('ODOO_LAB');
        if ($file === '') {
            $this->markTestSkipped('No test Odoo was named in ODOO_LAB.');
        }
        $this->lab = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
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
        $this->openTheTrade($this->openOdooScope(account: $account->fresh(), companyId: $this->lab['companies']['north'], country: 'SA'));
    }

    public function test_the_preview_of_the_catalogue_reads_it_all_and_changes_nothing(): void
    {
        $found = app(PreviewRun::class)->run(scope: $this->scope, domain: OdooDomain::Catalogue);

        $this->assertTrue($found['is_whole']);
        $this->assertGreaterThan(0, $found['results']['needs_tying'] ?? 0);
        $this->assertSame([0, 0], [TradeQuestion::count(), DB::table('products')->count()]);
    }

    protected function ask(string $model, string $method, array $given): mixed
    {
        $context = ['allowed_company_ids' => [$this->lab['companies']['north']]];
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
