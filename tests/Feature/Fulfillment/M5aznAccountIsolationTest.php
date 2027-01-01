<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OrderItemOwnershipSnapshotter;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\M5azn\M5aznAdapter;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every shop with every branch: two accounts of one branch number their goods from the same beginning, and nothing of one is ever read, sold or
 * written as the other's. A shop is a configuration of the test and a branch is made up of a simulator's answers.
 */
class M5aznAccountIsolationTest extends M5aznAccountsTestCase
{
    private const SHOPS = ['SA', 'AE', 'KW', 'BH', 'QA', 'OM', 'EG'];

    private const SERVERS = ['SA' => 'https://m5azn.com', 'AE' => 'https://m5azn.ae', 'OM' => 'https://m5azn.om'];

    private const MONEY = ['SA' => 'SAR', 'AE' => 'AED', 'OM' => 'OMR'];

    /** @return iterable<string, array{string, string}> */
    public static function shopsAndBranches(): iterable
    {
        foreach (self::SHOPS as $shop) {
            foreach (array_keys(self::SERVERS) as $branch) {
                yield "{$shop} sells from {$branch}" => [$shop, $branch];
            }
        }
    }

    #[DataProvider('shopsAndBranches')]
    public function test_a_shops_account_is_set_up_and_kept_apart_from_another_of_the_same_branch(string $shop, string $branch): void
    {
        $this->withoutImageDownloads();
        $another = $shop === 'SA' ? 'KW' : 'SA';
        $server = self::SERVERS[$branch];
        $settings = ['product_sync_enabled' => true, 'import_enabled' => true, 'default_category_id' => 5] + $this->verifiedCatalogue();
        $ours = $this->openFurther($branch, "{$shop}-shop", self::MONEY[$branch], [$shop], $settings);
        $theirs = $this->openFurther($branch, 'another', self::MONEY[$branch], [$another], $settings);

        Http::fake(["{$server}/api/v1/auth/login" => $this->loginResponse(), "{$server}/api/v1/seller/myproductlist*" => Http::sequence()
            ->push(['data' => [['quantity' => 7, 'cost' => 1.234, 'name' => 'Ours'] + $this->catalogFixture()[0]]])->push(['data' => []])
            ->push(['data' => [['quantity' => 900, 'cost' => 9, 'name' => 'Theirs'] + $this->catalogFixture()[0]]])->push(['data' => []])]);
        $this->assertTrue($this->adapterUnder($ours)->syncCatalog()['ok']);
        $this->assertTrue($this->adapterUnder($theirs)->syncCatalog()['ok']);

        Http::assertNotSent(static fn (Request $request): bool => !str_starts_with($request->url(), $server . '/'));
        $this->assertSame([[$ours->id, 7], [$theirs->id, 900]], ProviderCatalogItem::orderBy('id')->get()->map(static fn (ProviderCatalogItem $item): array => [(int) $item->account_id, (int) $item->stock])->all());
        $this->assertSame(0, DB::table('products')->count(), 'fetching a catalogue puts nothing on sale anywhere');

        $this->assertSame(1, $this->importer()->importPending(actorId: 1, account: $ours)['imported']);
        $product = (array) DB::table('products')->sole();
        $this->assertSame([$shop, 0, 'm5azn'], [$product['storefront_country'], (int) $product['status'], $product['fulfillment_provider']]);
        $mapping = ProviderProductMapping::sole();
        $this->assertSame([$ours->id, self::MONEY[$branch], '1947201'], [(int) $mapping->account_id, $mapping->supplier_cost_currency, $mapping->external_id]);

        $line = $this->anOrderOf($product);
        $this->assertSame([$ours->id, $mapping->id, '1947201'], [(int) $line->fulfillment_account_id, (int) $line->mapping_id, $line->external_product_id]);
    }

    public function test_an_account_opened_without_its_money_or_its_country_is_refused(): void
    {
        foreach ([['OM', 'NOT-MONEY', ['OMR']], ['OM', 'OMR', []], ['', 'OMR', ['OMR']]] as [$country, $catalogue, $settles]) {
            try {
                app(ProviderConnectionManager::class)->openFurther(provider: ProviderCode::M5azn, country: $country, key: 'x', catalogueCurrency: $catalogue, settlementCurrencies: $settles);
                $this->fail('It was opened.');
            } catch (ProviderUnavailableException) {
                $this->assertSame(1, DB::table('integration_settings')->count());
            }
        }
    }

    public function test_it_starts_shut_sells_nowhere_and_is_never_found_by_its_country(): void
    {
        $connections = app(ProviderConnectionManager::class);
        $account = $connections->openFurther(provider: ProviderCode::M5azn, country: 'OM', key: 'muscat', catalogueCurrency: 'OMR', settlementCurrencies: ['OMR']);
        $config = $connections->forAccount($account)->config(ProviderCode::M5azn);

        $this->assertSame([false, true, [], false], [$config->enabled, $config->bool('dry_run'), $config->shopsItSellsIn(), $config->servesTheShopOf('OM')]);
        $this->assertNotSame($account->id, $connections->config(ProviderCode::M5azn, 'OM')->accountId);
        $this->assertSame($account->id, $connections->openFurther(provider: ProviderCode::M5azn, country: 'OM', key: 'muscat', catalogueCurrency: 'OMR', settlementCurrencies: ['OMR'])->id);
    }

    public function test_saving_one_account_writes_nothing_into_the_others_of_its_country(): void
    {
        $this->open('OM');
        $first = $this->openFurther('OM', 'first', 'OMR', ['KW']);
        $second = $this->openFurther('OM', 'second', 'OMR', ['QA']);
        $connections = app(ProviderConnectionManager::class);

        $this->assertSame('seller-OM@example.test', $this->configOf('OM')->secret('email'));
        $this->assertSame('seller-first@example.test', $connections->forAccount($first)->config(ProviderCode::M5azn)->secret('email'));
        $this->assertSame('seller-second@example.test', $connections->forAccount($second)->config(ProviderCode::M5azn)->secret('email'));
        $this->assertSame(['', 'OM', "OM#{$first->id}", "OM#{$second->id}"], array_map(static fn ($account): string => $account->listKey(), $connections->accounts(ProviderCode::M5azn)));
    }

    public function test_an_account_that_has_gone_is_replaced_by_no_other(): void
    {
        $this->open('OM');
        $account = $this->openFurther('OM', 'first', 'OMR', ['OM']);
        DB::table('integration_settings')->where('id', $account->id)->delete();
        Http::fake();

        $this->expectException(ProviderAccountMissingException::class);
        try {
            $this->adapterUnder($account)->testConnection();
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_the_migration_goes_back_while_no_further_account_exists_and_not_after(): void
    {
        $migration = require database_path('migrations/2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('provider_catalog_items', 'account_id'));
        $migration->up();
        $this->openFurther('OM', 'first', 'OMR', ['OM']);

        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    private function adapterUnder(ProviderAccount $account): M5aznAdapter
    {
        return $this->adapter()->forAccount($account);
    }

    /** @return array{field_maps: array<string, mixed>} the catalogue's map as a person verified it, to start an account with */
    private function verifiedCatalogue(): array
    {
        $this->verifyMap('catalog', $this->catalogPaths(), $this->catalogFixture());

        return ['field_maps' => app(ProviderConnectionManager::class)->config(ProviderCode::M5azn)->get('field_maps')];
    }

    /** @param array<string, mixed> $product */
    private function anOrderOf(array $product): object
    {
        $this->makeOrder(900);
        app(OrderItemOwnershipSnapshotter::class)->capture(
            orderId: 900,
            orderDetailId: $this->addLine(900, (int) $product['id'], 1, 30),
            product: $product,
            variant: null,
            quantity: 1,
            unitPrice: 30,
            netAmount: 30,
            lineTax: 0,
            taxModel: 'include',
        );

        return DB::table('provider_fulfillment_items')->where('order_id', 900)->sole();
    }
}
