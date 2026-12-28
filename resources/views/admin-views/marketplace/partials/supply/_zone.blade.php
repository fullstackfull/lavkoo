@php
    use App\Services\Storefront\StorefrontChoice;

    $isActive = $z->status === 'active';
    $isFound = ($preview['result']['zone']->id ?? null) === $z->id;
    $isAlwaysFree = $z->free_over !== null && (float) $z->free_over <= 0;
@endphp
<li @class(['k-zone', 'is-off' => ! $isActive, 'is-found' => $isFound, 'is-rest' => empty($z->countries)])>
    <div class="k-zone__place">
        <h3><bdi>{{ $z->name }}</bdi>@unless ($isActive)<span>{{ translate('switched_off') }}</span>@endunless</h3>
        <ul>
            @forelse ($served[$z->id] as $country)
                <li @class(['is-unmet' => ! $country['isMet']])>@if ($country['market'])<x-k.flag :market="$country['market']" :size="18" />@endif<bdi>{{ $country['name'] }}</bdi></li>
            @empty
                <li><x-k.icon name="globe" :size="16" />{{ translate('rest_of_world') }}</li>
            @endforelse
            @if (! empty($z->regions))<li class="is-only">{{ translate('only_in') }}: <bdi>{{ implode(', ', $z->regions) }}</bdi></li>@endif
        </ul>
        @if (collect($served[$z->id])->contains('isMet', false))
            <p class="k-zone__unmet"><x-k.icon name="alert" :size="16" />{{ translate('addresses_name_the_country_in_full_so_no_parcel_falls_here') }}</p>
        @endif
    </div>
    <div class="k-zone__cost">
        @if ($isAlwaysFree)
            <strong>{{ translate('free') }}</strong><small>{{ translate('for_every_order') }}</small>
        @else
            <strong class="k-num">{{ amountWithCode(amount: $z->base_cost, currencyCode: getCurrencyCode()) }}</strong>
            @if ((float) $z->per_kg_cost > 0)<small>{{ translate('and_for_each_kg') }}: <span class="k-num">{{ amountWithCode(amount: $z->per_kg_cost, currencyCode: getCurrencyCode()) }}</span></small>@endif
            @if ($z->free_over !== null)<small>{{ translate('free_over') }}: <span class="k-num">{{ amountWithCode(amount: $z->free_over, currencyCode: getCurrencyCode()) }}</span></small>@endif
        @endif
    </div>
    <form action="{{ route('admin.marketplace.shipping-zones.destroy', $z->id) }}" method="post">
        @csrf @method('DELETE')
        <button class="k-round k-round--small" data-k-sure="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $z->name }}"><x-k.icon name="trash" :size="17" /></button>
    </form>
</li>
