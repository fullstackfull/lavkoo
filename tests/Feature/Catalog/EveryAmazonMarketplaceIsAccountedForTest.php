<?php

namespace Tests\Feature\Catalog;

use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Data\RemoteListing;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\SalesChannels\Sync\ListingSyncService;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\TestCase;

/**
 * Every Amazon marketplace this platform lists is accounted for, one case per marketplace (B-05).
 *
 * B-05's marketplace criterion reads "provider connections and Amazon accounts of any other marketplace or country are narrowed by their own
 * country", and the card records why it was left CODED: "the reviewer did not re-derive the marketplace half independently". That is this file.
 * `ChannelProductMatcherCountryTest` proves the BEHAVIOUR with a chosen sample -- the Egyptian, Turkish and United States marketplaces -- and
 * three of eighteen is a sample, not a derivation. The other fifteen (Canada, Mexico, Brazil, Britain, Germany, France, Italy, Spain, the
 * Netherlands, Sweden, Poland, India, Japan, Singapore and Australia) sit in production code untouched by any test.
 *
 * ## Why the untouched fifteen matter, which is not coverage for its own sake
 *
 * `ChannelAccountCountry::AMAZON_MARKETPLACES` is the only thing that tells a FOREIGN marketplace from an UNKNOWN one, and the two have
 * opposite consequences. Its own docblock says so: the non-Gulf ids "are listed so that an account of one of them is recognised as selling
 * somewhere we have no catalogue, rather than read as 'country unknown' and matched against every country's products." So one id missing,
 * mistyped, or carrying the wrong country moves an account from
 *
 *   - UNMAPPED, nothing proposed, because the account sells where we hold no catalogue -- to
 *   - CONFLICT, where every country's copy of a shared code is a candidate for it.
 *
 * That second state is the cross-country catalogue mixing the whole axis exists to prevent, and it is reached by a typo in a 14-character
 * string that no test reads. The list is also exactly the kind of data that is extended by hand later, when Amazon opens a marketplace and
 * somebody adds a line, which is when a census pays for itself.
 *
 * ## What is derived rather than restated
 *
 * The ids are read from the production constant by reflection, so this file holds no second copy of the list and cannot drift from it. The
 * constant is private and stays private: a public accessor would be a change to production code made for a test, and the point here is to
 * measure what ships, not to adjust it. Which countries the platform SERVES is likewise read at runtime from `ProductCountry::options()`
 * rather than written down, so the day the owner opens a seventh market the expectations move with it instead of going stale.
 *
 * Three outcomes, held apart, because a test where everything answers "nothing" proves nothing:
 *
 *   1. a marketplace of a country we serve     -> SUGGESTED, naming THAT country's product and no other;
 *   2. a marketplace of a country we do not    -> UNMAPPED, no product and no suggestion;
 *   3. an id the list does not hold at all     -> CONFLICT, every country's copy a candidate.
 *
 * ## The teeth, measured, including the mutation that is NOT caught
 *
 * Three mutations of `AMAZON_MARKETPLACES`, each applied and reverted:
 *
 *   - DROP a line (the Australian marketplace): caught. The case for it stops being generated, and the count below fails -- which is the
 *     whole reason the count is asserted rather than derived;
 *   - give a line the WRONG COUNTRY (Egypt's marketplace labelled `SA`): caught. The served/foreign split below becomes `['SA','AE','SA']`;
 *   - MISTYPE an id (one character of the Japanese id): **NOT caught, and it cannot be from inside this repository.** Everything here is
 *     derived from the constant, so a wrong id is simply a different question asked and answered consistently. Which 14-character string
 *     Amazon actually uses is a vendor fact that no code in this tree can check, and inventing a fixture that asserts it would be asserting
 *     my own copy of the same data twice.
 *
 * So what the third case holds is the CONSEQUENCE of that unguarded mutation rather than a guard against it: in production a mistyped line
 * means the real account arrives carrying an id the list does not hold, and that is exactly case (3) -- CONFLICT, every country's copy a
 * candidate. The case is written so the cost is visible at the point where the risk is, and `countryOfMarketplace` is read beside the
 * matcher so the two readings of one list cannot drift even though neither can validate the list's contents.
 *
 * ## One thing observed and deliberately not changed
 *
 * An Amazon account of an unknown marketplace is left AMBIGUOUS rather than refused, so an operator resolving conflicts can still see this
 * platform's products against a listing sold where we have no catalogue. That is the production design ("an account without a country is
 * never narrowed"), it needs a person to act before anything is linked, and B-05's criterion does not ask for it to change. Recorded here
 * because it is the residual risk this census leaves standing, not because it is a defect this file should have fixed.
 */
class EveryAmazonMarketplaceIsAccountedForTest extends TestCase
{
    use BuildsCodeScopeCatalog, BuildsSalesChannelSchema;

    /** Amazon's own id shape: an 'A', then 12 or 13 upper-case letters and digits. A typo of the wrong LENGTH is caught by this alone. */
    private const ID_SHAPE = '/^A[A-Z0-9]{12,13}$/';

    /** The shared SKU and barcode: one box on the shelf of every country, which is what makes a code ambiguous without a country. */
    private const SHARED_CODE = 'SKU-100';

    private const SHARED_BARCODE = '6291234567890';

    private ListingSyncService $listings;

    /** @var array<string, int> the product each served country holds under the shared code, by country */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        $this->addStorefrontCountryColumn();
        $this->listings = app(ListingSyncService::class);

        foreach (ProductCountry::options() as $index => $country) {
            $this->products[$country] = $this->product(id: $index + 1, country: $country);
        }
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /**
     * The marketplace ids as production holds them, one case each.
     *
     * @return array<string, array{0: string, 1: string}> the id and the country the platform's own list gives it
     */
    public static function everyMarketplaceTheListHolds(): array
    {
        $cases = [];
        foreach (self::theList() as $id => $country) {
            $cases[$country . ' (' . $id . ')'] = [$id, $country];
        }

        return $cases;
    }

    /**
     * An Amazon account is narrowed to its own country's product, or is proposed nothing when we hold no catalogue where it sells.
     *
     * Which of the two is expected comes from the platform's configured countries, not from a list written here, so this case is the same
     * assertion for all twenty marketplaces and stays right when a market opens.
     */
    #[DataProvider('everyMarketplaceTheListHolds')]
    public function test_an_account_of_this_marketplace_is_narrowed_to_its_own_country_or_proposed_nothing(string $id, string $country): void
    {
        $this->scopeCodesByCountry();

        $this->listings->sync($this->amazonAccountOf($id), [$this->listing()]);

        if (isset($this->products[$country])) {
            $this->assertSame(SalesChannelProductMapping::SUGGESTED, $this->row()->status, "the {$country} marketplace sells where we have a catalogue, so its own copy is the candidate");
            $this->assertSame($this->products[$country], $this->row()->suggested_product_id, "the {$country} marketplace was proposed another country's copy of the same code");

            return;
        }

        $this->assertSame(
            SalesChannelProductMapping::UNMAPPED,
            $this->row()->status,
            "an account of the {$country} marketplace must be proposed NOTHING: we hold no catalogue there, and a conflict would say one of our products might be its listing",
        );
        $this->assertNull($this->row()->product_id);
        $this->assertNull($this->row()->suggested_product_id);
    }

    /**
     * An id the list does not hold is matched against every country, which is the cost of a line missing from it.
     *
     * This is the state a line missing or mistyped in `AMAZON_MARKETPLACES` produces in production: the real account arrives carrying an id
     * the list does not hold, nothing narrows it, and every country's copy of a shared code becomes a candidate for its listing. The census
     * above cannot check the id VALUES against Amazon -- that is a vendor fact -- so this case carries the cost of getting one wrong
     * instead, which is the honest half of the guard.
     */
    public function test_an_id_the_list_does_not_hold_is_matched_against_every_country_which_is_what_the_list_prevents(): void
    {
        $this->scopeCodesByCountry();

        $this->listings->sync($this->amazonAccountOf('A000NOTAMARKET'), [$this->listing()]);

        $this->assertSame(SalesChannelProductMapping::CONFLICT, $this->row()->status, 'an unknown marketplace has no country, so nothing narrows it and every copy of the code is a candidate');
        $this->assertNull($this->row()->product_id);
    }

    /** The two readings of one list agree: what the matcher narrows by is what `countryOfMarketplace` answers. */
    #[DataProvider('everyMarketplaceTheListHolds')]
    public function test_the_country_the_platform_publishes_for_this_marketplace_is_the_country_in_its_list(string $id, string $country): void
    {
        $this->assertSame($country, ChannelAccountCountry::countryOfMarketplace($id));
        $this->assertSame($country, ChannelAccountCountry::countryOfMarketplace(strtolower(' ' . $id . ' ')), 'a marketplace id is the same marketplace however a form was filled in');
    }

    /**
     * The list is the Gulf marketplaces we sell in plus the foreign ones Amazon also runs, and every id has Amazon's own shape.
     *
     * The count is asserted so that adding a marketplace is a deliberate act: a new line fails here until the figure is moved, which is the
     * moment to ask whether that country has a storefront. The split is asserted rather than the names, because the names are the data.
     */
    public function test_the_list_is_the_markets_we_serve_plus_the_foreign_marketplaces_amazon_also_runs(): void
    {
        $served = array_values(array_filter(self::theList(), fn (string $country): bool => isset($this->products[$country])));
        $foreign = array_values(array_filter(self::theList(), fn (string $country): bool => !isset($this->products[$country])));

        $this->assertSame(['SA', 'AE'], $served, 'Amazon runs a marketplace in two of this platform\'s countries; a third would need its own line');
        $this->assertCount(18, $foreign, 'Amazon opened or closed a marketplace: add it with the country it sells in, or this account is read as country-unknown and matched against every country\'s products');
        $this->assertSame($foreign, array_unique($foreign), 'two lines name one country, so one of them is wrong');

        foreach (self::theList() as $id => $country) {
            $this->assertMatchesRegularExpression(self::ID_SHAPE, $id, "{$id} is not the shape of an Amazon marketplace id, so no account will ever match it");
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $country, "{$id} names '{$country}', which is not a two-letter country code");
        }
    }

    /**
     * The production list itself, read where it lives.
     *
     * @return array<string, string> the marketplace id, and the country it sells in
     */
    private static function theList(): array
    {
        /** @var array<string, string> $list */
        $list = (new ReflectionClass(ChannelAccountCountry::class))->getConstant('AMAZON_MARKETPLACES');

        return $list;
    }

    private function amazonAccountOf(string $marketplaceId): SalesChannelAccount
    {
        return SalesChannelAccount::create([
            'channel' => 'amazon', 'name' => 'Amazon account', 'enabled' => true, 'settings' => ['region' => 'eu', 'marketplace_ids' => [$marketplaceId]],
        ]);
    }

    private function product(int $id, string $country): int
    {
        DB::table('products')->insert([
            'id' => $id, 'name' => 'Product ' . $id, 'code' => self::SHARED_CODE, 'barcode' => self::SHARED_BARCODE, 'added_by' => 'admin',
            'product_type' => 'physical', 'variation' => '[]', 'storefront_country' => $country,
        ]);

        return $id;
    }

    private function listing(): RemoteListing
    {
        return new RemoteListing(
            '999', self::SHARED_CODE, 'content-1', self::SHARED_BARCODE, null, 'A listing', null, 'onSale',
            Money::of('99'), 'SAR', 5, CarbonImmutable::parse('2026-11-10'), ['title' => 'A listing'],
        );
    }

    private function row(): SalesChannelProductMapping
    {
        return SalesChannelProductMapping::firstOrFail();
    }
}
