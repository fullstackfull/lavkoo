<?php

namespace App\Services\PlatformAdmin\Management;

use App\Contracts\Repositories\FlashDealProductRepositoryInterface;
use App\Contracts\Repositories\FlashDealRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Exceptions\PlatformAdminApiException;
use App\Models\FlashDeal;
use App\Models\FlashDealProduct;
use App\Models\Product;
use App\Services\FlashDealService;
use App\Services\Media\MediaSpecifications;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformMarkets;
use App\Services\Storefront\FlashDealMarkets;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The offers of one market (F-048): the flash deals and the featured deals of the panel, each with its words, its days, its picture and its products.
 *
 * An offer lists products and has no price of its own; what a product costs in it is the product's price. A new one is switched off. One kind has one
 * offer on at a time in a market, so switching one on switches the other off, as in the panel -- and is refused when the other also runs in a market
 * this operator does not see. An offer that runs in such a market is read and never written.
 */
final class PlatformOffers
{
    public const KINDS = ['flash_deal', 'feature_deal'];

    public const STATES = ['active', 'draft'];

    public const ALSO_ELSEWHERE = 'offer_also_runs_in_another_market';

    public const REPLACES_ANOTHER = 'offer_would_replace_one_of_another_market';

    public const MARKETS_ARE_NOT_APART = 'markets_do_not_have_offers_of_their_own';

    public const NOT_OF_THE_MARKET = 'product_is_not_sold_in_this_market';

    public const ENDED = 'offer_has_ended';

    public const EMPTY = 'offer_has_no_products';

    public const MOST_PRODUCTS_AT_ONCE = 100;

    private const TITLE_LIMIT = 150;

    private const OWN_LANGUAGE = 'en';

    private const MOST_FOUND = 25;

    public function __construct(
        private readonly FlashDealRepositoryInterface $offerRepo,
        private readonly FlashDealProductRepositoryInterface $offerProductRepo,
        private readonly TranslationRepositoryInterface $translationRepo,
        private readonly FlashDealService $offerService,
        private readonly FlashDealMarkets $offerMarkets,
        private readonly PlatformOwnProducts $products,
        private readonly PlatformMarkets $markets,
        private readonly MediaSpecifications $specifications,
    ) {
    }

    /** @return array{offers: list<array<string, mixed>>, total: int} the offers customers of this market can be shown, newest first */
    public function ofMarket(PlatformAdminPrincipal $principal, string $market, int $offset, int $limit): array
    {
        $offers = $this->inMarket(market: $market);

        return [
            'total' => (clone $offers)->count(),
            'offers' => $offers->orderByDesc('id')->offset($offset)->limit($limit)->get()
                ->map(fn (FlashDeal $offer): array => $this->described(principal: $principal, offer: $offer))->all(),
        ];
    }

    /** @return array<string, mixed> what a new offer is drawn from */
    public function form(): array
    {
        return ['kinds' => self::KINDS, 'locales' => $this->products->locales(), 'guide' => $this->specifications->for(purpose: 'deal_banner')->toArray()];
    }

    /** @return array<string, mixed> one offer with its products of this market, and the others of the market that answer to a search */
    public function read(PlatformAdminPrincipal $principal, string $market, int $offerId, ?string $search): array
    {
        $offer = $this->inMarket(market: $market)->find($offerId) ?? throw PlatformAdminApiException::notFound(what: 'offer');
        $listed = $this->listedIn(offer: $offer);

        return $this->described(principal: $principal, offer: $offer) + [
            'products' => $this->shown(products: $this->products->narrowed(products: Product::query(), market: $market)->whereIn('id', $listed)->orderByDesc('id')->get()),
            'found' => $search === null ? [] : $this->shown(products: $this->offeredIn(market: $market)->whereNotIn('id', $listed)
                ->where(static fn (Builder $either) => $either->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%')->orWhere('code', $search))
                ->orderByDesc('id')->limit(self::MOST_FOUND)->get()),
        ];
    }

    /** @return array<string, mixed> */
    public function rulesOfANewOne(): array
    {
        return ['kind' => ['required', Rule::in(self::KINDS)], 'picture' => ['required_if:kind,flash_deal', ...PlatformOwnProducts::pictureRules(isRequired: false)]] + $this->rulesOfAChange(isNew: true);
    }

    /** @return array<string, mixed> */
    public function rulesOfAChange(bool $isNew = false): array
    {
        $needed = $isNew ? 'required' : 'sometimes';

        return [
            'words' => [$needed, 'array:' . implode(',', $this->products->locales())],
            'words.' . self::OWN_LANGUAGE => [$isNew ? 'required' : 'sometimes', 'required', 'string', 'max:' . self::TITLE_LIMIT],
            'words.*' => ['nullable', 'string', 'max:' . self::TITLE_LIMIT],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'picture' => PlatformOwnProducts::pictureRules(isRequired: false),
        ];
    }

    /**
     * Prepares an offer of one market that is switched off and empty. The same one sent twice is the one that is there.
     *
     * @param array<string, mixed> $new the validated answer of {@see rulesOfANewOne()}
     *
     * @return array<string, mixed>
     */
    public function draft(PlatformAdminPrincipal $principal, string $market, array $new, ?UploadedFile $picture): array
    {
        if (!$this->offerMarkets->applies() && $market !== $this->markets->defaultCountry()) {
            throw PlatformAdminApiException::notPossible(reason: self::MARKETS_ARE_NOT_APART);
        }

        $title = trim($new['words'][self::OWN_LANGUAGE]);
        $sentBefore = $this->inMarket(market: $market)->where(['deal_type' => $new['kind'], 'status' => 0, 'slug' => Str::slug($title)])
            ->whereDate('start_date', $new['start_date'])->whereDate('end_date', $new['end_date'])->get()
            ->first(fn (FlashDeal $offer): bool => $offer->getRawOriginal('title') === $title && $this->isAllTheirs(principal: $principal, offer: $offer));

        if ($sentBefore !== null) {
            return $this->described(principal: $principal, offer: $sentBefore);
        }

        $form = $this->formOf(words: $new['words'], kind: $new['kind'], from: $new['start_date'], until: $new['end_date'], picture: $picture);
        $offer = $this->offerRepo->add(data: $this->offerService->getAddData(request: $form));
        $this->offerMarkets->apply(promotion: $offer, markets: $this->offerMarkets->accepted(chosen: [$market]));
        $this->translationRepo->add(request: $form, model: FlashDeal::class, id: $offer->id);

        return $this->described(principal: $principal, offer: $offer->refresh());
    }

    /**
     * @param array<string, mixed> $new the validated answer of {@see rulesOfAChange()}
     *
     * @return array{offer: array<string, mixed>, before: array<string, string>, after: array<string, string>, rewritten: list<string>}
     */
    public function change(PlatformAdminPrincipal $principal, string $market, int $offerId, string $stamp, array $new, ?UploadedFile $picture): array
    {
        $offer = $this->mayBeChanged(principal: $principal, market: $market, offerId: $offerId);
        $stands = $this->figuresOf(offer: $offer);
        $words = array_replace($stands['words'], array_map(static fn (?string $title): ?string => $title === null || trim($title) === '' ? null : trim($title), $new['words'] ?? []));
        $wanted = ['words' => $words, 'start_date' => $new['start_date'], 'end_date' => $new['end_date']];

        if ($picture !== null || PlatformRowStamp::hasSomethingToChange(what: 'offer', stamp: $stamp, stands: $stands, wanted: $wanted, current: $this->described(principal: $principal, offer: $offer))) {
            hash_equals(PlatformRowStamp::of(figures: $stands), $stamp) || throw PlatformAdminApiException::changedMeanwhile(what: 'offer', current: $this->described(principal: $principal, offer: $offer));
            $form = $this->formOf(words: $words, kind: $offer->deal_type, from: $new['start_date'], until: $new['end_date'], picture: $picture, featured: (bool) $offer->featured, colours: $offer->only(['background_color', 'text_color']));
            $this->offerRepo->update(id: (string) $offerId, data: $this->offerService->getUpdateData(request: $form, data: $offer));
            $this->translationRepo->update(request: $form, model: FlashDeal::class, id: $offerId);
            DB::afterCommit(static fn () => cacheRemoveByType(type: 'flash_deals'));
        }

        return [
            'offer' => $this->described(principal: $principal, offer: $offer->refresh()),
            'before' => ['start_date' => $stands['start_date'], 'end_date' => $stands['end_date']],
            'after' => ['start_date' => $wanted['start_date'], 'end_date' => $wanted['end_date']],
            'rewritten' => array_values(array_map(strval(...), array_keys(array_diff_assoc($words, $stands['words'])))),
        ];
    }

    /**
     * Puts products in an offer and takes products out of it. One that is in already, or is out already, stays so.
     *
     * @param list<int> $added
     * @param list<int> $removed
     *
     * @return array{offer: array<string, mixed>, before: int, after: int}
     */
    public function arrange(PlatformAdminPrincipal $principal, string $market, int $offerId, array $added, array $removed): array
    {
        $offer = $this->mayBeChanged(principal: $principal, market: $market, offerId: $offerId);
        $listed = $this->listedIn(offer: $offer);
        $new = array_values(array_diff($added, $listed));

        if ($new !== [] && $this->offeredIn(market: $market)->whereIn('id', $new)->count() !== count($new)) {
            throw PlatformAdminApiException::notPossible(reason: self::NOT_OF_THE_MARKET);
        }

        foreach ($new as $productId) {
            $this->offerProductRepo->add(data: $this->offerService->getAddProduct(request: new Request(), productId: $productId, id: $offerId));
        }
        foreach (array_intersect($removed, $listed) as $productId) {
            $this->offerProductRepo->delete(params: ['flash_deal_id' => $offerId, 'product_id' => $productId]);
        }
        DB::afterCommit(static fn () => cacheRemoveByType(type: 'products'));

        return ['offer' => $this->read(principal: $principal, market: $market, offerId: $offerId, search: null), 'before' => count($listed), 'after' => count($this->listedIn(offer: $offer))];
    }

    /** @return array{offer: array<string, mixed>, from: string, to: string, stood_down: list<int>} */
    public function switch(PlatformAdminPrincipal $principal, string $market, int $offerId, string $stamp, string $state): array
    {
        $offer = $this->mayBeChanged(principal: $principal, market: $market, offerId: $offerId);
        $stands = $this->figuresOf(offer: $offer);
        $standingDown = collect();

        if (PlatformRowStamp::hasSomethingToChange(what: 'offer', stamp: $stamp, stands: $stands, wanted: ['state' => $state], current: $this->described(principal: $principal, offer: $offer))) {
            $standingDown = $state === 'active' ? $this->othersOnBeside(offer: $offer) : $standingDown;
            $this->refuseToSwitchOn(principal: $principal, offer: $offer, isWanted: $state === 'active', standingDown: $standingDown);

            if (!$this->offerMarkets->switchTo(promotion: $offer, isLive: $state === 'active')) {
                throw PlatformAdminApiException::notPossible(reason: self::REPLACES_ANOTHER);
            }
            DB::afterCommit(static fn () => cacheRemoveByType(type: 'flash_deals'));
        }

        return [
            'offer' => $this->described(principal: $principal, offer: $offer->refresh()),
            'from' => $stands['state'],
            'to' => $state,
            'stood_down' => $standingDown->pluck('id')->map(intval(...))->values()->all(),
        ];
    }

    /** @param \Illuminate\Support\Collection<int, FlashDeal> $standingDown */
    private function refuseToSwitchOn(PlatformAdminPrincipal $principal, FlashDeal $offer, bool $isWanted, $standingDown): void
    {
        $reason = match (true) {
            !$isWanted => null,
            $offer->end_date !== null && $offer->end_date->endOfDay()->isPast() => self::ENDED,
            $this->listedIn(offer: $offer) === [] => self::EMPTY,
            !$standingDown->every(fn (FlashDeal $other): bool => $this->isAllTheirs(principal: $principal, offer: $other)) => self::REPLACES_ANOTHER,
            default => null,
        };

        if ($reason !== null) {
            throw PlatformAdminApiException::notPossible(reason: $reason);
        }
    }

    /** @return Collection<int, FlashDeal> the offers of its kind that are on in a market of this one, whoever may see them */
    private function othersOnBeside(FlashDeal $offer): Collection
    {
        $markets = $this->offerMarkets->of($offer);

        return FlashDeal::query()->withoutGlobalScopes()->where(['deal_type' => $offer->deal_type, 'status' => 1])->whereKeyNot($offer->id)->lockForUpdate()->get()
            ->filter(fn (FlashDeal $other): bool => $this->offerMarkets->shareAMarket(markets: $this->offerMarkets->of($other), others: $markets))->values();
    }

    /** @throws PlatformAdminApiException when this market does not have the offer, or another one this operator does not see has it too */
    private function mayBeChanged(PlatformAdminPrincipal $principal, string $market, int $offerId): FlashDeal
    {
        $offer = $this->inMarket(market: $market)->lockForUpdate()->find($offerId) ?? throw PlatformAdminApiException::notFound(what: 'offer');

        if (!$this->isAllTheirs(principal: $principal, offer: $offer)) {
            throw PlatformAdminApiException::notPossible(reason: self::ALSO_ELSEWHERE);
        }

        return $offer;
    }

    private function isAllTheirs(PlatformAdminPrincipal $principal, FlashDeal $offer): bool
    {
        return $this->offerMarkets->mayChange(promotion: $offer)
            && array_diff(StorefrontVisibility::reachOf(entityType: StorefrontVisibility::FLASH_DEAL, entityId: $offer->id), $principal->markets) === [];
    }

    private function inMarket(string $market): Builder
    {
        return StorefrontVisibility::offeredIn(query: FlashDeal::query()->whereIn('deal_type', self::KINDS), entityType: StorefrontVisibility::FLASH_DEAL, country: $market);
    }

    /** What the panel offers for a deal, in one market: every product customers can buy there, whoever sells it. */
    private function offeredIn(string $market): Builder
    {
        return $this->products->narrowed(products: Product::query()->active(), market: $market);
    }

    /** @return list<int> */
    private function listedIn(FlashDeal $offer): array
    {
        return FlashDealProduct::query()->withoutGlobalScopes()->where('flash_deal_id', $offer->id)->orderBy('id')->pluck('product_id')->map(intval(...))->unique()->values()->all();
    }

    /**
     * @param Collection<int, Product> $products
     *
     * @return list<array<string, mixed>>
     */
    private function shown(Collection $products): array
    {
        return $products->map(static fn (Product $product): array => [
            'id' => (int) $product->id,
            'name' => (string) $product->getRawOriginal('name'),
            'code' => $product->code === null ? null : (string) $product->code,
            'is_own' => $product->added_by === 'admin',
            'picture' => $product->thumbnail ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : null,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function described(PlatformAdminPrincipal $principal, FlashDeal $offer): array
    {
        $figures = $this->figuresOf(offer: $offer);

        return ['id' => (int) $offer->id, 'title' => (string) $offer->getRawOriginal('title')] + $figures + [
            'picture' => $offer->banner && $offer->banner !== 'def.webp' ? getStorageImages(path: $offer->banner_full_url, type: 'backend-banner') : null,
            'products_count' => count($this->listedIn(offer: $offer)),
            'may_change' => $this->isAllTheirs(principal: $principal, offer: $offer),
            'stamp' => PlatformRowStamp::of(figures: $figures),
        ];
    }

    /** @return array{kind: string, state: string, words: array<string, ?string>, start_date: string, end_date: string} */
    private function figuresOf(FlashDeal $offer): array
    {
        $titles = $offer->translations()->withoutGlobalScopes()->where('key', 'title')->pluck('value', 'locale');
        $locales = $this->products->locales();

        return [
            'kind' => (string) $offer->deal_type,
            'state' => (int) $offer->status === 1 ? 'active' : 'draft',
            'words' => array_combine($locales, array_map(
                static fn (string $locale): ?string => $locale === self::OWN_LANGUAGE ? (string) $offer->getRawOriginal('title') : $titles->get($locale),
                $locales,
            )),
            'start_date' => substr((string) $offer->getRawOriginal('start_date'), 0, 10),
            'end_date' => substr((string) $offer->getRawOriginal('end_date'), 0, 10),
        ];
    }

    /**
     * @param array<string, string|null> $words
     * @param array<string, string|null> $colours
     */
    private function formOf(array $words, string $kind, string $from, string $until, ?UploadedFile $picture, bool $featured = false, array $colours = []): Request
    {
        $locales = $this->products->locales();
        $form = Request::create(uri: '/', method: 'POST', parameters: $colours + [
            'lang' => $locales,
            'title' => array_map(static fn (string $locale): ?string => $words[$locale] ?? null, $locales),
            'start_date' => $from,
            'end_date' => $until,
            'deal_type' => $kind,
            'featured' => $featured ? 'on' : null,
        ]);
        $form->files->add(array_filter(['image' => $picture]));

        return $form;
    }
}
