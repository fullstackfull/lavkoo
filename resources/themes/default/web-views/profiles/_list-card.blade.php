{{-- A list of products of somebody, as one card. Pass $one: list, by, address and pictures (ProfileSections). --}}
<a class="lk-list" href="{{ $one['address'] }}">
    <span class="lk-list__goods is-{{ count($one['pictures']) }}" aria-hidden="true">@foreach ($one['pictures'] as $picture)<img src="{{ $picture }}" alt="" loading="lazy" decoding="async">@endforeach</span>
    <b class="lk-list__name"><bdi>{{ $one['list']->heading() }}</bdi></b>
    <span class="lk-list__by"><bdi>{{ $one['by']->displayName() }}</bdi><small>{{ countOf(of: 'product', count: $one['list']->products->count()) }}</small></span>
</a>
