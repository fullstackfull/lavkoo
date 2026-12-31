<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The only reader of the lists of profiles. */
class ProfileDirectory
{
    public function __construct(
        private readonly ProfileSettings $settings,
        private readonly ProfileCard $cards,
        private readonly ProfileSystem $system,
        private readonly ProfileAddresses $profileAddresses,
        private readonly ProfileStorefront $storefronts,
        private readonly ProfileFollowing $following,
        private readonly ProfileTrends $trends,
    ) {
    }

    /**
     * @param int|null $followedBy only those this customer follows
     * @return LengthAwarePaginator the cards of one type, a page at a time
     */
    public function page(ProfileType $type, ?string $search = null, string $surface = 'web', ?int $followedBy = null): LengthAwarePaginator
    {
        $order = $this->settings->get('directory.order', typeId: $type->id);
        $page = $this->shown($surface)->ofTypes([$type->id])
            ->when($followedBy !== null, fn (Builder $query) => $this->following->onlyOf($query, $followedBy))
            ->when($search !== null && $search !== '', fn (Builder $query) => $this->named($query, $search))
            ->when(in_array($order, ProfileTrends::ORDERS, true), fn (Builder $query) => ProfileTrends::first($query, $this->trends->people($order)))
            ->when(in_array($order, ['manual', ...ProfileTrends::ORDERS], true), static fn (Builder $query) => $query->orderByDesc('is_featured')->orderBy('sort'))
            ->when($order === 'newest', static fn (Builder $query) => $query->orderByDesc('published_at'))
            ->when($order === 'name', static fn (Builder $query) => $query->orderBy('name'))
            ->orderBy('id')
            ->paginate($this->settings->get('directory.per_page', typeId: $type->id));

        return $page->setCollection($this->cards->ofEach($page->getCollection(), look: $this->cards->look(type: $type)['card']));
    }

    /** In a shop that sells alone, nobody else's shop is shown. */
    public function shown(string $surface = 'web'): Builder
    {
        return PublicProfile::query()->shown($surface)->with(['type', 'shop', 'translations'])
            ->when(getWebConfig(name: 'business_mode') === 'single', static fn (Builder $query) => $query->where(static fn (Builder $either) => $either->whereNull('shop_id')->orWhereNull('seller_id')));
    }

    /**
     * Who is called by these words, for the search of the shop. Nobody while the profiles are off.
     *
     * @return Collection<int, array<string, mixed>> cards
     */
    public function called(string $words, int $most = 4, string $surface = 'web'): Collection
    {
        $words = mb_substr(trim($words), 0, 60);
        if (mb_strlen($words) < 2 || !$this->system->isShownOn($surface)) {
            return collect();
        }

        return $this->cards->ofEach($this->named($this->shown($surface), $words)->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')->limit($most)->get());
    }

    /**
     * Those a section of a page may be given, for the field the owner chooses them in.
     *
     * @param  list<int>|null  $ids
     * @return Collection<int, array{value: int, label: string}>
     */
    public function toChooseFrom(string $words = '', int $most = 30, ?array $ids = null): Collection
    {
        return PublicProfile::query()->with(['shop', 'type'])
            ->when($ids !== null, static fn (Builder $query) => $query->whereKey($ids))
            ->when($ids === null, static fn (Builder $query) => $query->shown()->limit($most))
            ->when($words !== '', fn (Builder $query) => $this->named($query, $words))
            ->orderBy('sort')->orderBy('id')->get()
            ->map(static fn (PublicProfile $profile): array => ['value' => $profile->id, 'label' => $profile->displayName()])->toBase();
    }

    /** @return list<string> the lists that hold somebody, the page of everybody shown and the small shops that are open, for the map of the shop */
    public function addresses(): array
    {
        if (!$this->system->isShownOn('web')) {
            return [];
        }
        $everybody = $this->shown()->get();
        $lists = $everybody->pluck('type.prefix')->unique()->intersect(ProfileAddresses::LISTED);

        return [...$lists->map(static fn (string $kind): string => route('profiles', ['kind' => $kind]))->values(), ...$everybody->map(fn (PublicProfile $profile): string => url($this->profileAddresses->path($profile))),
            ...$everybody->filter($this->storefronts->isOpen(...))->map(fn (PublicProfile $profile): string => $this->storefronts->address($profile))];
    }

    private function named(Builder $query, string $words): Builder
    {
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return $query->where(static fn (Builder $either) => $either->where('name', 'like', $like)
            ->orWhereHas('translations', static fn (Builder $said) => $said->where('key', 'name')->where('value', 'like', $like))
            ->orWhere(static fn (Builder $ofTheShop) => $ofTheShop->whereNull('name')->whereHas('shop', static fn (Builder $shop) => $shop->where('name', 'like', $like))));
    }
}
