{{-- What the shop stands for, one point beside the other: on panes, open on the ground, or on the dark pane of the house. --}}
@php
    $uspStyle = $s['style'] ?? 'boxed';
    $boxed = !in_array($uspStyle, ['plain', 'dark'], true);
@endphp
@if (count($blocks))
    <div class="ml-grid ml-usps {{ $uspStyle === 'dark' ? 'ml-usp-dark' : '' }}{{ empty($s['columns_mobile']) ? ' is-pairs' : '' }}" @if ($uspStyle === 'dark') data-lk-scheme="dark" @endif>
        @foreach ($blocks as $card)
            <div class="ml-reveal">
                <a class="ml-usp {{ $boxed ? 'is-boxed' : '' }}" @if ($card['link']) href="{{ $card['link'] }}" @endif>
                    <span class="ml-usp__icon">
                        @if (!empty($card['image']))
                            <img src="{{ $card['image'] }}" alt="" width="28" height="28" loading="lazy" decoding="async">
                        @else
                            @include('theme-sections.partials.usp-icon', ['icon' => $card['icon'] ?? 'shipping'])
                        @endif
                    </span>
                    <span class="ml-usp__words">
                        <strong>{{ $card['title'] }}</strong>
                        @if (!empty($card['subtitle']))<span>{{ $card['subtitle'] }}</span>@endif
                    </span>
                </a>
            </div>
        @endforeach
    </div>
@endif
