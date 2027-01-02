<?php

namespace App\Services\Checkout;

use App\Services\SalesChannels\Dispatch\ChannelOrderMarket;
use App\Services\Storefront\OrderStorefrontSnapshot;

/**
 * Every path in this application that writes an `orders` row, and what each one does about the market it sold in (D1-01).
 *
 * The criterion this answers asks every order creator OUTSIDE the storefront -- the three tills, the marketplace dispatcher, an auction
 * claim -- to record its market or to be exempt on the record. Each of them records it: a till reads it off the goods on the counter, and
 * the marketplace dispatcher off the channel account the order was sold through.
 * The point of writing them down here rather than in a document is that a register nobody can check drifts: a sixth order creator added
 * next month would simply not be in anybody's list, and the first anyone would know of it is a market's orders coming out blank.
 * `OrderCreatorsAreAccountedForTest` reads this register against the repository itself, so a new creator, or a stamp quietly dropped from
 * a path that claims to make one, fails a named test.
 *
 * This class DECIDES NOTHING AND IS CALLED BY NOTHING AT RUNTIME. It is a record of decisions already taken in the code it names. Reading
 * it is how the next person finds out what a path does about its market and about the sale rule, without reading five controllers.
 */
final class OrderCreatorRegister
{
    /** The writer every order creator records its market through, named once so the guard and the register cannot disagree. */
    public const RECORDER = OrderStorefrontSnapshot::class . '::record';

    /** The reader a marketplace order's market comes from: no cart and no customer of ours knows it, only the account it was sold through. */
    public const ACCOUNT_RECORDER = ChannelOrderMarket::class . '::columnsOf';

    /** Where {@see self::ACCOUNT_RECORDER} is switched on. While it is off, which is how it ships, a marketplace order records no market. */
    public const ACCOUNT_RECORDER_SWITCH = 'gcc.sales_channels.dispatch.stamp_market';

    /** The rule a creator asks before it makes a NEW sale, named once for the same reason. */
    public const SALE_RULE = PointOfSaleSaleRule::class . '::marketThatMayNotSell';

    /** The middleware alias the customer-facing routes carry, which is the sale gate for everything served from a storefront. */
    public const ROUTE_GATE = 'storefront.sellable';

    public const ASKS_THE_SALE_RULE = 'asks_the_sale_rule';

    public const BEHIND_THE_ROUTE_GATE = 'behind_the_route_gate';

    public const NOT_A_NEW_SALE = 'not_a_new_sale';

    public const RECORDS_ITS_MARKET = 'records_its_market';

    public const RECORDS_THE_MARKET_OF_ITS_ACCOUNT = 'records_the_market_of_its_account';

    /**
     * Where an `orders` row is written, keyed by the file that writes it.
     *
     * `records_its_market` means that file calls {@see OrderStorefrontSnapshot::record()} for the order it has just written, which is
     * silent while markets are off and so changes nothing for a Saudi installation. `records_the_market_of_its_account` means it writes
     * what {@see ChannelOrderMarket} reads off the channel account, behind {@see self::ACCOUNT_RECORDER_SWITCH}, and the reason says why
     * the goods are not the ones asked.
     *
     * Each entry also says what it does about the SALE RULE (D1-16, owner decision I2-09): `behind_the_route_gate` for a creator whose
     * routes carry `storefront.sellable`, `asks_the_sale_rule` for a till, which is served from no storefront and so has no bound market
     * to gate and asks {@see PointOfSaleSaleRule} of the goods on the counter instead, and `not_a_new_sale` for a creator that takes in an
     * order somebody else has already sold, whose reason says what a stop of its market does to it.
     *
     * @var array<string, array{state: string, what: string, sale_rule: string, reason?: string, decision?: string, sale_rule_reason?: string}>
     */
    public const CREATORS = [
        'app/Utils/OrderManager.php' => [
            'state' => self::RECORDS_ITS_MARKET,
            'sale_rule' => self::BEHIND_THE_ROUTE_GATE,
            'what' => 'The customer checkout: the website, REST v1 and v2, and the settlement hook of a paid gateway payment. One order '
                . 'per vendor group, each stamped from its own lines after they are saved.',
        ],
        'app/Services/Pos/TillSaleWriter.php' => [
            'state' => self::RECORDS_ITS_MARKET,
            'sale_rule' => self::ASKS_THE_SALE_RULE,
            'what' => "Both panel tills, the administrator's and the vendor panel's: each posts to its own route and the two differ only "
                . 'in the guard the cashier is signed in under, so one file writes the sale for both and this is one entry rather than '
                . 'two.',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => [
            'state' => self::RECORDS_ITS_MARKET,
            'sale_rule' => self::ASKS_THE_SALE_RULE,
            'what' => "The seller app's till, which stamps the order and then its money rows.",
        ],
        'app/Services/SalesChannels/Dispatch/ChannelOrderMaterializer.php' => [
            'state' => self::RECORDS_THE_MARKET_OF_ITS_ACCOUNT,
            'sale_rule' => self::NOT_A_NEW_SALE,
            'sale_rule_reason' => 'It takes in an order a marketplace has already sold, so there is no sale here for the storefront\'s own '
                . 'gate to refuse (M2-06). What a stop of its market does to it depends on when its buyer ordered (I2-09). One placed '
                . 'BEFORE the stop is an obligation and is processed to the end. One placed AFTER it is neither shipped nor refused by '
                . 'itself but held for a person, behind gcc.sales_channels.dispatch.an_order_placed_after_the_stop, which ships off: until '
                . 'then it is dispatched like any other. Such orders do arrive, because a listing that is already on a marketplace stays on '
                . 'sale there when its market stops, until somebody withdraws it or sets it to zero at that marketplace.',
            'what' => 'Marketplace dispatch: an order claimed from an external sales channel and materialised here.',
            'reason' => 'It has no cart, no customer and no storefront request of ours, so the one thing on it that knows a market is the '
                . 'channel ACCOUNT it was sold through. The order is written into the market that account sells in, with the company '
                . 'registered there and in that market\'s own money, and the goods are asked to agree with it rather than to decide it. One '
                . 'that could not carry all three truthfully is refused before anything about its buyer is read. All of it is behind '
                . 'gcc.sales_channels.dispatch.stamp_market, which ships off: until then such an order records nothing and is read as the '
                . 'default market\'s, as it always was.',
            'decision' => 'A1-13: a marketplace order carries the market, the selling company and the money of its channel account. The '
                . 'tills half of D1-01 was settled by the owner as I2-09.',
        ],
        'app/Services/Refund/ExchangeOfAReturn.php' => [
            'state' => self::RECORDS_ITS_MARKET,
            'sale_rule' => self::NOT_A_NEW_SALE,
            'sale_rule_reason' => 'The customer paid for the article they gave back, and the one sent in its place costs nothing and moves '
                . 'no money. It is what is owed on a sale that was already made, so a stop of its market does not hold it.',
            'what' => 'The other article of an exchange: an order of its own that costs nothing, written when the returned one is received.',
            'decision' => 'The owner, 2026-12-31: the other article of an exchange is sent while the sale in its market is stopped.',
        ],
        'app/Services/Odoo/StockAndOrders/Orders/MakesOrdersOfOdoo.php' => [
            'state' => self::RECORDS_ITS_MARKET,
            'sale_rule' => self::NOT_A_NEW_SALE,
            'sale_rule_reason' => 'Odoo has confirmed the sale already: somebody sold the goods there, and the shop only writes down what it has to send. '
                . 'A stop of its market holds no sale that was made.',
            'what' => 'The orders that are made in Odoo and sent by the shop. Off until a person switches the stream on for a connection.',
        ],
    ];

    /** @return array<string, array<string, string>> */
    public static function thatRecordTheirMarket(): array
    {
        return array_filter(self::CREATORS, static fn (array $creator): bool => $creator['state'] === self::RECORDS_ITS_MARKET);
    }

    /** @return array<string, array<string, string>> the creators that read their market off the channel account the order was sold through */
    public static function thatRecordTheMarketOfTheirAccount(): array
    {
        return array_filter(self::CREATORS, static fn (array $creator): bool => $creator['state'] === self::RECORDS_THE_MARKET_OF_ITS_ACCOUNT);
    }

    /** @return array<string, array<string, string>> the creators that ask the point-of-sale rule, because no storefront is serving them */
    public static function thatAskTheSaleRule(): array
    {
        return array_filter(self::CREATORS, static fn (array $creator): bool => $creator['sale_rule'] === self::ASKS_THE_SALE_RULE);
    }
}
