<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The right of one admin to use the platform admin API (GCC-20). Created and revoked only on the server; no request can change it.
 */
class PlatformAdminGrant extends Model
{
    /** Read-only monitoring: every read that asks for no level of its own, and the operator's own session. A later level includes it. */
    public const LEVEL_MONITOR = 1;

    /**
     * Daily operations (GCC-20 level 2), **authorised by the owner on 2026-12-20**. The decision and its exact words are in `docs/gcc/DECISIONS.md`;
     * they are not repeated here, because application source is not where a sentence a native reader owns belongs.
     *
     * Six acts are built behind it, and the level is one of the three things each asks for: the routes of `routes/rest_api/platform_admin.php` that
     * carry `platform_admin_level:2` also carry a capability of their own ({@see CAPABILITIES_OF_DAILY_OPERATIONS}), which no grant holds unless it
     * names it, and a second factor proved minutes before. So a grant at this level that names none of them reads what level 1 reads and does nothing.
     * It is written only by `gcc:platform-admin:grant`, and only with `--owner-approval` saying where the owner's approval of it is written.
     *
     * Level 3 (critical actions) is NOT here on purpose. The owner authorised level 2 ALONE, so {@see LEVELS_THAT_MAY_BE_GRANTED} refuses 3 exactly as
     * it refused 2 until that day, and GCC-20 says of level 3: "Do not turn these on in the discovery task."
     */
    public const LEVEL_DAILY_OPERATIONS = 2;

    /**
     * The levels a grant may be written at, in order. A level outside this list is refused by the service, whoever calls it, and no grant row is
     * written -- so widening the API is a change HERE and in nothing else, which is the point of keeping it a list rather than a comparison.
     */
    public const LEVELS_THAT_MAY_BE_GRANTED = [self::LEVEL_MONITOR, self::LEVEL_DAILY_OPERATIONS];

    /**
     * The parts of the API a grant may include, in the order the API reports them. A grant that names none (SQL NULL) has every one of these EXCEPT the ones
     * listed as not given by default: adding a capability to this list would otherwise give it to every such grant, retroactively, the moment the code
     * shipped -- an operator trusted with yesterday's API acquiring tomorrow's without anybody deciding.
     */
    public const CAPABILITIES = [
        'overview', 'markets', 'alerts', 'audit', 'sessions',
        self::CAPABILITY_HEALTH, self::CAPABILITY_REPORTS, self::CAPABILITY_EXPORT,
        self::CAPABILITY_ORDERS, self::CAPABILITY_RETURNS, self::CAPABILITY_PRODUCTS, self::CAPABILITY_INVENTORY,
        self::CAPABILITY_SELLERS, self::CAPABILITY_LOGISTICS, self::CAPABILITY_CONFIGURATION,
        self::CAPABILITY_SUPPORT_ASSIGNMENT, self::CAPABILITY_STOCK_REVIEWS, self::CAPABILITY_ALERT_ACKNOWLEDGEMENT,
        self::CAPABILITY_MARKET_NOTES, self::CAPABILITY_MARKET_SETTINGS, self::CAPABILITY_SELLER_TASK_APPROVALS,
        self::CAPABILITY_MARKET_READINESS,
        ...self::CAPABILITIES_OF_DAILY_MANAGEMENT,
    ];

    /** Operational health: payment attempts that never came back, and integrations that have stopped syncing (L-09). */
    public const CAPABILITY_HEALTH = 'health';

    /** A market's own summary over a window: its orders, its returns and what it sold, by the company that sold it and the currency (L-14). */
    public const CAPABILITY_REPORTS = 'reports';

    /** Taking a market's rows out of the platform as a file (L-14). The only capability behind which a fresh second factor is also asked for. */
    public const CAPABILITY_EXPORT = 'export';

    /**
     * One market's orders as a LIST and not as a count: the first drill-down under a market card (L-13).
     *
     * It is a capability of its own rather than part of `overview`, because the two answer different questions about the same rows. The overview says
     * how many orders a market has in each status, which is a shape; a list names them one by one, which is the row an operator then goes looking
     * for. An operator trusted to read the shape has not thereby been trusted to read the rows.
     */
    public const CAPABILITY_ORDERS = 'orders';

    /**
     * One market's refund requests as a LIST and not as a count: the returns drill-down under a market card (L-13).
     *
     * Apart from `orders` rather than folded into it, because the two name different rows and an operator watching the shelves is not thereby trusted
     * with what customers have sent back. Apart from `reports` too: the report gives the returns of a market as two numbers, and this names them.
     */
    public const CAPABILITY_RETURNS = 'returns';

    /**
     * One market's live products and their stock as a LIST and not as counts: the stock drill-down under a market card (L-13).
     *
     * The overview and the alerts say how many of a market's products are at zero, which is a shape; this names them, which is the catalogue. An
     * operator trusted to see that a market has run out of eleven things has not thereby been trusted to read its catalogue a page at a time.
     */
    public const CAPABILITY_PRODUCTS = 'products';

    /**
     * One market's stock promised to orders and divided between channels, product by product (L-13).
     *
     * Apart from `products`, because the two answer different questions about one shelf: what is ON it, and what has already been promised off it. A
     * market's promises are also the figure that shows which channel is being starved, which is commercial and not operational.
     */
    public const CAPABILITY_INVENTORY = 'inventory';

    /**
     * One market's shops, the catalogue each holds there, and how many people may work in it (L-13).
     *
     * Apart from `products`, because the two name different things about the same rows: one is what the market sells, the other is WHO sells it. A shop
     * is a business the platform has a contract with, and reading the market's vendors a page at a time is how an operator would learn the shape of
     * that side of a market -- which an operator trusted to watch the shelves has not thereby been trusted with.
     */
    public const CAPABILITY_SELLERS = 'sellers';

    /**
     * Whether one market can get a parcel to a customer, and where its stock would ship from (L-13).
     *
     * Its own capability because it is read by a different person: the delivery state of a market is operations, and it names the carriers the
     * platform works with, which is commercial.
     */
    public const CAPABILITY_LOGISTICS = 'logistics';

    /**
     * What one market is CONFIGURED to be: its settings and activation state, its campaigns, its policies, its theme, its support and its
     * integration state (L-13).
     *
     * Apart from every other capability, and the one that would be least obviously harmful to fold into `markets`. It is apart because it answers
     * how a market is SET UP rather than how it is doing, which is the half an operator preparing a launch reads and an operator watching the day's
     * orders has no use for -- and because the integration state says which marketplaces and which books a market is wired to, which is
     * commercially sensitive in a way a count of pending orders is not.
     */
    public const CAPABILITY_CONFIGURATION = 'configuration';

    /**
     * Assigning a support issue of one market to a named employee (GCC-20 level 2, L2-1).
     *
     * The first capability of this API that is not a read, and a key of its own rather than a part of any read, for the reason the list above gives: a
     * grant naming no capability holds every key that is not withheld, so a write folded into a read would be handed to every such grant the moment it
     * shipped. It is also apart from the READ of the support issues, which carries the same key -- an operator who may assign may see what they assign.
     */
    public const CAPABILITY_SUPPORT_ASSIGNMENT = 'support_assignment';






    /**
     * Asking a seller to review the stock of one of their products (GCC-20 level 2, L2-2).
     *
     * A REQUEST and never a write of stock, so it is not folded into `products` or `inventory`: an operator trusted to READ a market's shelves has not
     * thereby been trusted to write to its sellers about them, and the two are different trusts even though the rows are the same rows.
     */
    public const CAPABILITY_STOCK_REVIEWS = 'stock_reviews';

    /**
     * Recording that an operator has SEEN one of a market's alerts (GCC-20 level 2, L2-3).
     *
     * Separate from `alerts`, which is the READ, because the two are different trusts and the difference is the point of the class: an operator put on
     * a rota to watch a market may be exactly the right person to see every alert and the wrong person to put their name against one. It silences
     * nothing either way -- an acknowledged alert keeps its severity and its place in the list -- so this key buys the recording and never a power to
     * decide that an alert does not matter, which is a higher class of decision and is not built.
     */
    public const CAPABILITY_ALERT_ACKNOWLEDGEMENT = 'alert_acknowledgement';

    /**
     * Writing and reading one market's operational log -- the handover note one operator leaves the next (GCC-20 level 2, L2-4).
     *
     * The mildest act of the class: nothing is derived from a note, no gate consults it, no notification is sent for it, and the storefront of the
     * market it names cannot see it. The key is still its own, and still withheld by default, because a log a stranger can write into is not a log.
     */
    public const CAPABILITY_MARKET_NOTES = 'market_notes';

    /**
     * Changing one of a market's OPERATIONAL settings -- the three of
     * {@see \App\Services\PlatformAdmin\PlatformMarketOperationalSettings::SETTINGS} and no other (GCC-20 level 2, L2-5).
     *
     * Separate from `configuration`, which READS a market's setup: being shown how a market is configured is not being trusted to change part of it.
     * None of the three moves money, opens or closes a market, publishes legal text or alters tax -- which is the whole reason the act is of this
     * class, and why the capability's scope is a named list rather than a clause.
     */
    public const CAPABILITY_MARKET_SETTINGS = 'market_settings';

    /**
     * Deciding whether one shop's own DELEGATED tasks may be carried out by its team, in one market
     * ({@see \App\Services\PlatformAdmin\PlatformSellerTaskApprovals::TASKS} and no other) (GCC-20 level 2, L2-6).
     *
     * **The key buys a requirement and never a grant**, which is why it is of this class. A decision here cannot give a member of a shop's team
     * anything their own role does not already list: an approval lets a permission the shop's OWNER delegated go on applying, and withholding one, or
     * never taking a decision at all, only narrows. Separate from `sellers`, which READS a market's shops: being shown which shops sell in a market is
     * not being trusted to decide what their teams may do in it.
     */
    public const CAPABILITY_SELLER_TASK_APPROVALS = 'seller_task_approvals';

    /** Reading the platform's own products of one market, with what may be edited of them. Apart from `products`, which COUNTS and lists every seller's too. (F-036) */
    public const CAPABILITY_OWN_PRODUCTS = 'own_products';

    /** Adding a product of the platform's own as a draft: hidden, without a price and without stock. (F-036) */
    public const CAPABILITY_PRODUCT_DRAFTS = 'product_drafts';

    /** Rewriting the name and the description of one of the platform's own products, one language at a time. (F-036) */
    public const CAPABILITY_PRODUCT_WORDS = 'product_words';

    /** Putting a picture on one of the platform's own products. No picture is removed with it. (F-036) */
    public const CAPABILITY_PRODUCT_PICTURES = 'product_pictures';

    /** Showing one of the platform's own products to customers, or hiding it. What has no price is not shown. (F-036) */
    public const CAPABILITY_PRODUCT_VISIBILITY = 'product_visibility';

    /** Moving an order one step forward in its handling, up to sent out. Delivering, cancelling, returning and failing one settle money and are not here. (F-036) */
    public const CAPABILITY_ORDER_STEPS = 'order_steps';

    /** Closing a support issue or opening it again. Apart from assigning one: who takes the work and whether it is finished are two decisions. (F-036) */
    public const CAPABILITY_SUPPORT_STATUS = 'support_status';

    /** Reading the banners of one market. (F-036) */
    public const CAPABILITY_BANNERS = 'banners';

    /** Adding a banner to one market, not shown to anybody. (F-036) */
    public const CAPABILITY_BANNER_DRAFTS = 'banner_drafts';

    /** Rewriting the words of a banner that runs in no market but the operator's own. (F-036) */
    public const CAPABILITY_BANNER_WORDS = 'banner_words';

    /** Putting a new picture on a banner that runs in no market but the operator's own. (F-036) */
    public const CAPABILITY_BANNER_PICTURES = 'banner_pictures';

    /** Showing a banner or hiding it, through the panel's own switch. (F-036) */
    public const CAPABILITY_BANNER_VISIBILITY = 'banner_visibility';

    /** Preparing a coupon that is switched off. Switching one on is `coupon_switch`. (F-036) */
    public const CAPABILITY_COUPON_DRAFTS = 'coupon_drafts';

    /** Preparing a campaign as a draft. Nothing in this API schedules or starts one. (F-036) */
    public const CAPABILITY_CAMPAIGN_DRAFTS = 'campaign_drafts';

    /** Reading the theme of a market: what customers see, its versions, its draft and a preview of it. (F-037) */
    public const CAPABILITY_THEMES = 'themes';

    /** Starting a draft of a market's theme, and going one step back or forward in it. (F-037) */
    public const CAPABILITY_THEME_DRAFTS = 'theme_drafts';

    /** Starting the first draft of a market that has no theme of its own, from a ready-made theme or from the theme of another market of the operator. (F-037) */
    public const CAPABILITY_THEME_STARTS = 'theme_starts';

    /** Adding a ready-made section to a page of a draft. (F-037) */
    public const CAPABILITY_THEME_ADDITIONS = 'theme_additions';

    /** Changing the words, the pictures and the links of a section in a draft. (F-037) */
    public const CAPABILITY_THEME_WORDS = 'theme_words';

    /** Ordering the sections of a page in a draft, and showing or hiding them. (F-037) */
    public const CAPABILITY_THEME_ARRANGEMENT = 'theme_arrangement';

    /** Changing the colours, the glass and the motion of a draft, within the settings the server offers. (F-037) */
    public const CAPABILITY_THEME_LOOK = 'theme_look';

    /** Changing how one of the platform's own products is filed: its code, its category, its unit and the least a customer may order. (F-048) */
    public const CAPABILITY_PRODUCT_DETAILS = 'product_details';

    /** Reading what one of the platform's own products costs and how many of it there are. Apart from `own_products`, which says neither. (F-048) */
    public const CAPABILITY_PRODUCT_FIGURES = 'product_figures';

    /** Setting the price and the discount of one of the platform's own products. An order that was placed keeps its price. (F-048) */
    public const CAPABILITY_PRODUCT_PRICES = 'product_prices';

    /** Setting the stock of one of the platform's own products, through the inventory ledger and never below what is held. (F-048) */
    public const CAPABILITY_PRODUCT_STOCK = 'product_stock';

    /** Reading the offers of one market. (F-048) */
    public const CAPABILITY_OFFERS = 'offers';

    /** Preparing an offer that is switched off. (F-048) */
    public const CAPABILITY_OFFER_DRAFTS = 'offer_drafts';

    /** Changing the words, the days and the picture of an offer that runs in no market but the operator's own. (F-048) */
    public const CAPABILITY_OFFER_CHANGES = 'offer_changes';

    /** Putting products in such an offer, and taking them out. (F-048) */
    public const CAPABILITY_OFFER_PRODUCTS = 'offer_products';

    /** Switching such an offer on or off. (F-048) */
    public const CAPABILITY_OFFER_SWITCH = 'offer_switch';

    /** Reading the platform's coupons of one market, with what each gives. (F-048) */
    public const CAPABILITY_COUPONS = 'coupons';

    /** Changing what a coupon gives, and when. (F-048) */
    public const CAPABILITY_COUPON_CHANGES = 'coupon_changes';

    /** Switching a coupon on or off. (F-048) */
    public const CAPABILITY_COUPON_SWITCH = 'coupon_switch';

    /** Reading the sets of products a section of a theme can be filled from. (F-048) */
    public const CAPABILITY_PRODUCT_SETS = 'product_sets';

    /** Preparing a set of products that is switched off. A set is of every market, so its writers see every market. (F-048) */
    public const CAPABILITY_PRODUCT_SET_DRAFTS = 'product_set_drafts';

    /** Changing the rules of a set of products. (F-048) */
    public const CAPABILITY_PRODUCT_SET_CHANGES = 'product_set_changes';

    /** Switching a set of products on or off. (F-048) */
    public const CAPABILITY_PRODUCT_SET_SWITCH = 'product_set_switch';

    /** Keeping a draft of a market's theme as a version under a name. (F-048) */
    public const CAPABILITY_THEME_VERSIONS = 'theme_versions';

    /** Publishing the draft of a market's theme: what its customers see changes with it. (F-048) */
    public const CAPABILITY_THEME_PUBLICATION = 'theme_publication';

    /** Bringing an earlier version of a market's theme back, as a new draft. (F-048) */
    public const CAPABILITY_THEME_RESTORATION = 'theme_restoration';

    /** Mark an order delivered, with the panel's own action. Its money must have been confirmed before, unless it is paid at the door (SEL-04, 2026-12-31). */
    public const CAPABILITY_ORDER_DELIVERY = 'order_delivery';

    /** Cancel an order, with the panel's own action and what it gives back. */
    public const CAPABILITY_ORDER_CANCELLATION = 'order_cancellation';

    /** Say which rider of the market carries an order. */
    public const CAPABILITY_RIDER_APPOINTMENT = 'rider_appointment';

    /** Read what a customer wrote about a transfer, and say that the money came or did not. */
    public const CAPABILITY_OFFLINE_PAYMENTS = 'offline_payments';

    /** Read what a customer wrote to the help desk, and answer it. */
    public const CAPABILITY_CUSTOMER_ANSWERS = 'customer_answers';

    /** What still stands between a market and being sold in, read from the same checks that open one. A read, and it opens nothing (F-036). */
    public const CAPABILITY_MARKET_READINESS = 'market_readiness';

    /**
     * The keys of the daily management the owner asked for on 2026-12-25 (F-036, F-037) and on 2026-12-26 (F-048), one for each act.
     * They are of the class of daily operations like the six before them, and are held by no grant that does not name them.
     */
    public const CAPABILITIES_OF_DAILY_MANAGEMENT = [
        self::CAPABILITY_OWN_PRODUCTS,
        self::CAPABILITY_PRODUCT_DRAFTS,
        self::CAPABILITY_PRODUCT_WORDS,
        self::CAPABILITY_PRODUCT_PICTURES,
        self::CAPABILITY_PRODUCT_VISIBILITY,
        self::CAPABILITY_ORDER_STEPS,
        self::CAPABILITY_SUPPORT_STATUS,
        self::CAPABILITY_BANNERS,
        self::CAPABILITY_BANNER_DRAFTS,
        self::CAPABILITY_BANNER_WORDS,
        self::CAPABILITY_BANNER_PICTURES,
        self::CAPABILITY_BANNER_VISIBILITY,
        self::CAPABILITY_COUPON_DRAFTS,
        self::CAPABILITY_CAMPAIGN_DRAFTS,
        self::CAPABILITY_THEMES,
        self::CAPABILITY_THEME_DRAFTS,
        self::CAPABILITY_THEME_STARTS,
        self::CAPABILITY_THEME_ADDITIONS,
        self::CAPABILITY_THEME_WORDS,
        self::CAPABILITY_THEME_ARRANGEMENT,
        self::CAPABILITY_THEME_LOOK,
        self::CAPABILITY_PRODUCT_DETAILS,
        self::CAPABILITY_PRODUCT_FIGURES,
        self::CAPABILITY_PRODUCT_PRICES,
        self::CAPABILITY_PRODUCT_STOCK,
        self::CAPABILITY_OFFERS,
        self::CAPABILITY_OFFER_DRAFTS,
        self::CAPABILITY_OFFER_CHANGES,
        self::CAPABILITY_OFFER_PRODUCTS,
        self::CAPABILITY_OFFER_SWITCH,
        self::CAPABILITY_COUPONS,
        self::CAPABILITY_COUPON_CHANGES,
        self::CAPABILITY_COUPON_SWITCH,
        self::CAPABILITY_PRODUCT_SETS,
        self::CAPABILITY_PRODUCT_SET_DRAFTS,
        self::CAPABILITY_PRODUCT_SET_CHANGES,
        self::CAPABILITY_PRODUCT_SET_SWITCH,
        self::CAPABILITY_THEME_VERSIONS,
        self::CAPABILITY_THEME_PUBLICATION,
        self::CAPABILITY_THEME_RESTORATION,
        ...self::CAPABILITIES_THAT_SETTLE,
        ...self::CAPABILITIES_OF_THE_EXPENSES,
    ];

    /** The running costs of the shop: read them and their papers, write one down, decide on one, and write a payment down. Each waits besides for the switches of the expenses. */
    public const CAPABILITY_EXPENSES = 'expenses';

    public const CAPABILITY_EXPENSE_ENTRY = 'expense_entry';

    public const CAPABILITY_EXPENSE_APPROVAL = 'expense_approval';

    public const CAPABILITY_EXPENSE_PAYMENTS = 'expense_payments';

    public const CAPABILITIES_OF_THE_EXPENSES = [
        self::CAPABILITY_EXPENSES,
        self::CAPABILITY_EXPENSE_ENTRY,
        self::CAPABILITY_EXPENSE_APPROVAL,
        self::CAPABILITY_EXPENSE_PAYMENTS,
    ];

    /**
     * The five acts the owner allowed from the phone after the daily management: each settles something or speaks to a customer, and each is a permission of its own. They are
     * held by no grant that does not name them, like everything else of this class.
     */
    public const CAPABILITIES_THAT_SETTLE = [
        self::CAPABILITY_ORDER_DELIVERY,
        self::CAPABILITY_ORDER_CANCELLATION,
        self::CAPABILITY_RIDER_APPOINTMENT,
        self::CAPABILITY_OFFLINE_PAYMENTS,
        self::CAPABILITY_CUSTOMER_ANSWERS,
    ];

    /**
     * The capabilities that are an ACT of daily operations rather than a read (GCC-20 level 2), in the order of {@see CAPABILITIES}.
     *
     * A list and not a naming convention, because the property worth having is checkable: every key here is in {@see NOT_GIVEN_BY_DEFAULT}, and every
     * route that carries one also carries `platform_admin_level:2`. A key added to this list and to nothing else fails those tests, which is how an
     * action cannot be shipped as though it were a read.
     *
     * **It grows one action at a time, and a key is added in the change that GATES something with it.** The six actions the owner authorised on
     * 2026-12-20 have the first six keys, and the daily management he asked for on 2026-12-25 has the rest. The rule stands for the next: a capability that gates no
     * route is a grant nobody can use for anything, which is dead code of the worst kind -- it reads as a power that exists. `CapabilitiesTest` fails
     * on any key that gates nothing, which is what keeps that true.
     */
    public const CAPABILITIES_OF_DAILY_OPERATIONS = [
        self::CAPABILITY_SUPPORT_ASSIGNMENT,
        self::CAPABILITY_STOCK_REVIEWS,
        self::CAPABILITY_ALERT_ACKNOWLEDGEMENT,
        self::CAPABILITY_MARKET_NOTES,
        self::CAPABILITY_MARKET_SETTINGS,
        self::CAPABILITY_SELLER_TASK_APPROVALS,
        ...self::CAPABILITIES_OF_DAILY_MANAGEMENT,
    ];

    /**
     * Capabilities a grant has only when it NAMES them.
     *
     * The rule for everything above is that naming none means all, which is right for a list that was fixed when the first grant was made and wrong for a
     * list that grows. A capability added later goes in here, so that an existing grant keeps exactly what it was given and an operator who should have
     * the new part is given it on purpose. Health was the first: it reads payment and integration failures, and whether a particular operator should see
     * those is a decision, not an inheritance. Reports and exports are here for a stronger reason -- an export takes a market's rows OFF the platform,
     * and nobody should acquire that because a release shipped.
     */
    public const NOT_GIVEN_BY_DEFAULT = [
        self::CAPABILITY_HEALTH, self::CAPABILITY_REPORTS, self::CAPABILITY_EXPORT,
        self::CAPABILITY_ORDERS, self::CAPABILITY_RETURNS, self::CAPABILITY_PRODUCTS, self::CAPABILITY_INVENTORY,
        self::CAPABILITY_SELLERS, self::CAPABILITY_LOGISTICS, self::CAPABILITY_CONFIGURATION,
        self::CAPABILITY_MARKET_READINESS,
        ...self::CAPABILITIES_OF_DAILY_OPERATIONS,
    ];

    protected $fillable = ['admin_id', 'admin_fingerprint', 'level', 'countries', 'capabilities', 'granted_by', 'granted_at', 'revoked_at', 'expires_at'];

    protected $casts = [
        'admin_id' => 'integer',
        'level' => 'integer',
        'granted_by' => 'integer',
        'countries' => 'array',
        'capabilities' => 'array',
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * What a grant remembers of the admin row it was made for: the id and the moment the row was created, hashed. The id alone would let a row
     * that comes to carry it later inherit the grant (a deleted admin whose id is reused, a restored dump); the creation time of a row does not
     * change when the admin edits it. A row without a creation time is told apart by its id alone. The admin must have been read with `created_at`.
     */
    public static function fingerprintOf(Admin $admin): string
    {
        return hash('sha256', $admin->getKey() . '|' . $admin->getRawOriginal('created_at'));
    }

    /** Whether this grant was made for exactly this admin row: a different row that merely has the same id is not the admin it was made for. */
    public function isMadeFor(Admin $admin): bool
    {
        return hash_equals((string) $this->admin_fingerprint, self::fingerprintOf(admin: $admin));
    }

    /** A grant is active until it is revoked, at a level that exists, and until the moment it ends. */
    public function isActive(): bool
    {
        return !$this->isWithdrawn() && !$this->hasExpired();
    }

    /** Whether the operator ended it (revoked it), or it is at a level that does not exist. */
    public function isWithdrawn(): bool
    {
        return $this->revoked_at !== null || $this->level < self::LEVEL_MONITOR;
    }

    /** Whether the moment it was to end has come: at that very moment it is over. A grant with no end has not. */
    public function hasExpired(): bool
    {
        return $this->expires_at !== null && !$this->expires_at->isFuture();
    }

    /**
     * The parts of the API this grant includes, in the order of CAPABILITIES. Only a column that is SQL NULL means every one: a value that cannot be read as a
     * list of capability names (a hand edit, damaged JSON) includes none instead of all, and a name that is not a capability is ignored.
     *
     * @return list<string>
     */
    public function capabilityList(): array
    {
        $stored = $this->getAttributes()['capabilities'] ?? null;

        if ($stored === null) {
            return array_values(array_diff(self::CAPABILITIES, self::NOT_GIVEN_BY_DEFAULT));
        }

        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;

        if (!is_array($decoded) || !array_is_list($decoded)) {
            return [];
        }

        return array_values(array_intersect(self::CAPABILITIES, array_filter($decoded, is_string(...))));
    }

    public function allows(string $capability): bool
    {
        return in_array($capability, $this->capabilityList(), true);
    }

    /**
     * The markets this grant is limited to, or null for every market. Only a column that is SQL NULL means every market: a value that cannot
     * be read as a list of country codes (a hand edit, a damaged JSON text) grants no market at all instead of all of them.
     *
     * @return list<string>|null
     */
    public function countryList(): ?array
    {
        $stored = $this->getAttributes()['countries'] ?? null;

        if ($stored === null) {
            return null;
        }

        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;

        if (!is_array($decoded) || !array_is_list($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, is_string(...)));
    }
}
