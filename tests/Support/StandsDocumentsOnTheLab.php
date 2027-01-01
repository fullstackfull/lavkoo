<?php

namespace Tests\Support;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Odoo\FakeOdooServer;

/**
 * The documents of a shop against the world of the lab: its simulator, or the real test Odoo in this container where ODOO_LAB_WHERE names the folder that holds what
 * `lab.sh where <release>` prints, as `<release>.json`. The real one is reached on the machine itself and nowhere else.
 */
trait StandsDocumentsOnTheLab
{
    use BuildsOdooDocuments;

    /** @var array<string, mixed> */
    protected array $lab;

    private FakeOdooServer $simulator;

    protected function standOnTheLab(string $release, string $company = 'north'): void
    {
        $this->buildTheTablesOfTheDocuments();
        $transport = $release === '19.0' ? OdooTransport::Json2 : OdooTransport::XmlRpc;
        $this->account = $this->odooEngineConnection($transport);
        Http::swap(new HttpFactory());
        $written = getenv('ODOO_LAB_WHERE') ?: '';
        $written === '' ? $this->onTheSimulator(release: $release) : $this->onTheRealOne(file: "{$written}/{$release}.json", transport: $transport);
        $this->scope = $this->openOdooScope(account: $this->account->fresh(), companyId: $this->lab['companies'][$company], country: 'SA', legalEntityId: 1);

        $this->setUpBooksOf($this->scope);
        $journals = collect($this->there('account.journal', [['company_id', '=', $this->scope->companyId]], ['type', 'code']))->groupBy(static fn (RemoteRecord $journal): string => $journal->values['type']);
        $this->setting(OdooDomain::Invoicing, 'sale_journal', $journals['sale'][0]->ref->id);
        $this->setting(OdooDomain::Invoicing, 'shipping_product', $this->lab['products']['shipping']);
        $bank = $journals['bank'][0]->ref->id;
        $cash = $journals->get('cash')?->first()->ref->id ?? $bank;
        $this->setting(OdooDomain::Payments, 'journal', ['cash_on_delivery' => $cash, 'cash' => $cash, 'myfatoorah' => $bank, 'wallet' => $bank, 'seller_payout' => $bank, 'creator_payout' => $bank]);
        if (isset($this->simulator)) {
            // The real one finds the method of a journal by itself; the simulator asks for it by name.
            $method = $this->simulator->as('catalogue')->create('account.payment.method.line', ['name' => 'Manual Payment', 'journal_id' => $bank, 'payment_method_id' => 1]);
            $this->setting(OdooDomain::Payments, 'method_line', ['cash_on_delivery' => $method, 'cash' => $method, 'myfatoorah' => $method]);
            $this->setting(OdooDomain::Payments, 'refund_method_line', array_fill_keys(['cash', 'wallet', 'seller_payout', 'creator_payout'], $method));
        }
        $this->tie($this->scope, new LocalRef(type: 'customer', id: '6'), 'res.partner', $this->lab['partners']['customer']);
        $this->tie($this->scope, new LocalRef(type: 'product', id: '9'), 'product.product', $this->lab['products']['cream']);
        $of = static fn (string $type): int => $journals[$type][0]->ref->id;
        $this->setOdooPolicy($this->scope, OdooDomain::Commissions, SyncDirection::ToOdoo, ['starts_on' => '2026-01-01', 'settings' => [
            'post_without_asking' => true, 'commission_journal' => $of('sale'), 'commission_product' => $this->lab['products']['shipping'], 'commission_taxes' => [$this->lab['taxes']["{$company}.sale.excluded"]],
            'creator_journal' => $of('purchase'), 'creator_product' => $this->lab['products']['shipping'], 'creator_taxes' => 'none',
        ]]);
        foreach (['seller' => '8', 'creator' => '9'] as $who => $id) {
            $this->tie($this->scope, new LocalRef(type: $who, id: $id), 'res.partner', $this->lab['partners']['supplier']);
        }
        $this->taxedAt('10', taxThere: $this->lab['taxes']["{$company}.sale.excluded"]);
    }

    /**
     * @param list<mixed> $where
     * @param list<string> $fields
     * @return list<RemoteRecord>
     */
    protected function there(string $model, array $where, array $fields): array
    {
        return [...app(ReadsOdoo::class)->all($this->scope, $model, $where, $fields)];
    }

    private function onTheSimulator(string $release): void
    {
        $this->simulator = FakeOdooServer::lab($release)->serve($this->account);
        $this->lab = $this->simulator->where();
    }

    private function onTheRealOne(string $file, OdooTransport $transport): void
    {
        if (!is_file($file)) {
            $this->markTestSkipped("No lab of this release stands here ({$file}).");
        }
        $this->lab = json_decode((string) file_get_contents($file), associative: true);
        $this->assertSame('127.0.0.1', parse_url($this->lab['base_url'], PHP_URL_HOST), 'The lab is on this machine and nowhere else.');
        $this->account->update(['settings' => ['base_url' => self::ODOO_HOST, 'database' => $this->lab['database'], 'login' => $this->lab['users']['shop']['login']]]);
        $store = app(ChannelCredentialStore::class);
        $store->save($this->account, ['api_key' => $this->lab['users']['shop']['key']]);
        $store->putRuntime($this->account, 'transport', $transport->value);
        if ($transport === OdooTransport::XmlRpc) {
            $store->putRuntime($this->account, 'uid', (string) $this->lab['users']['shop']['id']);
        }
        Http::fake(fn (Request $request) => $this->passOn(request: $request));
    }

    private function passOn(Request $request): mixed
    {
        $headers = array_map(static fn (string $name, array $values): string => "{$name}: " . implode(', ', $values), array_keys($request->headers()), $request->headers());
        $call = curl_init($this->lab['base_url'] . substr($request->url(), strlen(self::ODOO_HOST)));
        curl_setopt_array($call, [
            CURLOPT_CUSTOMREQUEST => $request->method(), CURLOPT_POSTFIELDS => $request->body(), CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => [...array_filter($headers, static fn (string $header): bool => preg_match('/^(host|content-length):/i', $header) !== 1), 'Expect:'],
        ]);
        $body = (string) curl_exec($call);

        return Http::response($body, curl_getinfo($call, CURLINFO_RESPONSE_CODE), ['Content-Type' => (string) curl_getinfo($call, CURLINFO_CONTENT_TYPE)]);
    }
}
