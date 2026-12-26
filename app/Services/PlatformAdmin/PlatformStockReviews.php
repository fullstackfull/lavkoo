<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminApiException;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asking a seller to review the stock of one of their products, and reading the asks of one market (GCC-20 level 2, L2-2).
 *
 * **It is a request and it writes no stock.** Not `products.current_stock`, not a variation, not a hold, not a pool -- the service touches one table of
 * its own and nothing else, and `DailyOperationsStockReviewsTest` holds the whole catalogue byte for byte across an ask. What the shelf says stays the
 * seller's answer, which is the sentence the candidate list's row is built on.
 *
 * The rules it refuses by:
 *
 *  - **The product must be a SELLER'S.** An in-house product has no seller to ask, so the ask is refused rather than filed against nobody. The
 *    platform's own stock is an operator's to correct in the panel, which is a different act in a different place.
 *  - **The seller must still be a shop.** A pending, a deleted or a missing seller cannot be asked, and the refusal says so without saying which:
 *    whether a particular shop is pending is not a thing a phone should be able to enumerate.
 *  - **The market is the PRODUCT'S**, checked against the markets the principal may see, and never taken from the request. A product that records no
 *    market is the default market's, the rule every market-bearing table of this platform follows.
 *  - **One open ask per product, whoever asks.** That is this action's rate limit, and it is stricter than a count per hour: a seller is asked once
 *    about a product and asked again only once somebody has closed the first ask. It needs no clock and no cache, so it cannot be released by
 *    emptying one.
 */
final class PlatformStockReviews
{
    public const TABLE = 'platform_stock_reviews';

    /** The longest note an operator may attach, which is {@see PlatformAdminBody}'s own limit: a note is a line, not a document. */
    public const NOTE_LIMIT = PlatformAdminBody::TEXT_LIMIT;

    /** The column of `products` that names the company selling it, which not every installation has yet. */
    private const PRODUCT_COMPANY = 'legal_entity_id';

    /** @var bool|null whether the table exists at all, asked once per process */
    private static ?bool $ready = null;

    /** @var bool|null whether a product records the company that sells it on this installation, asked once per process */
    private static ?bool $productsNameTheirCompany = null;

    public function __construct(private readonly PlatformMarkets $markets)
    {
    }

    public function isReady(): bool
    {
        return self::$ready ??= Schema::hasTable(self::TABLE);
    }

    /** Forgets what was read about the table, for a test that migrates it mid-run. */
    public static function forgetTheSchema(): void
    {
        self::$ready = null;
        self::$productsNameTheirCompany = null;
    }

    /**
     * Whether a product records the company that sells it on this installation.
     *
     * Asked rather than assumed, because `products.legal_entity_id` comes from a migration of its own and a host may be serving before it has run. An
     * ask made there records no company, which is the honest answer and not a guess: the alternative is a 500 on a column that is not there.
     */
    private function productsNameTheirCompany(): bool
    {
        return self::$productsNameTheirCompany ??= Schema::hasColumn('products', self::PRODUCT_COMPANY);
    }

    /**
     * The asks of one market, newest first, open ones before closed ones.
     *
     * @return array{reviews: list<array<string, mixed>>, total: int}
     */
    public function ofMarket(string $market, int $offset, int $limit): array
    {
        $total = DB::table(self::TABLE)->where(StorefrontMarketRows::COLUMN, $market)->count();
        $reviews = DB::table(self::TABLE)
            ->where(StorefrontMarketRows::COLUMN, $market)
            ->orderByRaw('CASE WHEN closed_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => $this->shaped(row: $row))
            ->all();

        return ['reviews' => $reviews, 'total' => $total];
    }

    /**
     * Asks the seller of one product to review its stock.
     *
     * @return array{id: int, product_id: int, seller_id: int, market: string, legal_entity_id: ?int}
     *
     * @throws PlatformAdminApiException
     */
    public function ask(PlatformAdminPrincipal $principal, int $productId, ?string $note): array
    {
        $columns = ['id', 'added_by', 'user_id', StorefrontMarketRows::COLUMN];
        if ($this->productsNameTheirCompany()) {
            $columns[] = self::PRODUCT_COMPANY;
        }

        $product = DB::table('products')->where('id', $productId)->first($columns);

        if ($product === null) {
            throw PlatformAdminApiException::productNotFound();
        }

        $market = $this->marketOf(recorded: $product->{StorefrontMarketRows::COLUMN} ?? null);

        if ($market === null || !$principal->canSee(market: $market)) {
            throw PlatformAdminApiException::marketNotAllowed();
        }

        $sellerId = $this->sellerOf(product: $product);
        $company = $this->productsNameTheirCompany() && $product->{self::PRODUCT_COMPANY} !== null
            ? (int) $product->{self::PRODUCT_COMPANY}
            : null;

        if (DB::table(self::TABLE)->where('product_id', $productId)->whereNull('closed_at')->exists()) {
            throw PlatformAdminApiException::stockReviewAlreadyOpen();
        }

        $id = (int) DB::table(self::TABLE)->insertGetId([
            'product_id' => $productId,
            'seller_id' => $sellerId,
            StorefrontMarketRows::COLUMN => $market,
            'legal_entity_id' => $company,
            'requested_by' => $principal->adminId(),
            'requested_at' => now(),
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'id' => $id,
            'product_id' => $productId,
            'seller_id' => $sellerId,
            'market' => $market,
            'legal_entity_id' => $company,
        ];
    }

    /** The shop counted the product it was asked about: that is the answer, and the product may be asked about again. */
    public function answeredBy(int $productId, int $sellerId): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        DB::table(self::TABLE)
            ->where(['product_id' => $productId, 'seller_id' => $sellerId])
            ->whereNull('closed_at')
            ->update(['closed_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The seller the ask is for: a product of a shop, whose shop is still a shop.
     *
     * @throws PlatformAdminApiException
     */
    private function sellerOf(object $product): int
    {
        if ((string) $product->added_by !== 'seller' || $product->user_id === null) {
            throw PlatformAdminApiException::productHasNoSeller();
        }

        $sellerId = (int) $product->user_id;
        $isAShop = DB::table('sellers')
            ->where('id', $sellerId)
            ->where('status', 'approved')
            ->whereNull('deleted_at')
            ->exists();

        if (!$isAShop) {
            throw PlatformAdminApiException::productHasNoSeller();
        }

        return $sellerId;
    }

    /** The market a recorded value means: its own, or the default storefront's when the row carries none. Null when the value names no configured market. */
    private function marketOf(mixed $recorded): ?string
    {
        $code = is_string($recorded) && trim($recorded) !== '' ? strtoupper(trim($recorded)) : $this->markets->defaultCountry();

        return in_array($code, $this->markets->codes(), true) ? $code : null;
    }

    /** @return array<string, mixed> */
    private function shaped(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'product_id' => (int) $row->product_id,
            'seller_id' => (int) $row->seller_id,
            'market' => (string) $row->{StorefrontMarketRows::COLUMN},
            'legal_entity_id' => $row->legal_entity_id === null ? null : (int) $row->legal_entity_id,
            'requested_by' => (int) $row->requested_by,
            'requested_at' => $this->moment(stored: $row->requested_at),
            'note' => $row->note === null ? null : (string) $row->note,
            'open' => $row->closed_at === null,
            'closed_at' => $this->moment(stored: $row->closed_at),
        ];
    }

    private function moment(mixed $stored): ?string
    {
        return $stored === null ? null : PlatformAdminPresenter::timestamp(moment: Carbon::parse(time: $stored));
    }
}
