<?php

namespace Tests\Support;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Product;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A shop with goods and people beside an {@see TradeWorld}, for the tests of the trade. */
trait BuildsTradeWithOdoo
{
    use BuildsProductCatalog;

    protected TradeWorld $odoo;

    protected OdooScope $scope;

    protected function buildTheTrade(bool $isOpen = true): void
    {
        $this->buildCatalogTables();
        Schema::table('products', function (Blueprint $table): void {
            $table->char('storefront_country', 2)->default('SA');
            $table->unsignedInteger('weight_grams')->nullable();
            $table->string('hs_code', 16)->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->boolean('refundable')->default(false);
            $table->boolean('featured_status')->default(false);
            $table->string('thumbnail_storage_type', 10)->nullable();
        });
        StorefrontCatalog::flush();
        foreach (['suppliers', 'shipping_addresses', 'orders', 'odoo_trade_price_rules', 'odoo_trade_packs', 'odoo_trade_units', 'odoo_trade_questions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            foreach (['name', 'contact_name', 'email', 'phone', 'tax_number', 'address'] as $column) {
                $table->string($column)->nullable();
            }
            $table->string('status', 16)->default('active');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('shipping_addresses', function (Blueprint $table): void {
            $table->id();
            $table->string('customer_id', 15)->nullable();
            $table->boolean('is_guest')->default(false);
            foreach (['contact_person_name', 'email', 'address_type', 'address', 'city', 'zip', 'phone', 'state', 'country', 'latitude', 'longitude', 'district', 'national_address'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('is_billing')->nullable();
            $table->unsignedBigInteger('region_id')->nullable();
            $table->unsignedBigInteger('city_id')->nullable();
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->boolean('is_guest')->default(false);
            $table->unsignedBigInteger('shipping_address')->nullable();
            $table->unsignedBigInteger('billing_address')->nullable();
            $table->char('storefront_country', 2)->nullable()->default('SA');
            $table->timestamps();
        });
        $engine = require database_path('migrations/2027_07_01_100000_create_the_odoo_engine.php');
        $engine->down();
        $engine->up();
        Installation::forget();
        (require database_path('migrations/2027_07_02_100000_create_the_trade_with_odoo.php'))->up();
        $this->seedCatalog();
        DB::table('products')->delete();
        DB::table('translations')->delete();
        DB::table('currencies')->insertOrIgnore([['id' => 91, 'name' => 'Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1], ['id' => 92, 'name' => 'Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1]]);
        $this->sellIn(91);
        config()->set('gcc.catalog.country_scoped_codes', true);

        $this->odoo = new TradeWorld();
        $this->scope = new OdooScope(id: 1, installation: 'shop', accountId: 5, database: 'books', companyId: 1, storefrontCountry: 'SA');
        if ($isOpen) {
            $this->odoo->scopes = [$this->scope];
            foreach ([LinkBook::class, NamesReferences::class, PolicyBook::class, ReadsOdoo::class, Scopes::class, ShopOutbox::class, WritesToOdoo::class] as $contract) {
                $this->app->instance($contract, $this->odoo);
            }
        }
    }

    protected function sellIn(int $currency): void
    {
        $this->setBusinessSetting(type: 'currency_model', value: 'single_currency');
        $this->setBusinessSetting(type: 'system_default_currency', value: (string) $currency);
    }

    /** The unit and the category every article of these tests names. */
    protected function tieUnitAndCategory(): void
    {
        $this->odoo->put(model: 'uom.uom', values: ['name' => 'Units'], id: 1);
        $this->odoo->tie(scope: $this->scope, local: new LocalRef(type: 'unit', id: 'pc'), remote: new RemoteRef(model: 'uom.uom', id: 1));
        $this->odoo->put(model: 'product.category', values: ['name' => 'Lamps'], id: 7);
        $this->odoo->tie(scope: $this->scope, local: new LocalRef(type: 'category', id: '10'), remote: new RemoteRef(model: 'product.category', id: 7));
    }

    /** @param array<string, mixed> $extra */
    protected function lamp(int $id = 1, array $extra = []): Product
    {
        $this->insertProduct(id: $id, name: $extra['name'] ?? 'Desk lamp', subCategory: null, extra: $extra + ['code' => "LAMP{$id}", 'unit' => 'pc', 'unit_price' => 50, 'thumbnail' => 'def.png']);

        return Product::withoutGlobalScopes()->findOrFail($id);
    }

    /** A lamp in two colours and two sizes, one of which is written with a dash. */
    protected function lampOfManyKinds(int $id = 2, array $extra = []): Product
    {
        DB::table('colors')->insertOrIgnore([['id' => 1, 'name' => 'Black', 'code' => '#000000'], ['id' => 2, 'name' => 'Dark Red', 'code' => '#8B0000']]);
        DB::table('attributes')->insertOrIgnore(['id' => 1, 'name' => 'Size']);
        $kinds = [];
        foreach (['Black-S', 'Black-X-L', 'Dark Red-S', 'Dark Red-X-L'] as $number => $type) {
            $kinds[] = ['type' => $type, 'price' => 60, 'sku' => "MANY{$id}-{$number}", 'qty' => 3];
        }

        return $this->lamp(id: $id, extra: $extra + [
            'name' => 'Lamp of many kinds', 'colors' => json_encode(['#000000', '#8B0000']), 'attributes' => json_encode(['1']),
            'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Size', 'options' => ['S', 'X-L']]]), 'variation' => json_encode($kinds), 'unit_price' => 60,
        ]);
    }

    /** Works through the steps as the engine does: one by one, and no further than the first that is not done. */
    protected function tell(OdooDomain $domain, string $name, string $type, int $id): void
    {
        $event = new ShopEvent(domain: $domain, name: $name, of: new LocalRef(type: $type, id: (string) $id));
        foreach ($this->app->tagged('odoo.tells') as $teller) {
            /** @var TellsOdoo $teller */
            if ($teller->domain() === $domain && in_array($name, $teller->hears(), true)) {
                foreach ($teller->steps(scope: $this->scope, event: $event) as $step) {
                    if (!$this->odoo->perform(scope: $this->scope, write: $step)->isDone()) {
                        return;
                    }
                }
            }
        }
    }

    protected function hear(RemoteRef $ref, ?OdooDomain $domain = null): InboundResult
    {
        return $this->throughItsHearer(ref: $ref, domain: $domain, method: 'take');
    }

    protected function wouldHear(RemoteRef $ref, ?OdooDomain $domain = null): InboundResult
    {
        return $this->throughItsHearer(ref: $ref, domain: $domain, method: 'preview');
    }

    /** @return list<string> */
    protected function namesOfWrites(): array
    {
        return array_column($this->odoo->writes, 'name');
    }

    private function throughItsHearer(RemoteRef $ref, ?OdooDomain $domain, string $method): InboundResult
    {
        foreach ($this->app->tagged('odoo.hears') as $hearer) {
            /** @var HearsOdoo $hearer */
            if ($hearer->model() === $ref->model && ($domain ?? $hearer->domain()) === $hearer->domain()) {
                return $hearer->{$method}($this->scope, $this->odoo->one(scope: $this->scope, ref: $ref, fields: $hearer->fields($this->scope)));
            }
        }
        $this->fail("Nobody hears {$ref->model}.");
    }
}
