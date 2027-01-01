<?php

namespace App\Services\Storefront;

use App\Models\Product;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Support\AnalyticsPolicy;
use App\Services\Markets\DayOfTheMarket;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What a product page says above the fold: how many people are looking at this product, the short pitch under the title, and how much the discount saves.
 *
 * How many look is what the shop counted of its own visits, or it is not said: nothing is made up, and a visitor who did not let themselves be measured is missing
 * from the number.
 */
class ProductPageSignalsService
{
    /** Whoever opened the product within these minutes is looking at it now. */
    public const MINUTES_LOOKED_BACK = 15;

    /** Fewer than these are not said: one or two people are somebody. */
    public const FEWEST_SAID = 3;

    private const SECONDS_A_COUNT_STANDS = 60;

    public function __construct(private readonly AnalyticsPolicy $visits)
    {
    }

    public function isLiveViewersEnabled(): bool
    {
        return (bool) getWebConfig(name: 'product_live_viewers_status');
    }

    /**
     * How many different visitors opened this product in the last minutes, or null where there is nothing true to say: the line is off, the product cannot be
     * bought, nobody is measured, or so few looked that a number would say who.
     */
    public function liveViewers(Product $product): ?int
    {
        if (!$this->isLiveViewersEnabled() || !$this->visits->enabled() || ($product->product_type === 'physical' && $product->current_stock <= 0)) {
            return null;
        }

        $viewers = Cache::remember("people_looking_at_product_{$product->id}", self::SECONDS_A_COUNT_STANDS, fn (): int => $this->viewersOf(productId: $product->id));

        return $viewers < self::FEWEST_SAID ? null : $viewers;
    }

    private function viewersOf(int $productId): int
    {
        return DB::table('analytics_events')
            ->where(['entity_type' => 'product', 'entity_id' => (string) $productId, 'name' => AnalyticsEvent::PRODUCT_VIEWED, 'is_bot' => false, 'is_internal' => false])
            ->where('occurred_at', '>=', now()->subMinutes(self::MINUTES_LOOKED_BACK))
            ->where('visitor_id', '<>', EventRecorder::NOBODY)
            ->distinct()
            ->count('visitor_id');
    }

    /**
     * The one-paragraph pitch under the title.
     *
     * Uses the SEO meta description when the merchant wrote one — that field is already "the short
     * version of this product" — and otherwise the opening of the full description, stripped of
     * markup. So every product gets a short description without a new field to fill in.
     */
    public function shortDescription(Product $product, int $length = 220): ?string
    {
        foreach ([$product->meta_description, $product->details] as $source) {
            $text = $this->inPlainWords($this->withoutHeadings($source));
            if ($text !== '') {
                return Str::limit($text, $length);
            }
        }

        return null;
    }

    /** Whether the full description says anything the pitch under the title has not said already. */
    public function hasMoreToRead(Product $product): bool
    {
        $details = $this->inPlainWords($this->withoutHeadings($product->details));

        return $details !== '' && $details !== $this->shortDescription($product);
    }

    /** A heading is no sentence: read on in one line with the words under it, it says nothing. Where there are only headings they stay. */
    private function withoutHeadings(?string $html): string
    {
        $sentences = (string) preg_replace('#<h([1-6])\b[^>]*>.*?</h\1>#is', ' ', (string) $html);

        return trim(strip_tags($sentences)) === '' ? (string) $html : $sentences;
    }

    /** Without its markup; where a heading, a line of a list or a cell ends, a word ends too. */
    private function inPlainWords(?string $html): string
    {
        $parted = preg_replace('#</(?:h[1-6]|p|div|li|t[dhr])>|<br\s*/?>#i', ' ', (string) $html);

        return trim(preg_replace('/\s+/u', ' ', strip_tags($parted)));
    }

    /** Whole-percent saving off the unit price, or 0 when the product is not discounted. */
    public function discountPercentage(Product $product): int
    {
        $unitPrice = (float) $product->unit_price;
        $price = (float) getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value');
        $saved = max(0, $unitPrice - $price);

        return $unitPrice > 0 && $saved > 0 ? (int) round($saved / $unitPrice * 100) : 0;
    }

    /** Whether the discount of a product has a last day: a flash deal or a clearance that is running now. */
    public function discountHasALastDay(Product $product): bool
    {
        $today = DayOfTheMarket::today();

        return $product->clearanceSale()->active()->exists()
            || $product->flashDealProducts()->whereHas('flashDeal', static fn ($deal) => $deal
                ->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today))->exists();
    }

    /** The merchant's authenticity badge ("100% original"), or null when it is switched off. */
    public function authenticityBadge(): ?string
    {
        if (!getWebConfig(name: 'product_authenticity_badge_status')) {
            return null;
        }

        $text = trim((string) getWebConfig(name: 'product_authenticity_badge_text'));

        return $text !== '' ? $text : translate('100_percent_authentic');
    }
}
