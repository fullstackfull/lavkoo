{{-- The places of the shop as stops on a road: beside each other (cards) or one under the other (list), each with where it is, when it is open and how to get there. --}}
@php $__places = array_filter(array_map(static fn (array $branch): array => $branch['settings'] ?? [], $rawBlocks), static fn (array $branch): bool => !empty($branch['title'])); @endphp
@if (count($__places))
    @include('theme-sections.partials.heading')
    <ol class="ml-branches {{ ($s['style'] ?? 'cards') === 'list' ? 'ml-branches--list' : 'ml-grid' }}">
        @foreach ($__places as $branch)
            <li class="ml-branch ml-reveal" data-delay="{{ $loop->index % 6 }}">
                <span class="ml-branch__stop" aria-hidden="true"><x-lk.icon name="pin" size="20" /></span>
                <div class="ml-branch__where"><h3>{{ $branch['title'] }}</h3>@if (!empty($branch['address']))<p>{{ $branch['address'] }}</p>@endif</div>
                @if (!empty($branch['hours']) || !empty($branch['phone']))
                    <div class="ml-branch__when">
                        @if (!empty($branch['hours']))<p><x-lk.icon name="clock" />{{ $branch['hours'] }}</p>@endif
                        @if (!empty($branch['phone']))<p><x-lk.icon name="phone" /><a href="tel:{{ preg_replace('/[^+0-9]/', '', $branch['phone']) }}"><bdi dir="ltr">{{ $branch['phone'] }}</bdi></a></p>@endif
                    </div>
                @endif
                @if (!empty($branch['link']))<a class="ml-branch__way" href="{{ $branch['link'] }}" target="_blank" rel="noopener"><x-lk.icon name="route" />{{ translate('open_in_maps') }}</a>@endif
            </li>
        @endforeach
    </ol>
    {!! app(\App\Services\Seo\WhatAPageTellsAMachine::class)->ofThePlaces(places: $__places) !!}
@endif
