{{-- One person or shop as a card. Expects $card (ProfileCard::of) and $look (ProfileCard::look); every mark of the look comes from a closed list. The whole card is one link. --}}
@php
    $__card = $look['card'];
    $__name = '<a class="lk-pc__go" href="' . e($card['url']) . '"><bdi>' . e($card['name']) . '</bdi></a>';
    $__facts = sideBySide([$card['goods'] ? translate('products') . ': ' . number_format($card['goods']) : null, $card['followers'] ? translate('followers') . ': ' . number_format($card['followers']) : null]);
    $__networks = $card['networks_on_card'] ? array_slice($card['networks'], 0, 3) : [];
@endphp
<article class="lk-pc is-{{ $__card }}" data-pc-shape="{{ $look['shape'] }}" data-pc-ground="{{ $look['ground'] }}" data-pc-align="{{ $look['align'] }}" @if ($look['scale'] != 1) style="--pc-scale:{{ $look['scale'] }}" @endif>
    @switch($__card)
        @case('store_logo')
            <span class="lk-pc__awning" aria-hidden="true"></span>
            @include('web-views.profiles._picture', ['class' => 'lk-pc__sign', 'width' => 148, 'height' => 112])
            <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
            @if ($card['type_name'])<p class="lk-pc__what">{{ $card['type_name'] }}</p>@endif
            @if ($__facts)<p class="lk-pc__facts">{{ $__facts }}</p>@endif
            @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
            <span class="lk-btn is-quiet is-small lk-pc__way" aria-hidden="true">{{ translate('see_the_page') }}</span>
            @break
        @case('circular_story')
            <span class="lk-pc__ring">@include('web-views.profiles._picture', ['class' => 'lk-pc__face', 'width' => 160, 'height' => 160])</span>
            <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
            @if ($card['type_name'])<p class="lk-pc__what">{{ $card['type_name'] }}</p>@endif
            @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
            @break
        @case('product_showcase')
            <div class="lk-pc__head">
                @include('web-views.profiles._picture', ['class' => 'lk-pc__face', 'width' => 72, 'height' => 72])
                <div class="lk-pc__said">
                    <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
                    <p class="lk-pc__what">{{ sideBySide([$card['type_name'], $__facts]) }}</p>
                    @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
                </div>
            </div>
            @include('web-views.profiles._faces')
            @break
        @case('expandable')
            <details class="lk-pc__fold">
                <summary>
                    @include('web-views.profiles._picture', ['class' => 'lk-pc__face', 'width' => 72, 'height' => 72])
                    <span class="lk-pc__said"><strong class="lk-pc__name"><bdi>{{ $card['name'] }}</bdi>&nbsp;@include('web-views.profiles._verified')</strong>@if ($card['type_name'])<span class="lk-pc__what">{{ $card['type_name'] }}</span>@endif</span>
                    <x-lk.icon name="chevron-down" size="20" class="lk-pc__on" />
                </summary>
                @if ($card['headline'])<p class="lk-pc__line"><bdi>{{ $card['headline'] }}</bdi></p>@endif
                @if ($card['about'])<p class="lk-pc__about" dir="auto">{{ Str::limit($card['about'], 220) }}</p>@endif
                @if ($__facts)<p class="lk-pc__facts">{{ $__facts }}</p>@endif
                @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
                <a class="lk-btn is-quiet is-small" href="{{ $card['url'] }}">{{ translate('see_the_page') }}</a>
            </details>
            @break
        @case('featured_campaign')
            @include('web-views.profiles._picture', ['class' => 'lk-pc__cover', 'wide' => true, 'width' => 900, 'height' => 600])
            <div class="lk-pc__said">
                @if ($card['type_name'])<p class="lk-pc__what">{{ $card['type_name'] }}</p>@endif
                <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
                @if ($card['headline'])<p class="lk-pc__line"><bdi>{{ $card['headline'] }}</bdi></p>@endif
                @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
                @include('web-views.profiles._faces')
                <span class="lk-btn is-small lk-pc__way" aria-hidden="true">{{ translate('see_the_page') }}</span>
            </div>
            @break
        @case('full_cover')
        @case('editorial')
            @include('web-views.profiles._picture', ['class' => 'lk-pc__cover', 'wide' => true, 'width' => 480, 'height' => 640])
            <div class="lk-pc__said">
                @if ($card['type_name'])<p class="lk-pc__what">{{ $card['type_name'] }}</p>@endif
                <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
                @if ($card['headline'])<p class="lk-pc__line"><bdi>{{ $card['headline'] }}</bdi></p>@endif
                @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
            </div>
            @break
        @case('luxury_creator')
            @include('web-views.profiles._picture', ['class' => 'lk-pc__niche', 'width' => 400, 'height' => 500])
            <div class="lk-pc__said">
                @if ($card['type_name'])<p class="lk-pc__what">{{ $card['type_name'] }}</p>@endif
                <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
                @if ($card['headline'])<p class="lk-pc__line"><bdi>{{ $card['headline'] }}</bdi></p>@endif
                @if ($__facts)<p class="lk-pc__facts">{{ $__facts }}</p>@endif
                @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
            </div>
            @break
        @case('minimal')
        @case('horizontal_compact')
            @include('web-views.profiles._picture', ['class' => 'lk-pc__face', 'width' => 72, 'height' => 72])
            <div class="lk-pc__said">
                <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
                <p class="lk-pc__what">{{ sideBySide([$card['type_name'], $__facts]) }}</p>
                @if ($__card === 'minimal' && $card['headline'])<p class="lk-pc__line"><bdi>{{ $card['headline'] }}</bdi></p>@endif
                @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
            </div>
            <x-lk.icon name="chevron-end" size="20" directional class="lk-pc__on" />
            @break
        @default
            {{-- The portrait, and the same with the mark of a film for whoever has one. --}}
            <div class="lk-pc__stand">
                @include('web-views.profiles._picture', ['class' => 'lk-pc__portrait', 'width' => 400, 'height' => 500])
                @if ($__card === 'video_profile' && $card['video'])<span class="lk-pc__film" role="img" aria-label="{{ translate('has_a_video') }}"><x-lk.icon name="play" size="24" /></span>@endif
            </div>
            <div class="lk-pc__said">
                <h2 class="lk-pc__name">{!! $__name !!}&nbsp;@include('web-views.profiles._verified')</h2>
                @if ($card['type_name'])<p class="lk-pc__what">{{ $card['type_name'] }}</p>@endif
                @if ($__facts)<p class="lk-pc__facts">{{ $__facts }}</p>@endif
                @include('web-views.profiles._networks', ['card' => ['networks' => $__networks], 'class' => 'is-on-a-card'])
            </div>
    @endswitch
</article>
