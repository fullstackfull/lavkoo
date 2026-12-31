<?php

namespace App\Services\Analytics;

use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Platform\Policy;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Which part of a page a product was taken from, from the click to the line of the order: "12" is the section, "12|name-of-the-experiment:b" the same one where it was a
 * version of an experiment. The browser keeps it in a cookie beside the product, an app sends it with the product.
 *
 * Kept of a visitor who may be measured, and of nobody while the switch is off. A product that was found another way has none.
 */
#[Scoped]
final class WayToTheBasket
{
    public const SWITCH = 'products_are_followed_from_their_part';

    /** Written in the browser by analytics-beacon.js: "product~way", apart by commas, the product by its number or by the last word of its address. */
    public const COOKIE = 'came_from';

    /** The column of the basket and of the line of an order. */
    public const COLUMN = 'came_from';

    /** The parts of a page that no theme arranges, by what they are called. */
    public const PARTS = ['similar-products' => 'similar_products', 'bought-together' => 'frequently_bought_together'];

    /** The version of an experiment that is the section as it was published; no other version may be called that. */
    public const AS_PUBLISHED = 'control';

    private const WAY = '/^(?<section>\d{1,18}|campaign-\d{1,18}|similar-products|bought-together)(?:\|(?<experiment>[a-z0-9_-]{1,56}:[a-z0-9_-]{1,20}))?$/';

    private const LONGEST_COOKIE = 3000;

    private ?bool $isFollowed = null;

    public function __construct(private readonly Policy $policy, private readonly PrivacyGate $privacy)
    {
    }

    public function isFollowed(): bool
    {
        return $this->isFollowed ??= (bool) $this->policy->get(self::SWITCH) && Schema::hasColumn('carts', self::COLUMN) && Schema::hasColumn('order_details', self::COLUMN);
    }

    /** @return array{came_from?: string} what the line of the basket keeps; nothing where nobody knows, so that a line that is filled up again keeps what it had */
    public function ofProduct(Request $request, int $productId, ?string $slug): array
    {
        return rescue(function () use ($request, $productId, $slug): array {
            if (!$this->isFollowed() || !$this->privacy->allows($request)) {
                return [];
            }
            $way = $this->sentByAnApp($request) ?? $this->keptInTheBrowser($request, $productId, $slug);

            return self::parts($way) === null ? [] : [self::COLUMN => $way];
        }, [], report: false);
    }

    /** @return array{section: string, experiment?: string}|null */
    public static function parts(?string $way): ?array
    {
        if ($way === null || preg_match(self::WAY, $way, $found) !== 1) {
            return null;
        }

        return array_filter(['section' => $found['section'], 'experiment' => $found['experiment'] ?? '']);
    }

    private function sentByAnApp(Request $request): ?string
    {
        $sent = $request->input(self::COLUMN);

        return is_string($sent) ? $sent : null;
    }

    private function keptInTheBrowser(Request $request, int $productId, ?string $slug): ?string
    {
        $kept = $request->cookie(self::COOKIE);
        if (!is_string($kept) || strlen($kept) > self::LONGEST_COOKIE) {
            return null;
        }

        foreach (explode(',', $kept) as $one) {
            [$product, $way] = array_pad(explode('~', $one, 2), 2, null);
            if ($product === (string) $productId || ($slug !== null && $slug !== '' && rawurldecode((string) $product) === $slug)) {
                return $way;
            }
        }

        return null;
    }
}
