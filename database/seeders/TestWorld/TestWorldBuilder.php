<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Services\Storefront\InvoiceNumberAllocator;
use App\Services\TestWorld\DeclaredTestWorld;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Fills a declared test database with the platform and its markets. The same seed makes the same world, its days counted back from now. */
final class TestWorldBuilder
{
    /** The shop counts its orders from here. */
    private const FIRST_ORDER = 100001;

    /** What the server of a shop refuses, the seeder has refused too: the connection of the application is not strict. */
    private const STRICT = "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'";

    /** Tables that hold what the platform is, and not what was done in it. */
    private const KEPT = [
        'migrations', 'business_settings', 'currencies', 'admin_roles', 'admins', 'categories', 'brands', 'attributes', 'colors', 'taxes', 'system_tax_setups', 'tax_additional_setups', 'legal_entities', 'storefront_legal_documents', 'storefront_legal_acceptances', 'markets', 'shipping_methods', 'shipping_types',
        'inventory_locations', 'addon_settings', 'oauth_clients', 'oauth_personal_access_clients', 'offline_payment_methods', 'withdrawal_methods', 'shops', 'translations', 'themes', 'theme_versions', 'theme_sections', 'theme_blocks', 'theme_assets', 'theme_saved_parts', 'experience_pages', 'audit_logs', 'platform_admin_audit_logs', 'platform_admin_audit_checkpoints', 'platform_admin_audit_tail', 'platform_market_settings',
        'payment_gateway_accounts', 'email_templates', 'business_pages', 'help_topics', 'social_medias', 'notification_messages', 'address_regions', 'address_cities', 'permissions', 'roles', 'login_setups', 'storages', 'sensitive_action_approvals',
    ];

    public function __construct(private readonly DeclaredTestWorld $world, private readonly MarketGround $ground, private readonly MarketThemes $themes, private readonly InvoiceNumberAllocator $invoices)
    {
    }

    /**
     * @param list<string> $markets
     * @param Closure(string): void $tell
     * @return array<string, int> the rows written, by table
     */
    public function build(array $markets, WorldSize $size, int $seed, CarbonImmutable $now, Closure $tell): array
    {
        $this->world->assertConnected();
        $this->beStrict();
        $rows = new Rows();
        $rows->startAt(table: 'orders', first: self::FIRST_ORDER);
        $password = (string) config('test_world.password');
        $decimals = max(0, ...array_map(static fn (string $code): int => MarketProfile::of($code)->decimals, $markets));
        $platform = new PlatformWorld(rows: $rows, password: $password, now: $now->subYear()->toDateTimeString(), decimals: $decimals);

        if (!$platform->isBuilt()) {
            $platform->build();
            $tell('The platform is there, with ' . (new Pictures(Storage::disk('public')))->lay() . ' pictures.');
        } else {
            $platform->settings();
            Artisan::call('cache:clear');
        }

        $hash = Hash::make($password);
        foreach ($markets as $code) {
            $this->market(market: MarketProfile::of($code), size: $size, seed: $seed, rows: $rows, now: $now, hash: $hash, tell: $tell);
        }

        return $rows->counts();
    }

    private function market(MarketProfile $market, WorldSize $size, int $seed, Rows $rows, CarbonImmutable $now, string $hash, Closure $tell): void
    {
        if (DB::table('products')->where('storefront_country', $market->code)->exists()) {
            throw new RuntimeException("{$market->code} has goods already. Empty the world first (world:empty), or bring back a snapshot.");
        }

        $began = microtime(true);
        $this->ground->prepare(market: $market, now: $now);
        $stage = $this->ground->stage(market: $market, size: $size, seed: $seed, rows: $rows, now: $now, passwordHash: $hash);

        DB::transaction(function () use ($stage, $rows, $market): void {
            $ledgers = new Ledgers($stage);
            $goods = new MarketGoods($stage);
            $promotions = new MarketPromotions($stage);
            $sales = new MarketSales(stage: $stage, ledgers: $ledgers);
            $tax = $this->ground->taxRowsOf($market);

            (new MarketPeople($stage))->build();
            $goods->stock();
            $promotions->coupons();
            $sales->sell(vat: $tax['vat'], taxSetup: $tax['setup']);
            $sales->finish();
            $promotions->build();
            $goods->writeWhatIsLeft();
            $ledgers->write();
            $rows->writeAll();
        });

        $designs = $this->themes->dress(market: $market, designer: (int) DB::table('admins')->where('email', PlatformWorld::mailOf('designer'))->value('id'));
        $invoices = count($this->invoices->allocateWhatIsDue());
        $tell(sprintf('%s: %d products, %d customers, %d orders, %d invoices numbered, %d designs, %.1f s.', $market->code, count($stage->products), count($stage->customers), $size->orders(), $invoices, $designs, microtime(true) - $began));
    }

    /** Takes away everything that was done in the world and leaves the platform, its markets and their designs. @return int the tables emptied */
    public function empty(): int
    {
        $this->world->assertConnected();
        $emptied = 0;
        DB::statement('SET SESSION foreign_key_checks = 0');

        foreach (DB::select("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'") as $table) {
            if (!in_array($table->name, self::KEPT, true)) {
                DB::table($table->name)->truncate();
                $emptied++;
            }
        }
        DB::statement('SET SESSION foreign_key_checks = 1');
        DB::table('shops')->where('author_type', '!=', 'admin')->delete();
        DB::table('admins')->where('email', 'like', 'staff%.__@world.test')->delete();
        DB::table('translations')->whereIn('translationable_type', ['App\Models\Product', 'App\Models\Shop'])->delete();
        Artisan::call('cache:clear');

        return $emptied;
    }

    private function beStrict(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement(self::STRICT);
        }
    }
}
