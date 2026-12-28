{{-- The doors of the shop beside each other, lit where a role opens them. $catalog; $held: the keys of the role. --}}
@php
    use App\Services\Marketplace\DoorsOfTheShop;

    $open = collect($catalog)->filter(fn (array $keys): bool => array_intersect($keys, $held) !== []);
@endphp
<span class="k-shopdoors" role="img" aria-label="{{ translate('doors_that_open') }}: {{ $open->keys()->map(fn (string $group): string => DoorsOfTheShop::door(group: $group)['name'])->implode(translate('list_comma') . ' ') }}">
    @foreach ($catalog as $group => $keys)
        <span @class(['k-archway', 'is-open' => $open->has($group)]) data-k-tip="{{ DoorsOfTheShop::door(group: $group)['name'] }}"><x-k.icon :name="DoorsOfTheShop::door(group: $group)['icon']" :size="17" /></span>
    @endforeach
</span>
