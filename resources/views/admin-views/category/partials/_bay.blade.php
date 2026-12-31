{{-- One arch of the arcade: a main category with its picture, its place in the order, what is in it, and whether the home page shows it. --}}
@php
    $picture = getStorageImages(path: $category->icon_full_url, type: 'backend-category');
    $name = $category['defaultname'];
@endphp
<li class="k-bay">
    <a class="k-bay__arch" href="{{ route('admin.category.update', ['id' => $category['id']]) }}" aria-label="{{ translate('Edit') }}: {{ $name }}">
        <img src="{{ $picture }}" alt="" loading="lazy">
        <b class="k-bay__key k-num" data-k-tip="{{ translate('priority') }}">{{ $category['priority'] }}</b>
    </a>
    <div class="k-bay__foot">
        <h3 class="k-bay__name"><span dir="auto">{{ $name }}</span> <small class="k-num" data-k-tip="{{ translate('ID') }}">#{{ $category['id'] }}</small></h3>
        <p class="k-bay__holds">
            <span>{{ translate('products') }}: <b class="k-num">{{ number_format($category['product_count']) }}</b></span>
            @if ($category['childes_count'])<a href="{{ route('admin.sub-category.view', ['categories' => [$category['id']]]) }}">{{ translate('sub_Categories') }}: <b class="k-num">{{ $category['childes_count'] }}</b></a> @endif
        </p>
        @if ($categoryWiseTax)
            <p class="k-bay__tax">
                @forelse ($category->taxVats as $item)
                    <span><bdi>{{ $item?->tax?->name }}</bdi> <b class="k-num">{{ percentInFigures(figure: $item?->tax?->tax_rate ?? 0) }}</b></span>
                @empty
                    <span>{{ translate('no_tax_is_set') }}</span>
                @endforelse
            </p>
        @endif
        <div class="k-bay__ways">
            @include('admin-views.category.partials._switch', ['of' => 'home_status', 'word' => translate('seen_on_the_home_page')])
            <a class="k-round k-round--small" href="{{ route('admin.category.update', ['id' => $category['id']]) }}" aria-label="{{ translate('Edit') }}" data-k-tip="{{ translate('Edit') }}"><x-k.icon name="edit" :size="16" /></a>
            @include('admin-views.category.partials._leave', ['products' => $category['product_count'], 'subs' => $category['childes_count'], 'thirds' => $thirdsUnder[$category['id']] ?? 0, 'picture' => $picture, 'above' => null])
        </div>
        @if (getWebConfig(name: 'auction_feature_status'))
            <div class="k-bay__ways">@include('admin-views.category.partials._switch', ['of' => 'auction_home_status', 'word' => translate('Auction')])</div>
        @endif
    </div>
</li>
