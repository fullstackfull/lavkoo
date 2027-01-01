<?php

namespace App\Services\Shipping;

use App\Enums\Geography\PlaceService;
use App\Models\ShippingAddress;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\RoadsOfAccounts;
use App\Services\Fulfillment\Decision\Data\GoodsOfAnAccount;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsABasket;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Support\ProviderRouteSupport;
use App\Services\Geography\Address\DeliveryCoverage;
use App\Services\Geography\Data\PlaceAsked;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one service that answers whether a basket may be shipped to a destination, and whether doing so crosses a border (H1-06).
 *
 * Before this, each surface asked its own question: the website and the API each checked the platform's global country list, the dispatch
 * preflight checked an address and a phone, and nothing anywhere compared the destination with what a product is permitted to do or what a
 * carrier is contracted to carry. Three surfaces with three answers is how a customer is refused at one and accepted at another.
 *
 * It composes the two facts that decide it, and it FAILS CLOSED on both:
 *
 *  - {@see CrossBorderPolicy} -- may this storefront sell into that country at all. No open pair means no, which is how it ships.
 *  - {@see ProductDestinationPermission} -- may this product go there at all. No record means no.
 *  - {@see ProviderRouteSupport} -- does the carrier of this line serve that route. An undeclared route is not served.
 *  - {@see RegulatedShippingGate} -- is this a regulated or unclassified product crossing a border without a recorded clearance. A
 *    carrier that covers the route never overrides it, which is why it is asked separately and not behind the carrier check.
 *  - {@see CustomsDuty} -- can the duty on this route be determined at all. Only while duty is `strict`: a route nobody has written a
 *    rule for is refused rather than charged zero, because a zero is an answer and nobody may give it without a rule.
 *  - {@see CrossBorderTax} -- has a reviewer confirmed the tax that is in the total. Only while it is `strict`, and only BEFORE payment: an order that was
 *    taken keeps the tax it was shown, and a parcel already paid for is not held because a reading was withdrawn.
 *
 * **With the switch off it answers `local` and allowed, always**, so every surface behaves exactly as it does today and the Saudi platform
 * is untouched. That is not a shortcut: a platform serving one country has no cross-border question to answer, and the switch is what says
 * a second country is open.
 *
 * A till sale has no destination other than the counter it is sold at, which is inside its own market: `decide` is asked about a delivery
 * address, and a POS sale has none, so the answer for one is always local. That is the reading of I2-09's rule that a till sale follows the
 * country of its products.
 */
final class ShippingEligibility
{
    public function __construct(
        private readonly CrossBorderTax $tax,
        private readonly DeliveryCoverage $coverage,
        private readonly WhoShipsABasket $whoShips,
        private readonly KeptDecisions $keptDecisions,
        private readonly RoadsOfAccounts $roads,
    )
    {
    }

    /** Whether anything is asked of an address before money is taken: the border, the carrier's coverage, or who ships for whom. */
    public static function isAsked(): bool
    {
        return self::isOn() || DeliveryCoverage::isOn() || OwnersRules::areOn();
    }

    /**
     * Why these goods may not go to this address, as a translation key, or null when they may: the one question of every door that takes money.
     *
     * @param list<int|string> $cartGroupIds
     * @param string|null $method how it is to be paid, which says what would be collected at the door
     */
    public function refusalBeforePayment(array $cartGroupIds, ?ShippingAddress $address, ?string $method = null): ?string
    {
        if (!self::isAsked()) {
            return null;
        }

        return $this->decide(cartGroupIds: $cartGroupIds, destination: $address?->country, cityId: $address?->city_id, place: PlaceAsked::of($address), address: $address, method: $method)->reasons[0] ?? null;
    }

    public static function isOn(): bool
    {
        return (bool) config('gcc.shipping.cross_border.enabled');
    }

    /**
     * The decision for these checked cart groups and this destination country.
     *
     * @param list<int|string> $cartGroupIds the cart groups that will become orders
     */
    public function decide(array $cartGroupIds, ?string $destination, ?int $cityId = null, ?PlaceAsked $place = null, ?ShippingAddress $address = null, ?string $method = null): EligibilityDecision
    {
        if (!self::isAsked()) {
            return EligibilityDecision::local();
        }

        $place ??= new PlaceAsked(cityId: $cityId);
        $given = [];
        foreach ($this->whoShips->ask(cartGroupIds: $cartGroupIds, address: $address, method: $method, country: $destination, place: $place) as ['parcel' => $parcel, 'answer' => $answer]) {
            if (!$answer->outcome->canBePromised()) {
                return EligibilityDecision::refused(kind: EligibilityDecision::LOCAL, reasons: [ShippingRefusal::NOBODY_MAY_CARRY_IT]);
            }
            $given = [...$given, ...($answer->isChosen() ? $parcel->productIds() : [])];
        }
        $lines = self::withWhoIsGiven(lines: $this->linesOf($cartGroupIds), productIds: $given);
        $this->nameWhoSupplies($lines);
        $uncovered = $this->roadIsClosed(lines: $lines, destination: $destination) ?? $this->notCovered(lines: $lines, destination: $destination, place: $place);

        if (!self::isOn() || $uncovered !== null) {
            return $uncovered ?? EligibilityDecision::local();
        }

        return $this->refusedForItsTax(
            decision: $this->decideFor(lines: $lines, destination: $destination, cityId: $cityId),
            lines: $lines,
            destination: $destination,
        );
    }

    /**
     * The same decision, with the tax of the route among the reasons where nobody has confirmed it.
     *
     * @param list<object> $lines
     */
    private function refusedForItsTax(EligibilityDecision $decision, array $lines, ?string $destination): EligibilityDecision
    {
        if (CrossBorderTax::mode() !== CrossBorderTax::MODE_STRICT || !$decision->isCrossBorder()) {
            return $decision;
        }

        foreach (collect($lines)->groupBy(static fn (object $line): string => (string) $line->source) as $source => $linesOfOneMarket) {
            $quote = $this->tax->quoteFor(
                source: self::country((string) $source) ?? StorefrontResolver::fromConfig()->defaultCountry(),
                destination: $destination,
                productIds: $linesOfOneMarket->pluck('product_id')->unique()->values()->all(),
            );
            if ($quote !== null && !$quote->confirmed) {
                return EligibilityDecision::refused(kind: $decision->kind, reasons: [...$decision->reasons, ShippingRefusal::TAX_NOT_CONFIRMED]);
            }
        }

        return $decision;
    }

    /**
     * The decision itself, from lines and a destination, whichever of the two entry points read them.
     *
     * @param list<object> $lines
     */
    private function decideFor(array $lines, ?string $destination, ?int $cityId = null): EligibilityDecision
    {
        $to = self::country($destination);

        if ($to === null) {
            return EligibilityDecision::refused(kind: EligibilityDecision::LOCAL, reasons: [ShippingRefusal::DESTINATION_UNKNOWN]);
        }

        if ($lines === []) {
            return EligibilityDecision::local();
        }

        $reasons = [];
        $crossesABorder = false;
        $gate = new RegulatedShippingGate();

        foreach ($lines as $line) {
            $source = self::country($line->source) ?? StorefrontResolver::fromConfig()->defaultCountry();

            if ($source === $to) {
                continue;
            }

            $crossesABorder = true;

            // H1-01, asked FIRST because it is the question before the others: may this storefront sell into that country at all? A
            // product's permission and a carrier's route say nothing about whether the SHOP is allowed to trade there, and a shop selling
            // into a country it holds no registration for is found out by a regulator rather than by a test. It ships closed.
            if (!CrossBorderPolicy::allows($source, $to)) {
                $reasons[] = CrossBorderPolicy::REFUSAL;
            }

            $refusal = ProductDestinationPermission::refusalFor(productId: $line->product_id, source: $source, destination: $to);
            if ($refusal !== null) {
                $reasons[] = $refusal;
            }

            $regulated = $gate->refusalFor(productId: $line->product_id, source: $source, destination: $to);
            if ($regulated !== null) {
                $reasons[] = $regulated;
            }

            // m:688: goods that somebody has to carry across a border need a carrier to be judged; the shop's own delivery stays inside its country.
            if ($line->provider === null && !$line->isGiven && $line->product_type !== 'digital') {
                $reasons[] = ShippingRefusal::NO_CARRIER_CHOSEN;
            }

            if ($line->provider !== null && !$line->isGiven && !$this->carrierGoesThere(line: $line, source: $source, destination: $to)) {
                $reasons[] = ShippingRefusal::NO_CARRIER_SERVES_THIS_ROUTE;
            }

            if (!DeliveryCoverage::isOn() && !$line->isGiven && !$this->cityIsServed(provider: $line->provider, cityId: $cityId)) {
                $reasons[] = ShippingRefusal::NO_CARRIER_SERVES_THIS_CITY;
            }

            // H1-09's own rule, asked before payment: a route whose duty cannot be determined refuses the order and never charges zero.
            // It is a question about the ROUTE and not about the basket's total, which is why it can be asked here at all -- the amount is
            // computed where the order's value is known. Only `strict` refuses; `declare` records the quote and lets the order through.
            if (CustomsDuty::mode() === CustomsDuty::MODE_STRICT && !CustomsDuty::canQuote($source, $to)) {
                $reasons[] = ShippingRefusal::DUTY_NOT_QUOTED;
            }
        }

        $kind = $crossesABorder ? EligibilityDecision::CROSS_BORDER : EligibilityDecision::LOCAL;

        return $reasons === [] ? new EligibilityDecision(kind: $kind, allowed: true) : EligibilityDecision::refused(kind: $kind, reasons: $reasons);
    }

    /** @param list<object> $lines */
    private function nameWhoSupplies(array $lines): void
    {
        $asked = array_filter($lines, static fn (object $line): bool => $line->provider !== null && !$line->isGiven);
        $home = $asked === [] ? '' : StorefrontResolver::fromConfig()->defaultCountry();
        $known = $this->roads->whoSupplies(array_map(static fn (object $line): array => [
            'provider' => (string) $line->provider, 'product' => (int) $line->product_id, 'variant' => (string) ($line->variant ?? ''), 'market' => self::country($line->source) ?? $home,
        ], $asked));
        foreach ($lines as $key => $line) {
            $line->supplied = $known[$key] ?? null;
        }
    }

    /**
     * A road somebody wrote down as closed, or that nobody opened for a further account, whether or not it leaves the country of the shop: the goods of such
     * an account may lie in another one. What nobody wrote about is judged where it always was.
     *
     * @param list<object> $lines
     */
    private function roadIsClosed(array $lines, ?string $destination): ?EligibilityDecision
    {
        $to = self::country($destination);
        foreach ($to === null ? [] : $lines as $line) {
            if ($line->supplied instanceof GoodsOfAnAccount && $this->roads->goesTo($line->supplied, $to) === false) {
                return EligibilityDecision::refused(
                    kind: self::isOn() && $line->supplied->from !== $to ? EligibilityDecision::CROSS_BORDER : EligibilityDecision::LOCAL,
                    reasons: [ShippingRefusal::NO_CARRIER_SERVES_THIS_ROUTE],
                );
            }
        }

        return null;
    }

    private function carrierGoesThere(object $line, string $source, string $destination): bool
    {
        $written = $line->supplied === null ? null : $this->roads->goesTo($line->supplied, $destination);

        return $written ?? ProviderRouteSupport::serves((string) $line->provider, $source, $destination);
    }

    /**
     * Whether the carrier of this line can actually deliver to the destination CITY (H1-05).
     *
     * The dispatcher has always known this -- it holds a shipment with `hold_city_unmapped` when the provider has no approved mapping for
     * the city -- but it knew it after the customer had paid. A city a carrier cannot reach is a fact available at checkout, and refusing
     * there is the difference between a customer choosing another address and a customer waiting for a parcel that was never going to move.
     *
     * It answers "served" wherever it cannot judge, which is the only honest answer in those cases and keeps every shop unchanged: a line
     * with no carrier, an address with no city id -- which is every free-text address until H1-10 gives the other markets structure -- and
     * a shop whose address and mapping tables have not been migrated.
     */
    private function cityIsServed(?string $provider, ?int $cityId): bool
    {
        if ($provider === null || $cityId === null) {
            return true;
        }

        $mappings = app(ProviderCityMappingService::class);

        return !$mappings->available() || $mappings->approvedFor($provider, $cityId) !== null;
    }

    /**
     * What the carriers of these goods answer about the place, whether or not a border lies in between, or null when every one of them goes there.
     *
     * @param list<object> $lines
     * @param bool $beforeSending the carrier's own check before sending holds an unlinked place under the reason its matching screen lists
     */
    private function notCovered(array $lines, ?string $destination, PlaceAsked $place, bool $beforeSending = false): ?EligibilityDecision
    {
        $to = self::country($destination);
        $carried = collect($lines)->filter(static fn (object $line): bool => $line->provider !== null && !$line->isGiven && $line->product_type !== 'digital');
        if (!DeliveryCoverage::isOn() || $carried->isEmpty()) {
            return null;
        }

        $home = StorefrontResolver::fromConfig()->defaultCountry();
        if ($to === null) {
            return EligibilityDecision::refused(kind: EligibilityDecision::LOCAL, reasons: [ShippingRefusal::DESTINATION_UNKNOWN]);
        }

        $reasons = [];
        $others = [];
        $crossesABorder = false;
        foreach ($carried->groupBy(static fn (object $line): string => $line->provider . '|' . (self::country($line->source) ?? $home)) as $key => $parcel) {
            [$carrier, $from] = explode('|', (string) $key);
            $crossesABorder = $crossesABorder || (self::isOn() && $from !== $to);
            $service = $this->coverage->answer(carrier: $carrier, source: $from, destination: $to, place: $place);
            $isHeldByItsCarrier = $beforeSending && $service === PlaceService::NeedsLink && (bool) config("address_coverage.carriers.{$carrier}.holds_unlinked_places");
            $refusals = array_values(array_filter([
                $isHeldByItsCarrier ? null : DeliveryCoverage::refusalOf($service),
                $this->coverage->isTooHeavy(carrier: $carrier, lines: $parcel) ? ShippingRefusal::PARCEL_IS_TOO_HEAVY : null,
            ]));

            if ($refusals !== []) {
                $reasons = [...$reasons, ...$refusals];
                $others = [...$others, ...$this->coverage->othersFor(lines: $parcel, source: $from, destination: $to, place: $place, except: [$carrier])];
            }
        }

        return $reasons === [] ? null : EligibilityDecision::refused(
            kind: $crossesABorder ? EligibilityDecision::CROSS_BORDER : EligibilityDecision::LOCAL,
            reasons: $reasons,
            otherCarriers: array_values(array_unique($others)),
        );
    }

    /**
     * The decision for an ORDER, from the order's own facts: the markets of the products on its lines, and the country of the address it
     * carries.
     *
     * The same question the checkout asked, asked again of what the order actually holds. It is what records the decision on the order, and
     * what the dispatch side asks when it re-checks a shipment that has been waiting: a permission withdrawn, or a carrier that stopped
     * serving a route, must stop a parcel that has not left yet.
     */
    public function decideForOrder(int|string|null $orderId): EligibilityDecision
    {
        if (!self::isAsked() || $orderId === null) {
            return EligibilityDecision::local();
        }

        $lines = self::withWhoIsGiven(lines: $this->orderLinesOf($orderId), productIds: OwnersRules::areOn() ? $this->keptDecisions->productsGiven((int) $orderId) : []);
        $destination = self::destinationOfOrder($orderId);
        $this->nameWhoSupplies($lines);
        $uncovered = $this->roadIsClosed(lines: $lines, destination: $destination)
            ?? $this->notCovered(lines: $lines, destination: $destination, place: PlaceAsked::of(self::addressOfOrder($orderId)), beforeSending: true);

        return match (true) {
            $uncovered !== null => $uncovered,
            !self::isOn() => EligibilityDecision::local(),
            default => $this->decideFor(lines: $lines, destination: $destination, cityId: self::cityOfOrder($orderId)),
        };
    }

    /**
     * The lines of an order: the product, the market it belongs to, and the carrier that would take it. Read from the order's own rows,
     * never from a cart, because a cart is gone by the time a shipment is dispatched.
     *
     * @return list<object>
     */
    private function orderLinesOf(int|string $orderId): array
    {
        if (!Schema::hasTable('order_details')) {
            return [];
        }

        $hasMarket = Schema::hasColumn('products', StorefrontCatalog::COLUMN);
        $hasProvider = Schema::hasColumn('products', 'fulfillment_provider');

        $columns = ['order_details.product_id as product_id'];
        $columns[] = $hasMarket ? 'products.' . StorefrontCatalog::COLUMN . ' as source' : DB::raw('NULL as source');
        $columns[] = $hasProvider ? 'products.fulfillment_provider as provider' : DB::raw('NULL as provider');
        $columns[] = Schema::hasColumn('products', 'product_type') ? 'products.product_type as product_type' : DB::raw('NULL as product_type');
        $columns = [...$columns, ...self::weightColumns(quantity: 'order_details.qty'), ...(DecisionRecords::began() ? ['order_details.variant as variant'] : [])];

        return DB::table('order_details')
            ->join('products', 'products.id', '=', 'order_details.product_id')
            ->where('order_details.order_id', $orderId)
            ->get($columns)
            ->all();
    }

    /**
     * The country an order is going to, for anybody who needs it rather than only for this engine.
     *
     * The dispatcher needs the same answer: it used to ask whether the carrier serves the platform's country to the order's MARKET, which
     * for a cross-border order is the wrong pair -- a Saudi shop's order to Kuwait asked about SA to SA, so a carrier had to declare the
     * market pair as well as the real one to get a parcel moving. One notion of "where is this going", read from the address the order
     * keeps and normalised, is the only way the two can agree.
     */
    public static function deliveryCountryOf(int|string|null $orderId): ?string
    {
        return $orderId === null ? null : self::destinationOfOrder($orderId);
    }

    /** The country the order is going to, out of the address copy the order keeps, which is the address as it was that day. */
    private static function destinationOfOrder(int|string $orderId): ?string
    {
        $address = self::addressOfOrder($orderId);

        return $address === null ? null : self::country($address['country'] ?? null);
    }

    /** The same, for whoever has read the copies of many orders already. */
    public static function countryInCopy(?string $stored): ?string
    {
        $address = json_decode((string) $stored, associative: true);

        return is_array($address) ? self::country($address['country'] ?? null) : null;
    }

    /** The city of that same copy, where it has one. A free-text address has none, and then the carrier's coverage cannot be judged. */
    private static function cityOfOrder(int|string $orderId): ?int
    {
        $cityId = self::addressOfOrder($orderId)['city_id'] ?? null;

        return is_numeric($cityId) && (int) $cityId > 0 ? (int) $cityId : null;
    }

    /** @return array<string, mixed>|null the address as it was on the day the order was placed */
    private static function addressOfOrder(int|string $orderId): ?array
    {
        $stored = DB::table('orders')->where('id', $orderId)->value('shipping_address_data');
        $address = is_string($stored) ? json_decode($stored, associative: true) : null;

        return is_array($address) ? $address : null;
    }

    /**
     * The checked lines of these cart groups: the product, the market it belongs to, and the carrier that would take it.
     *
     * Read through StorefrontCatalog like every other cart read, so a request narrowed to one market sees that market's lines and no
     * others. A shop whose products carry no market yet answers the default market for every line, which is what it is.
     *
     * @param list<int|string> $cartGroupIds
     * @return list<object{product_id: int, source: ?string, provider: ?string}>
     */
    private function linesOf(array $cartGroupIds): array
    {
        if ($cartGroupIds === [] || !Schema::hasTable('carts')) {
            return [];
        }

        $hasMarket = Schema::hasColumn('products', StorefrontCatalog::COLUMN);
        $hasProvider = Schema::hasColumn('products', 'fulfillment_provider');

        $query = DB::table('carts')
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->whereIn('carts.cart_group_id', $cartGroupIds)
            ->where('carts.is_checked', 1);

        $columns = ['carts.product_id as product_id'];
        $columns[] = $hasMarket ? 'products.' . StorefrontCatalog::COLUMN . ' as source' : DB::raw('NULL as source');
        $columns[] = $hasProvider ? 'products.fulfillment_provider as provider' : DB::raw('NULL as provider');
        $columns[] = Schema::hasColumn('products', 'product_type') ? 'products.product_type as product_type' : DB::raw('NULL as product_type');
        $columns = [...$columns, ...self::weightColumns(quantity: 'carts.quantity'), ...(DecisionRecords::began() ? ['carts.variant as variant'] : [])];

        return StorefrontCatalog::restrictJoinedProducts(query: $query)->get($columns)->all();
    }

    /**
     * Marks the lines a company was chosen for by the owner's rules. Its road, its place and its cash were looked at there, so the carrier that is written on
     * the product is not asked about them again. What the border, the product and the law say is asked as ever.
     *
     * @param list<object> $lines
     * @param list<int> $productIds
     * @return list<object>
     */
    private static function withWhoIsGiven(array $lines, array $productIds): array
    {
        foreach ($lines as $line) {
            $line->isGiven = in_array((int) $line->product_id, $productIds, true);
        }

        return $lines;
    }

    /** What each line weighs is read only while it is judged, so a shop that asks nothing reads what it always read. @return list<mixed> */
    private static function weightColumns(string $quantity): array
    {
        return DeliveryCoverage::isOn() && Schema::hasColumn('products', 'weight_grams')
            ? ['products.weight_grams as weight_grams', $quantity . ' as quantity']
            : [];
    }

    private static function country(?string $code): ?string
    {
        // Through the one normaliser, because the values do not agree: a product's market is a code and the address book holds the English
        // NAME. Comparing the two directly made a Riyadh-to-Riyadh order read as crossing a border.
        return DestinationCountryCode::of($code);
    }
}
