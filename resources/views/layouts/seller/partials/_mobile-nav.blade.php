@php
    use App\Services\SellerCenter\Shell;

    /* The four places a shop opens on a phone; one whose page has not shipped is left out. */
    $scTabs = array_values(array_filter([
        ['key' => 'home', 'label' => translate('nav_home'), 'icon' => 'home', 'href' => Shell::route('seller.home')],
        ['key' => 'orders', 'label' => translate('nav_orders'), 'icon' => 'orders', 'href' => Shell::route('seller.orders.index')],
        ['key' => 'operations', 'label' => translate('issues'), 'icon' => 'pulse', 'href' => Shell::route('seller.issues.index')],
        ['key' => 'inventory', 'label' => translate('nav_inventory'), 'icon' => 'layers', 'href' => Shell::route('seller.inventory.index')],
    ], static fn ($tab) => $tab['href'] !== null));
@endphp
<nav class="k-thumbs" aria-label="{{ translate('sections') }}">
    @foreach ($scTabs as $group)
        <a href="{{ $group['href'] }}" @if ($scActive['group'] === $group['key']) aria-current="page" @endif>
            <x-k.icon :name="$group['icon']" :size="20" /><span>{{ $group['label'] }}</span>
        </a>
    @endforeach
    <button type="button" data-k-more-places><x-k.icon name="more" :size="20" /><span>{{ translate('more') }}</span></button>
</nav>
