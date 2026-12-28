{{-- One place of the plan, drawn in the way the plan is used. --}}
@php
    use App\Services\Banner\BannersByTheirPlace;

    $spot = 'k-spot is-' . BannersByTheirPlace::slug(place: $place);
    $name = $bannerTypes[$place];
@endphp
@if ($as === 'choose')
    <label class="{{ $spot }}" style="--k-shape: {{ $places->shapeOf(place: $place) }}">
        <input class="visually-hidden" type="radio" form="k-of-no-form" name="k-place" value="{{ $place }}">
        <span class="k-spot__name">{{ $name }}</span>
    </label>
@elseif ($as === 'guide')
    <button type="button" class="{{ $spot }}" style="--k-shape: {{ $places->shapeOf(place: $place) }}" data-k-opens="k-place-{{ BannersByTheirPlace::slug(place: $place) }}" aria-controls="k-place-{{ BannersByTheirPlace::slug(place: $place) }}" aria-pressed="false">
        <span class="k-spot__name">{{ $name }}<bdi dir="ltr" class="k-num">{{ app(\App\Services\Media\MediaSpecifications::class)->forBannerType($place)->size() }}</bdi></span>
    </button>
@elseif ($as === 'seen')
    <span class="{{ $spot }}" data-k-spot="{{ $place }}" style="--k-shape: {{ $places->shapeOf(place: $place) }}">
        <img data-k-mirror-picture="banner" src="{{ $picture ?? '' }}" alt="" @if (empty($picture)) hidden @endif>
        <i class="k-spot__beside" aria-hidden="true"></i>
    </span>
@else
    @php $here = $window[$place]; @endphp
    @if ($here['seen'] || $here['off'])
        <a class="{{ $spot }}" style="--k-shape: {{ $places->shapeOf(place: $place) }}" @if (request('searchValue') === $place) aria-current="true" @endif
           href="{{ route('admin.banner.list', array_filter(['searchValue' => request('searchValue') === $place ? null : $place, 'market' => $market])) }}">
            @if ($here['seen'])<img src="{{ getStorageImages(path: $here['seen']->photo_full_url, type: 'backend-banner') }}" alt="" loading="lazy">@endif
            <span class="k-spot__name">{{ $name }}@if ($here['on'] > 1)<b class="k-num">{{ $here['on'] }}</b>@elseif (!$here['on'])<b>{{ translate('hidden') }}</b>@endif</span>
        </a>
    @else
        <button type="button" class="{{ $spot }} is-empty" style="--k-shape: {{ $places->shapeOf(place: $place) }}" data-k-make data-k-place="{{ $place }}" aria-label="{{ translate('hang_a_banner_here') }}: {{ $name }}">
            <span class="k-spot__name"><x-k.icon name="plus" :size="14" />{{ $name }}</span>
        </button>
    @endif
@endif
