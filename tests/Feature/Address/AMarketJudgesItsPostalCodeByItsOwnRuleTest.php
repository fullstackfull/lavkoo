<?php

namespace Tests\Feature\Address;

use App\Enums\Address\AddressChannel;
use App\Services\Address\AddressSchema;
use App\Services\Fulfillment\Support\MarketPostalCode;
use App\Services\ShippingAddressService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The fourth of H1-05's four checks: "an address in each of the other five countries is checked against that country's regions,
 * cities, postal code and phone format". The postal code was the one no market had -- Saudi Arabia included -- and
 * {@see SixCountryStructuredAddressGapTest} measured that absence rather than describing it.
 *
 * What is proved here, in the order the cases run:
 *
 * - **As the platform ships, nothing is judged.** `gcc.storefronts.postal_code.enforced` is off, so an impossible code is still
 *   refused by nobody in any of the six markets. That is not an endorsement; it is the dormancy, and the gap file's own
 *   `current_behaviour` cases go on passing because of it.
 * - **Switched on, each market is judged by its own published format** and by nobody else's: five digits in Saudi Arabia and
 *   Kuwait, three in Oman, three or four in Bahrain. The teeth of that claim need no mutation -- a three-digit Omani code and a
 *   five-digit Saudi one are each refused in the other's market, so no single shared rule can satisfy the data set.
 * - **The Emirates and Qatar operate no postal code**, so they judge nothing even with the switch on. A pattern there would
 *   refuse every address in two of the six markets.
 * - **An empty code is never refused**, with the switch on or off, because `zip` is optional on every path that writes an address.
 * - **A country outside the six markets is judged by nothing**, rather than by the default market's rule.
 * - **The check reaches the real paths**, not only the service: the website's own input builder and the REST API's field list both
 *   forward `zip` now, and the attributes the service returns still never name `zip`, so nothing about what is STORED changed.
 */
class AMarketJudgesItsPostalCodeByItsOwnRuleTest extends AddressTestCase
{
    /** @var array<string, int> */
    private array $saudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saudi = $this->seedAddressCatalog();
        AddressSchema::setMode(AddressSchema::MODE_STRICT);
    }

    private function service(): ShippingAddressService
    {
        return app(ShippingAddressService::class);
    }

    private function enforce(): void
    {
        config(['gcc.storefronts.postal_code.enforced' => true]);
    }

    /** The refusal a postal code earns in a market, or null when it earns none. @return array<string, array<int, string>>|null */
    private function refusalFor(string $country, mixed $zip): ?array
    {
        try {
            $this->service()->assertPostalCode(zip: $zip, country: $country);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return null;
    }

    // ---- as it ships ------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function theSixMarkets(): array
    {
        return ['SA' => ['SA'], 'AE' => ['AE'], 'KW' => ['KW'], 'QA' => ['QA'], 'BH' => ['BH'], 'OM' => ['OM']];
    }

    #[DataProvider('theSixMarkets')]
    public function test_as_the_platform_ships_an_impossible_postal_code_is_refused_in_no_market(string $market): void
    {
        $this->assertFalse(MarketPostalCode::enforced(), 'the switch ships off');
        $this->assertNull($this->refusalFor(country: $market, zip: 'not a postal code at all'));
    }

    /** The service's own entry point, not only the assertion: a Saudi address saves with free text in `zip` exactly as it always has. */
    public function test_as_the_platform_ships_a_saudi_address_still_saves_with_free_text_in_its_postal_code(): void
    {
        $attributes = $this->service()->structuredAttributes([
            'country' => 'SA',
            'region_id' => $this->saudi['region_EAS'],
            'city_id' => $this->saudi['khobar'],
            'national_address' => 'RAGI 2929',
            'district' => 'Al Rakah',
            'phone' => '+966501234567',
            'zip' => 'not a postal code',
        ], AddressChannel::Web);

        $this->assertSame($this->saudi['khobar'], $attributes['city_id']);
        $this->assertArrayNotHasKey('zip', $attributes, 'a postal code is read here and never written from here');
    }

    // ---- switched on: each market's own format ----------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: string}> */
    public static function aCodeEachMarketAccepts(): array
    {
        return [
            'Saudi Arabia writes five digits' => ['SA', '11564'],
            'Kuwait writes five digits' => ['KW', '13001'],
            'Bahrain writes three' => ['BH', '428'],
            'Bahrain writes four' => ['BH', '1216'],
            'Oman writes three' => ['OM', '112'],
        ];
    }

    #[DataProvider('aCodeEachMarketAccepts')]
    public function test_a_market_accepts_a_postal_code_in_its_own_published_format(string $market, string $zip): void
    {
        $this->enforce();

        $this->assertNull($this->refusalFor(country: $market, zip: $zip));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function aCodeEachMarketRefuses(): array
    {
        return [
            'a three-digit Omani code is not a Saudi one' => ['SA', '112'],
            'a four-digit Bahraini code is not a Kuwaiti one' => ['KW', '1216'],
            'a five-digit Saudi code is not an Omani one' => ['OM', '11564'],
            'a five-digit Saudi code is not a Bahraini one' => ['BH', '11564'],
            'letters are a code in no market' => ['SA', 'ABCDE'],
            'a code with a space is not five digits' => ['SA', '115 64'],
        ];
    }

    #[DataProvider('aCodeEachMarketRefuses')]
    public function test_a_market_refuses_a_postal_code_that_is_not_in_its_own_format(string $market, string $zip): void
    {
        $this->enforce();

        $this->assertSame(['zip'], array_keys((array) $this->refusalFor(country: $market, zip: $zip)));
    }

    /**
     * The teeth of the two cases above together, said in one assertion so a reader does not have to pair them up: no single rule
     * could pass this data set, because each market's own code is the other's refusal.
     */
    public function test_no_one_shared_rule_could_satisfy_the_six_markets(): void
    {
        $this->enforce();

        $this->assertNull($this->refusalFor(country: 'SA', zip: '11564'));
        $this->assertNotNull($this->refusalFor(country: 'OM', zip: '11564'));
        $this->assertNull($this->refusalFor(country: 'OM', zip: '112'));
        $this->assertNotNull($this->refusalFor(country: 'SA', zip: '112'));
    }

    // ---- the markets with no postal code at all ---------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function theMarketsWithNoPostalCode(): array
    {
        return ['the Emirates' => ['AE'], 'Qatar' => ['QA']];
    }

    #[DataProvider('theMarketsWithNoPostalCode')]
    public function test_a_market_that_operates_no_postal_code_judges_nothing_even_switched_on(string $market): void
    {
        $this->enforce();

        $this->assertNull(MarketPostalCode::patternOf($market));
        $this->assertNull($this->refusalFor(country: $market, zip: 'anything the customer typed'));
        $this->assertNull($this->refusalFor(country: $market, zip: '11564'));
    }

    // ---- what is never refused --------------------------------------------------------------------------------------

    /** @return array<string, array{0: mixed}> */
    public static function anEmptyPostalCode(): array
    {
        return ['absent' => [null], 'an empty string' => [''], 'only spaces' => ['   ']];
    }

    #[DataProvider('anEmptyPostalCode')]
    public function test_an_empty_postal_code_is_never_refused_in_the_market_that_has_the_strictest_rule(mixed $zip): void
    {
        $this->enforce();

        $this->assertNull($this->refusalFor(country: 'SA', zip: $zip));
    }

    public function test_a_country_outside_the_six_markets_is_judged_by_nothing(): void
    {
        $this->enforce();

        $this->assertNull(MarketPostalCode::patternOf('EG'));
        $this->assertNull($this->refusalFor(country: 'EG', zip: 'not a postal code at all'));
    }

    /**
     * An address that names no country is judged by NOTHING, which is what the phone rule does with one -- a market the six do not
     * name has no plan and the default market's is not borrowed for it.
     *
     * The reader the other side of the service answers differently on purpose: {@see MarketPostalCode::patternOf()} falls back to the
     * default storefront for a caller that holds a market key rather than address text, which is the sibling phone class's own
     * behaviour and what fulfilment needs. Both halves are asserted here so neither can be changed believing the other agreed.
     */
    public function test_an_address_that_names_no_country_is_judged_by_nothing_though_the_reader_still_answers_the_default_market(): void
    {
        $this->enforce();
        config(['gcc.storefronts.default_country' => 'SA']);

        $this->assertNull($this->refusalFor(country: '', zip: '112'));
        $this->assertSame(config('gcc.storefronts.postal_code.markets.SA'), MarketPostalCode::patternOf(null));
        $this->assertSame(config('gcc.storefronts.postal_code.markets.SA'), MarketPostalCode::patternOf(''));
    }

    /**
     * And the fallback is the SETTING, not a market written into this class: a platform whose default storefront is blank judges
     * nothing rather than having Saudi Arabia's plan applied to it.
     *
     * This is the half the sibling phone class answers the other way round, and the reason is which way a null answer falls: a
     * null phone rule holds a shipment, so that class keeps a last resort; a null postal pattern accepts the address, so this one
     * needs none and a Saudi literal in here would only be a default somebody has to come back and move.
     */
    public function test_a_configuration_that_names_no_default_market_judges_nothing_rather_than_borrowing_saudi_arabias_plan(): void
    {
        $this->enforce();
        config(['gcc.storefronts.default_country' => '']);

        $this->assertNull(MarketPostalCode::patternOf(null));
        $this->assertNull(MarketPostalCode::patternOf(''));
        $this->assertTrue(MarketPostalCode::answersItsMarket(country: null, zip: 'not a postal code at all'));
        $this->assertNull($this->refusalFor(country: '', zip: 'not a postal code at all'));

        $this->assertSame(config('gcc.storefronts.postal_code.markets.KW'), MarketPostalCode::patternOf('KW'));
    }

    /**
     * The market is resolved from the spelling the address book actually holds -- the English name -- and from a code and an Arabic
     * name too. Without this the rule was keyed by ISO code and reachable by nothing a real address carries.
     *
     * @return array<string, array{0: string}>
     */
    public static function theSpellingsOneMarketReachesTheRuleBy(): array
    {
        return ['the English name the address book holds' => ['Kuwait'], 'an ISO code an older client sends' => ['KW'], 'the Arabic name an operator types' => ['الكويت']];
    }

    #[DataProvider('theSpellingsOneMarketReachesTheRuleBy')]
    public function test_one_market_is_reached_by_every_spelling_an_address_carries(string $spelling): void
    {
        $this->enforce();

        $this->assertNull($this->refusalFor(country: $spelling, zip: '13001'));
        $this->assertSame(['zip'], array_keys((array) $this->refusalFor(country: $spelling, zip: '1216')));
    }

    // ---- the real save path ------------------------------------------------------------------------------------------

    /** Switched on, the check is reached by the service's own entry point and not only by the assertion a test can call. */
    public function test_switched_on_the_save_path_itself_refuses_a_saudi_address_whose_postal_code_is_not_five_digits(): void
    {
        $this->enforce();

        try {
            $this->service()->structuredAttributes([
                'country' => 'SA',
                'region_id' => $this->saudi['region_EAS'],
                'city_id' => $this->saudi['khobar'],
                'national_address' => 'RAGI 2929',
                'district' => 'Al Rakah',
                'phone' => '+966501234567',
                'zip' => 'not a postal code',
            ], AddressChannel::Web);

            $this->fail('the save path accepted a postal code the market does not write');
        } catch (ValidationException $e) {
            $this->assertSame(['zip'], array_keys($e->errors()));
        }
    }

    /**
     * The check is asked BEFORE the market branches, so it reaches the five markets whose structured place is dormant -- which is
     * where the criterion asks for it. A Kuwaiti address still gets no region or city here; what it now gets is its own postal rule.
     */
    public function test_switched_on_an_address_in_a_market_with_no_structured_place_is_still_judged_on_its_postal_code(): void
    {
        $this->enforce();

        $this->assertSame([], $this->service()->structuredAttributes([
            'country' => 'Kuwait',
            'phone' => '51234567',
            'zip' => '13001',
        ], AddressChannel::Web));

        try {
            $this->service()->structuredAttributes([
                'country' => 'Kuwait',
                'phone' => '51234567',
                'zip' => '1216',
            ], AddressChannel::Web);

            $this->fail('a Kuwaiti address was accepted with a code Kuwait does not write');
        } catch (ValidationException $e) {
            $this->assertSame(['zip'], array_keys($e->errors()));
        }
    }

    /** With the unified address off, the check is unreachable: it is asked after that guard, as every other address rule is. */
    public function test_with_the_unified_address_off_the_postal_code_is_not_judged_even_switched_on(): void
    {
        $this->enforce();
        AddressSchema::setMode(AddressSchema::MODE_OFF);

        $this->assertSame([], $this->service()->structuredAttributes([
            'country' => 'SA',
            'zip' => 'not a postal code',
        ], AddressChannel::Web));
    }

    /**
     * The two paths that never forwarded `zip` now do, which is what connects the rule to a customer rather than to a test.
     * Asserted by reading the declarations themselves: a field list and an input builder are the whole of the wiring, and a
     * behavioural test of each would have to post a form to prove the same one line.
     */
    public function test_the_website_and_the_rest_api_both_forward_the_postal_code_to_the_rule(): void
    {
        $api = new \ReflectionClass(\App\Http\Controllers\RestAPI\v1\CustomerController::class);
        $this->assertContains('zip', $api->getConstant('STRUCTURED_ADDRESS_FIELDS'), 'the REST address fields must carry zip');

        $website = file_get_contents(base_path('app/Services/Address/StorefrontAddressService.php'));
        $this->assertStringContainsString("\$input['zip'] = \$attributes['zip'];", (string) $website);
    }

    // ---- which markets it is enforced in (h:105, the owner's own question) ------------------------------------------

    /**
     * The adoption path this rule has always described was not expressible until 2026-12-21.
     *
     * Both this class's docblock and the configuration beside it said the rule is "adopted market by market after the stored
     * codes have been read" -- and `enforced` is ONE boolean over all six markets, so the only two settings were judge nothing
     * anywhere and judge everything everywhere. The owner's question, `h:105` of `OWNER_DECISION_REGISTER.md`, is literally WHICH
     * MARKETS, and there was no way to write the answer down. `enforced_in` is that answer's shape, and it ships EMPTY: which
     * markets to name is not decided here, because a market with stored addresses cannot be judged until its stored codes have
     * been read, and that read is a production data read.
     */
    public function test_as_the_platform_ships_the_rule_is_enforced_in_no_market_by_name_either(): void
    {
        $this->assertFalse(MarketPostalCode::enforced(), 'the whole-platform switch ships off');
        $this->assertSame([], MarketPostalCode::enforcedMarkets(), 'and no market is named on its own');

        foreach (array_keys(self::theSixMarkets()) as $market) {
            $this->assertFalse(MarketPostalCode::enforcedIn($market), $market);
        }
    }

    /** One market named is one market judged, and the other five are left exactly as they are today. */
    public function test_a_market_named_on_its_own_is_judged_and_the_others_are_not(): void
    {
        config(['gcc.storefronts.postal_code.enforced_in' => ['KW']]);

        $this->assertTrue(MarketPostalCode::enforcedIn('KW'));
        $this->assertNotNull($this->refusalFor(country: 'KW', zip: '123'), 'Kuwait writes five digits and this is three');

        // Saudi Arabia is the market whose stored codes hold free text, and it is untouched: this is the whole point of a lever
        // that names one market, and it is what makes adopting the rule somewhere safe.
        $this->assertFalse(MarketPostalCode::enforcedIn('SA'));
        $this->assertNull($this->refusalFor(country: 'SA', zip: 'not a postal code at all'));
        $this->assertNull($this->refusalFor(country: 'OM', zip: 'not a postal code at all'));
    }

    /** A code is read however it is written down, because an operator types a list by hand. */
    public function test_a_market_is_named_whatever_case_and_spacing_it_is_written_in(): void
    {
        config(['gcc.storefronts.postal_code.enforced_in' => ['  kw ', 'om']]);

        $this->assertSame(['KW', 'OM'], MarketPostalCode::enforcedMarkets());
        $this->assertTrue(MarketPostalCode::enforcedIn('KW'));
        $this->assertTrue(MarketPostalCode::enforcedIn('OM'));
        $this->assertFalse(MarketPostalCode::enforcedIn('BH'));
    }

    /** The old switch still means what it always meant: every market, whatever the list holds. */
    public function test_the_whole_platform_switch_still_enforces_every_market_including_ones_the_list_leaves_out(): void
    {
        $this->enforce();
        config(['gcc.storefronts.postal_code.enforced_in' => ['KW']]);

        foreach (array_keys(self::theSixMarkets()) as $market) {
            $this->assertTrue(MarketPostalCode::enforcedIn($market), $market);
        }

        $this->assertNotNull($this->refusalFor(country: 'SA', zip: 'not a postal code at all'));
    }

    /** An address that names no country is read as the default storefront here too, so the two readers cannot disagree. */
    public function test_an_address_that_names_no_country_is_judged_by_the_default_markets_entry(): void
    {
        config(['gcc.storefronts.postal_code.enforced_in' => ['SA']]);

        $this->assertSame('SA', strtoupper((string) config('gcc.storefronts.default_country')), 'the world of this test');
        $this->assertTrue(MarketPostalCode::enforcedIn(null), 'which is the market `patternOf(null)` reads as well');
        $this->assertTrue(MarketPostalCode::enforcedIn(''));

        config(['gcc.storefronts.postal_code.enforced_in' => ['KW']]);
        $this->assertFalse(MarketPostalCode::enforcedIn(null), 'the default market is not named, so nothing is judged');
    }

    /** A list that is not a list, or holds something that is not a code, names no market rather than crashing. */
    public function test_a_list_that_is_not_a_list_names_no_market(): void
    {
        foreach ([null, 'KW', 42, false] as $nonsense) {
            config(['gcc.storefronts.postal_code.enforced_in' => $nonsense]);
            $this->assertSame([], MarketPostalCode::enforcedMarkets(), 'a list is a list');
            $this->assertFalse(MarketPostalCode::enforcedIn('KW'));
        }

        config(['gcc.storefronts.postal_code.enforced_in' => ['', '   ', ['KW']]]);
        $this->assertSame([], MarketPostalCode::enforcedMarkets(), 'an empty entry is not a market');
    }

    /** A market the rule is enforced in, but which operates no postal code, still judges nothing. */
    public function test_naming_a_market_with_no_postal_code_at_all_judges_nothing_in_it(): void
    {
        config(['gcc.storefronts.postal_code.enforced_in' => ['AE', 'QA']]);

        $this->assertTrue(MarketPostalCode::enforcedIn('AE'), 'it is named');
        $this->assertNull(MarketPostalCode::patternOf('AE'), 'and it has no plan to be judged by');
        $this->assertNull($this->refusalFor(country: 'AE', zip: 'anything at all'));
        $this->assertNull($this->refusalFor(country: 'QA', zip: '99999999'));
    }
}
