<?php

namespace Modules\AI\app\Services\CreatorAdvice;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileCoupon;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileProducts;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the figures of a person's page suggest. Everything is counted from the orders, the openings and the page itself, and works without any provider of texts. A figure of so
 * few people that somebody could be told by it suggests nothing. Nothing is changed here: each finding names the form in which a person may do it.
 */
class CreatorAdvice
{
    /** The time that is read, in days. It is one of the periods the figures of a person are shown for. */
    public const DAYS = 90;

    private const A_MONTH = 30;

    /** The most suggestions of one kind, so that a page is read and not scrolled. */
    private const OF_A_KIND = 3;

    /** Below this part of the month before, orders are falling. */
    private const FALLEN_TO = 0.7;

    /** From this part on, what is lost, what one customer placed or what came on one day is not usual. */
    private const LOST = 0.4;
    private const OF_ONE_CUSTOMER = 0.5;
    private const ON_ONE_DAY = 0.6;

    /** How many times the least figure a link is opened before no order says something. */
    private const MANY_OPENINGS = 10;

    private const A_COUPON_ENDS_IN = 14;

    private const FEW_PRODUCTS = 3;

    private const SHARED_PRODUCTS = 3;

    public function __construct(private readonly ProfileSettings $settings, private readonly CreditFigures $figures, private readonly ProfileLinks $links, private readonly RowsOfTheAdvice $rows)
    {
    }

    public function isOn(): bool
    {
        return $this->settings->get('system.on') && $this->settings->get('advice.on');
    }

    public function isSeen(): bool
    {
        return $this->isOn() && $this->settings->get('advice.seen');
    }

    /** @return list<Finding> all that is found, the most pressing first */
    public function of(PublicProfile $profile): array
    {
        $since = now()->subDays(self::DAYS)->startOfDay();
        $least = $this->figures->least();
        $onPage = $this->productsOn($profile);
        $isCounted = $this->links->areOn();
        $bought = $isCounted ? $this->onSale($profile, $this->rows->boughtThrough($profile, $since, $least), $onPage) : collect();

        return [
            ...($isCounted ? $this->unusual($profile, $since, $least) : []),
            ...($isCounted ? $this->falling($profile, $least) : []),
            ...($isCounted ? $this->campaigns($profile) : []),
            ...$this->thePageItself($profile),
            ...$bought->map(static fn (array $one): Finding => new Finding(kind: Finding::PRODUCTS, says: translate('advice_add_what_is_bought'), why: translate('advice_add_what_is_bought_why'),
                figures: [translate('orders_that_came_by_it') => $one['many']], about: $one['product']->nameForItsReader(), to: Finding::TO_GOODS, products: [$one['product']->id])),
            ...($isCounted ? $this->ofTheAudience($profile, $since, $least, [...$onPage, ...$bought->pluck('product.id')->all()]) : []),
            ...($isCounted ? $this->sets($profile, $since, $least) : []),
            ...$this->together($profile, $since, $least, $isCounted),
        ];
    }

    /**
     * What the person is told of the own page: nothing of another person, and nothing that asks whether orders are honest.
     *
     * @param list<string> $mayDo the forms that are open to them
     * @return list<Finding>
     */
    public function toldTo(PublicProfile $profile, array $mayDo): array
    {
        return array_values(array_filter($this->of($profile), static fn (Finding $one): bool => !$one->isForTheShopAlone && ($one->to === null || in_array($one->to, $mayDo, true))));
    }

    /** @return list<Finding> */
    private function unusual(PublicProfile $profile, Carbon $since, int $least): array
    {
        $orders = $this->rows->placed($profile, $since, now()->addMinute());
        $openings = $this->rows->openings($profile, $since);
        $found = [];
        if ($orders['lost'] >= $least && $orders['lost'] >= $orders['all'] * self::LOST) {
            $found[] = $this->look(translate('advice_many_orders_fell_through'), translate('advice_many_orders_fell_through_why'), [translate('orders') => $orders['all'], translate('advice_fell_through') => $orders['lost']]);
        }
        if ($orders['most_of_one'] >= $least && $orders['most_of_one'] >= $orders['all'] * self::OF_ONE_CUSTOMER) {
            $found[] = $this->look(translate('advice_one_customer_placed_most'), translate('advice_one_customer_placed_most_why'), [translate('orders') => $orders['all'], translate('advice_placed_by_one_customer') => $orders['most_of_one']]);
        }
        if ($openings['on_one_day'] >= $least * self::MANY_OPENINGS && $openings['on_one_day'] >= $openings['all'] * self::ON_ONE_DAY) {
            $found[] = $this->look(translate('advice_opened_on_one_day'), translate('advice_opened_on_one_day_why'), [translate('times_a_link_was_opened') => $openings['all'], translate('advice_on_one_day') => $openings['on_one_day']]);
        }

        return $found;
    }

    /** @param array<string, int> $figures */
    private function look(string $says, string $why, array $figures): Finding
    {
        return new Finding(kind: Finding::UNUSUAL, says: $says, why: $why, figures: $figures, to: Finding::TO_LINKS, isForTheShopAlone: true);
    }

    /** @return list<Finding> */
    private function falling(PublicProfile $profile, int $least): array
    {
        $month = now()->subDays(self::A_MONTH);
        $before = $this->rows->placed($profile, $month->copy()->subDays(self::A_MONTH), $month);
        $now = $this->rows->placed($profile, $month, now()->addMinute());
        [$before, $now] = [$before['all'] - $before['lost'], $now['all'] - $now['lost']];

        return $before < $least || $now > $before * self::FALLEN_TO ? [] : [new Finding(
            kind: Finding::FALLING, says: translate('advice_fewer_orders'), why: translate('advice_fewer_orders_why'),
            figures: [translate('advice_the_30_days_before') => $before, translate('advice_the_last_30_days') => $now >= $least ? $now : translate('fewer_than') . ' ' . $least],
            to: Finding::TO_LINKS,
        )];
    }

    /** The links and coupons, by the figures their person may read. @return list<Finding> */
    private function campaigns(PublicProfile $profile): array
    {
        $figures = $this->figures->shownTo($profile, self::DAYS);
        $links = $profile->links()->where('is_active', true)->get()->keyBy('id');
        $names = $this->links->namesOf($links);
        $counted = collect($figures['links'])->only($links->keys());
        $found = [];

        $best = $counted->filter(static fn (array $one): bool => is_int($one['orders']) && $one['orders'] > 0)->sortByDesc('orders');
        if ($best->isNotEmpty()) {
            $found[] = $this->ofALink(translate('advice_this_link_sells'), translate('advice_this_link_sells_why'), $names[$best->keys()->first()], $best->first(), $figures['least']);
        }
        $counted->filter(static fn (array $one): bool => is_int($one['openings']) && $one['openings'] >= $figures['least'] * self::MANY_OPENINGS && ($one['orders'] === 'few'))
            ->sortByDesc('openings')->take(self::OF_A_KIND - 1)
            ->each(function (array $one, int $link) use (&$found, $names, $figures): void {
                $found[] = $this->ofALink(translate('advice_opened_and_not_bought'), translate('advice_opened_and_not_bought_why'), $names[$link], $one, $figures['least']);
            });

        $profile->coupons()->with('coupon')->get()->whereNotNull('coupon')
            ->filter(static fn (ProfileCoupon $given): bool => is_int($orders = $figures['coupons'][$given->coupon_id] ?? null) && $orders > 0
                && Carbon::parse($given->coupon->expire_date)->isBefore(now()->addDays(self::A_COUPON_ENDS_IN)))
            ->each(function (ProfileCoupon $given) use (&$found, $figures): void {
                $found[] = new Finding(kind: Finding::CAMPAIGN, says: translate('advice_a_coupon_that_sells_ends'), why: translate('advice_a_coupon_that_sells_ends_why'),
                    figures: [translate('orders') => $figures['coupons'][$given->coupon_id], translate('valid_until') => dateForItsReaders($given->coupon->expire_date, 'j F Y')],
                    about: $given->coupon->code, to: Finding::TO_COUPON, id: $given->coupon_id, isForTheShopAlone: true);
            });

        return $found;
    }

    /** @param array{openings: int|string|null, orders: int|string} $counted */
    private function ofALink(string $says, string $why, string $name, array $counted, int $least): Finding
    {
        $said = static fn (int|string $figure): int|string => is_int($figure) ? $figure : translate('fewer_than') . ' ' . $least;
        $shown = array_filter([translate('times_a_link_was_opened') => $counted['openings'], translate('orders') => $counted['orders']], static fn (int|string|null $figure): bool => $figure !== null && $figure !== 'kept');

        return new Finding(kind: Finding::CAMPAIGN, says: $says, why: $why, figures: array_map($said, $shown), about: $name, to: Finding::TO_LINKS);
    }

    /** What the page still lacks. These figures are of the page and of no customer. @return list<Finding> */
    private function thePageItself(PublicProfile $profile): array
    {
        $languages = ProfileForm::languages();
        $lacks = array_keys(array_filter([
            translate('picture') => !$profile->avatar && $profile->shop_id === null,
            translate('the_wide_picture') => !$profile->cover && $profile->shop_id === null,
            translate('the_short_line') => !$profile->headline,
            translate('the_words_about_them') => !$profile->about,
            translate('advice_the_other_languages') => $profile->headline && count($languages) > 1 && $profile->translations()->where('key', 'headline')->whereIn('locale', array_slice($languages, 1))->doesntExist(),
        ]));
        $lists = $profile->collections()->where('is_shown', true)->with('products')->get();
        $goods = $lists->flatMap(static fn (ProfileCollection $list): Collection => $list->products)->unique('id');
        $gone = $goods->isEmpty() ? 0 : $goods->count() - self::onShelf(Product::query()->whereKey($goods->pluck('id')->all()))->count();
        $silent = $goods->filter(static fn (Product $product): bool => blank($product->pivot->says))->count();

        return array_values(array_filter([
            $lacks === [] ? null : new Finding(kind: Finding::PROFILE, says: translate('advice_the_page_lacks_something'), why: translate('advice_the_page_lacks_something_why'), figures: [translate('advice_still_missing') => sideBySide($lacks)], to: Finding::TO_PAGE),
            $profile->shop_id !== null || $goods->count() >= self::FEW_PRODUCTS ? null : new Finding(kind: Finding::PROFILE, says: translate('advice_few_products'), why: translate('advice_few_products_why'), figures: [translate('products') => $goods->count()], to: Finding::TO_GOODS),
            $gone === 0 ? null : new Finding(kind: Finding::PROFILE, says: translate('advice_products_are_gone'), why: translate('advice_products_are_gone_why'), figures: [translate('products') => $goods->count(), translate('advice_not_to_be_had') => $gone], to: Finding::TO_GOODS),
            $goods->count() < self::FEW_PRODUCTS || $silent * 2 <= $goods->count() ? null : new Finding(kind: Finding::PROFILE, says: translate('advice_products_without_a_word'), why: translate('advice_products_without_a_word_why'), figures: [translate('products') => $goods->count(), translate('advice_without_a_word') => $silent], to: Finding::TO_GOODS),
        ]));
    }

    /**
     * @param list<int> $known
     * @return list<Finding>
     */
    private function ofTheAudience(PublicProfile $profile, Carbon $since, int $least, array $known): array
    {
        return $this->onSale($profile, $this->rows->boughtBesides($profile, $since, $least), $known)->map(static fn (array $one): Finding => new Finding(
            kind: Finding::AUDIENCE, says: translate('advice_the_audience_buys_this'), why: translate('advice_the_audience_buys_this_why'),
            figures: [translate('customers') => $one['many']], about: $one['product']->nameForItsReader(), to: Finding::TO_GOODS, products: [$one['product']->id],
        ))->all();
    }

    /** @return list<Finding> */
    private function sets(PublicProfile $profile, Carbon $since, int $least): array
    {
        $sets = $profile->collections()->where('kind', 'set')->with('products')->get()->map(static fn (ProfileCollection $set): array => $set->products->modelKeys());
        $pairs = collect($this->rows->boughtTogether($profile, $since, $least))->reject(static fn (array $pair): bool => $sets->contains(static fn (array $set): bool => array_diff([$pair['one'], $pair['other']], $set) === []));
        $goods = self::onShelf(Product::query()->whereKey($pairs->flatMap(static fn (array $pair): array => [$pair['one'], $pair['other']])->unique()->all()))->get()->keyBy('id');

        return $pairs->filter(static fn (array $pair): bool => $goods->has([$pair['one'], $pair['other']]))->take(self::OF_A_KIND)->map(static fn (array $pair): Finding => new Finding(
            kind: Finding::SETS, says: translate('advice_these_make_a_set'), why: translate('advice_these_make_a_set_why'), figures: [translate('advice_orders_with_both') => $pair['orders']],
            about: $goods[$pair['one']]->nameForItsReader() . ' + ' . $goods[$pair['other']]->nameForItsReader(), to: Finding::TO_GOODS, products: [$pair['one'], $pair['other']],
        ))->values()->all();
    }

    /** @return list<Finding> */
    private function together(PublicProfile $profile, Carbon $since, int $least, bool $isCounted): array
    {
        $customers = $isCounted ? $this->rows->customersSharedWith($profile, $since, $least) : collect();
        $goods = $this->rows->productsSharedWith($profile, self::SHARED_PRODUCTS);

        return PublicProfile::query()->shown()->with(['shop', 'translations'])->whereKey($customers->keys()->merge($goods->keys())->unique()->all())->get()
            ->sortByDesc(static fn (PublicProfile $other): int => $customers->get($other->id, 0) * 1000 + $goods->get($other->id, 0))->take(self::OF_A_KIND)
            ->map(static fn (PublicProfile $other): Finding => new Finding(
                kind: Finding::TOGETHER, says: translate('advice_these_two_fit'), why: translate('advice_these_two_fit_why'),
                figures: array_filter([translate('advice_customers_of_both') => $customers->get($other->id), translate('advice_products_on_both') => $goods->get($other->id)]),
                about: $other->displayName(), to: $isCounted ? Finding::TO_LINKS : Finding::TO_GOODS, isForTheShopAlone: true,
            ))->values()->all();
    }

    /** @return list<int> */
    private function productsOn(PublicProfile $profile): array
    {
        return $profile->collections()->with('products:products.id')->get()->flatMap(static fn (ProfileCollection $list): array => $list->products->modelKeys())->unique()->values()->all();
    }

    /**
     * @param Collection<int, int> $counted product => figure, the largest first
     * @param list<int> $known what the page shows already
     * @return Collection<int, array{product: Product, many: int}> the first of them that can be bought here now
     */
    private function onSale(PublicProfile $profile, Collection $counted, array $known): Collection
    {
        $new = $counted->except($known);
        $goods = $new->isEmpty() ? collect() : self::onShelf(Product::query()->whereKey($new->keys()->all()))
            ->when($profile->shop_id !== null && $profile->seller_id !== null, static fn (Builder $others) => $others->where(static fn (Builder $either) => $either->where('added_by', '!=', 'seller')->orWhere('user_id', '!=', $profile->seller_id)))
            ->get()->keyBy('id');

        return $new->filter(static fn (int $many, int $product): bool => $goods->has($product))->take(self::OF_A_KIND)->map(static fn (int $many, int $product): array => ['product' => $goods[$product], 'many' => $many])->values();
    }

    private static function onShelf(Builder $products): Builder
    {
        return ProfileProducts::onSale($products)->where(static fn (Builder $either) => $either->where('product_type', 'digital')->orWhere('current_stock', '>', 0));
    }
}
