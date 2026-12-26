<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Models\LegalEntity;
use App\Services\Markets\MarketRegister;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\SellingCompanyWriter;
use App\Services\Storefront\StorefrontLegalPublisher;
use App\Services\Storefront\StorefrontLegalReview;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontTaxApproval;
use App\Services\Storefront\StorefrontTaxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * What a market needs under it before anybody sells there: a company, its tax, its texts and its ways of sending.
 *
 * Only a market the platform ships is given them here, and through the services the panel itself calls. A market that was added from the panel has to have been set up in the
 * panel: finding that something of it is missing is what the test world is for, so nothing is put in its place.
 */
final class MarketGround
{
    /** The two ways of sending of every market, by the price in riyals. */
    private const SENDING = ['Standard delivery' => 18, 'Express delivery' => 35];

    private const TEXTS = ['en' => 'Test text of %s for %s. It was written for a test world and is no legal document.', 'ar' => 'نص تجريبي (%s) لسوق %s. كُتب لعالم اختبار وليس وثيقة قانونية.'];

    public function __construct(
        private readonly LegalEntityRegistry $companies,
        private readonly SellingCompanyWriter $company,
        private readonly StorefrontTaxWriter $tax,
        private readonly StorefrontTaxApproval $taxApproval,
        private readonly StorefrontLegalPublisher $texts,
        private readonly StorefrontLegalReview $review,
        private readonly InventoryLocationService $warehouses,
    ) {
    }

    public function prepare(MarketProfile $market, CarbonImmutable $now): void
    {
        if (!in_array($market->code, StorefrontResolver::fromConfig()->countriesServed(), true)) {
            throw new RuntimeException("{$market->code} is no market of this platform yet. Add it in the panel first (Storefronts, Markets, New market): the test world does not add a market behind the panel's back.");
        }
        if (!MarketRegister::added($market->code)) {
            $this->shippedMarket(market: $market, now: $now);
        }
    }

    private function shippedMarket(MarketProfile $market, CarbonImmutable $now): void
    {
        $by = PlatformWorld::mailOf('legal');

        if ($this->companyOf($market) === null) {
            $this->company->write(country: $market->code, values: ['legal_name' => "Invented Beauty Trading {$market->name}", 'trade_name' => 'LAVKOO Test', 'invoice_series_key' => "T{$market->code}", 'address' => $market->address(1)['address'], 'invoices_numbered_from' => $now->subYears(2)->toDateString()], isActive: true, by: $by);
        }
        if ($market->code !== StorefrontResolver::fromConfig()->defaultCountry()) {
            $this->taxAndTexts(market: $market, now: $now, by: $by);
        }
        if (DB::table('shipping_methods')->where('storefront_country', $market->code)->doesntExist()) {
            foreach (self::SENDING as $name => $price) {
                DB::table('shipping_methods')->insert(['creator_id' => 1, 'creator_type' => 'admin', 'title' => $name, 'cost' => $market->written($market->priceOf($price)), 'duration' => '2 to 4 days', 'status' => 1, 'storefront_country' => $market->code] + MarketStage::at($now));
            }
        }
        $this->warehouses->ensureDefaults();
        $this->warehouses->ensureOwnWarehouseFor($market->code);
    }

    private function taxAndTexts(MarketProfile $market, CarbonImmutable $now, string $by): void
    {
        $approver = PlatformWorld::mailOf('approver');
        $reference = "TEST-WORLD-{$market->code}";

        if (!$this->taxApproval->isApproved($market->code)) {
            if ($market->taxPercent > 0) {
                $this->tax->write(country: $market->code, type: StorefrontTaxWriter::ORDER_WISE, rates: [['name' => 'VAT', 'rate' => (float) $market->taxPercent]], isIncluded: false, by: $by);
            }
            $this->taxApproval->approve(country: $market->code, decision: $market->taxPercent > 0 ? StorefrontTaxApproval::DECISION_SETUP : StorefrontTaxApproval::DECISION_NO_TAX, approvedBy: $approver, reference: $reference);
        }
        if (DB::table('storefront_legal_documents')->where('country_code', $market->code)->doesntExist()) {
            $this->publishTheTexts($market);
        }
        if (!$this->review->isRecorded($market->code)) {
            $this->review->record(country: $market->code, reviewedBy: $approver, reference: $reference, reviewedOn: $now->toDateString());
        }
    }

    private function publishTheTexts(MarketProfile $market): void
    {
        [$author, $approver] = [$this->adminOf('legal'), $this->adminOf('approver')];

        foreach (config('gcc.storefronts.legal.required_documents') as $type) {
            foreach (self::TEXTS as $locale => $text) {
                $draft = $this->texts->draftFromTemplate(country: $market->code, documentType: $type, locale: $locale, template: "Template of {$type}", author: $author);
                $this->texts->edit(textId: $draft->id, body: sprintf($text, $type, $locale === 'ar' ? $market->arabicName : $market->name), editor: $author);
                $this->texts->approve(textId: $draft->id, approver: $approver);
                $this->texts->publish(textId: $draft->id, publisher: $approver);
            }
        }
    }

    private function adminOf(string $who): int
    {
        return (int) (DB::table('admins')->where('email', PlatformWorld::mailOf($who))->value('id') ?? throw new RuntimeException('The head office of the test world is not there: build the platform first.'));
    }

    private function companyOf(MarketProfile $market): ?LegalEntity
    {
        return $this->companies->forCountry($market->code);
    }

    /** What the sales of the market are written with. */
    public function stage(MarketProfile $market, WorldSize $size, int $seed, Rows $rows, CarbonImmutable $now, string $passwordHash): MarketStage
    {
        $company = $this->companyOf($market) ?? throw new RuntimeException("{$market->code} has no company that sells there.");
        $warehouse = $this->warehouses->ownWarehouseOf($market->code)?->id
            ?? ($market->code === StorefrontResolver::fromConfig()->defaultCountry() ? DB::table('inventory_locations')->where('type', 'own_warehouse')->whereNull('storefront_country')->orderBy('id')->value('id') : null);
        $stage = new MarketStage(market: $market, size: $size, seed: $seed, rows: $rows, now: $now, company: (int) $company->id, companyName: trim((string) $company->legal_name), companyOnPaper: json_encode($this->companies->identityOf($company), JSON_UNESCAPED_UNICODE), warehouse: $warehouse === null ? null : (int) $warehouse, passwordHash: $passwordHash);
        $methods = DB::table('shipping_methods')->where(['storefront_country' => $market->code, 'creator_type' => 'admin', 'status' => 1])->orderBy('id')->pluck('cost', 'id');
        $stage->sendingCosts = $methods->map(static fn (mixed $cost): int => (int) round((float) $cost * 10 ** $market->decimals))->all();

        if ($stage->sendingCosts === []) {
            throw new RuntimeException("{$market->code} has no way of sending. Add one in the panel first.");
        }

        return $stage;
    }

    /** @return array{vat: ?int, setup: ?int} the rate and the setup an order of the market names */
    public function taxRowsOf(MarketProfile $market): array
    {
        $isDefault = $market->code === StorefrontResolver::fromConfig()->defaultCountry();
        $setup = DB::table('system_tax_setups')->where('is_active', 1)->when($isDefault, static fn ($query) => $query->where('is_default', 1), static fn ($query) => $query->where('country_code', $market->code))->orderBy('id')->first();
        $ids = json_decode((string) ($setup->tax_ids ?? '[]'), true) ?: [];

        return ['vat' => isset($ids[0]) ? (int) $ids[0] : null, 'setup' => $setup === null ? null : (int) $setup->id];
    }
}
