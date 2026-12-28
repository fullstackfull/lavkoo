{{-- The category as the shop shows it, filled by the picture and the name while they are given, and its place among those beside it, which moves with its number.
     Pass $height, $category (null for a new one) and $neighbours. --}}
@php
    $category ??= null;
    $picture = $category ? getStorageImages(path: $category->icon_full_url, type: 'backend-category') : '';
@endphp
<x-k.look class="k-its-arch">
    <div class="k-its-arch__stand">
        @if ($height === 1)<p class="k-its-arch__above" data-k-mirror="parent_id" data-k-empty="{{ translate('main_Category') }}" dir="auto"></p>
        @elseif ($height === 2 && !$category)<p class="k-its-arch__above" data-k-mirror="parent_id" data-k-empty="{{ translate('Sub_Category') }}" dir="auto"></p>
        @elseif ($height === 2)<p class="k-its-arch__above" dir="auto">{{ $category->parent?->defaultname }}</p>@endif
        <span class="k-its-arch__arch">
            <x-k.icon name="image" :size="28" />
            <img src="{{ $picture }}" alt="" data-k-mirror-picture="image" @if (!$picture) hidden @endif>
        </span>
        <strong data-k-mirror="name" data-k-empty="{{ translate('its_name') }}" dir="auto"></strong>
    </div>
    <div class="k-its-place" data-k-its-place="{{ $height === 0 ? '' : 'parent_id' }}" @if ($height === 2 && $category) data-k-under="{{ $category['parent_id'] }}" @endif>
        <h3>{{ translate('its_place_among_the_others') }}</h3>
        <ol>
            <li class="is-it" data-k-order="{{ $category['priority'] ?? '' }}"><i><img src="{{ $picture }}" alt="" data-k-mirror-picture="image" @if (!$picture) hidden @endif></i><span data-k-mirror="name" data-k-empty="{{ translate('its_name') }}" dir="auto"></span></li>
            @foreach ($neighbours as $neighbour)
                @continue($category && $neighbour['id'] === $category['id'])
                <li data-k-order="{{ $neighbour['priority'] }}" data-k-of="{{ $neighbour['parent_id'] }}" @if ($height > 0) hidden @endif><i>@if ($picture = category_icon_url($neighbour))<img src="{{ $picture }}" alt="" loading="lazy">@endif</i><span dir="auto">{{ $neighbour['defaultname'] }}</span></li>
            @endforeach
        </ol>
    </div>
</x-k.look>
