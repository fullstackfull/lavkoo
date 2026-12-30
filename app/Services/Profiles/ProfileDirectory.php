<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** The only reader of the lists of profiles. */
class ProfileDirectory
{
    public function __construct(private readonly ProfileSettings $settings, private readonly ProfileCard $cards)
    {
    }

    /** @return LengthAwarePaginator the cards of one type, a page at a time */
    public function page(ProfileType $type, ?string $search = null, string $surface = 'web'): LengthAwarePaginator
    {
        $order = $this->settings->get('directory.order', typeId: $type->id);
        $page = $this->shown($surface)->ofTypes([$type->id])
            ->when($search !== null && $search !== '', static fn (Builder $query) => $query->where(static fn (Builder $either) => $either
                ->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%')
                ->orWhere(static fn (Builder $ofTheShop) => $ofTheShop->whereNull('name')->whereHas('shop', static fn (Builder $shop) => $shop->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%')))))
            ->when($order === 'manual', static fn (Builder $query) => $query->orderByDesc('is_featured')->orderBy('sort'))
            ->when($order === 'newest', static fn (Builder $query) => $query->orderByDesc('published_at'))
            ->when($order === 'name', static fn (Builder $query) => $query->orderBy('name'))
            ->orderBy('id')
            ->paginate($this->settings->get('directory.per_page', typeId: $type->id));

        return $page->setCollection($this->cards->ofEach($page->getCollection()));
    }

    /** In a shop that sells alone, nobody else's shop is shown. */
    public function shown(string $surface = 'web'): Builder
    {
        return PublicProfile::query()->shown($surface)->with(['type', 'shop'])
            ->when(getWebConfig(name: 'business_mode') === 'single', static fn (Builder $query) => $query->where(static fn (Builder $either) => $either->whereNull('shop_id')->orWhereNull('seller_id')));
    }
}
