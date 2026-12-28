{{-- The bar under the thumb, in both houses of a shop: four places, and the rest behind the last button. --}}
@php
    use App\Http\Middleware\SellerCenterContext;
    use App\Services\SellerCenter\Navigation;
    use App\Services\SellerCenter\Shell;

    /* What the signed-in person may open is asked of the menu itself, and a page that has not shipped is left out. `holds` are the pages of the older house that belong to a place. */
    $scGroups = array_column($scNav ?? Navigation::for(app(SellerCenterContext::class)->principal()), 'key');
    $scTabs = array_values(array_filter([
        ['key' => 'home', 'label' => translate('nav_home'), 'icon' => 'home', 'href' => Shell::route('seller.home'), 'holds' => ['vendor/dashboard']],
        ['key' => 'orders', 'label' => translate('nav_orders'), 'icon' => 'orders', 'href' => Shell::route('seller.orders.index'), 'holds' => ['vendor/orders', 'vendor/refund']],
        ['key' => 'operations', 'label' => translate('issues'), 'icon' => 'pulse', 'href' => Shell::route('seller.issues.index'), 'holds' => []],
        ['key' => 'inventory', 'label' => translate('nav_inventory'), 'icon' => 'layers', 'href' => Shell::route('seller.inventory.index'), 'holds' => ['vendor/products/stock-limit-list']],
    ], static fn (array $tab): bool => $tab['href'] !== null && in_array($tab['key'], $scGroups, true)));
    $scActive ??= ['group' => collect($scTabs)->first(static fn (array $tab): bool => request()->is(array_map(static fn (string $pages): string => "{$pages}*", $tab['holds'])))['key'] ?? null];
@endphp
<nav class="k-thumbs" aria-label="{{ translate('sections') }}">
    @foreach ($scTabs as $group)
        <a href="{{ $group['href'] }}" data-k-holds="{{ implode(' ', $group['holds']) }}" @if ($scActive['group'] === $group['key']) aria-current="page" @endif>
            <x-k.icon :name="$group['icon']" :size="20" /><span>{{ $group['label'] }}</span>
        </a>
    @endforeach
    <button type="button" data-k-more-places><x-k.icon name="more" :size="20" /><span>{{ translate('more') }}</span></button>
</nav>
