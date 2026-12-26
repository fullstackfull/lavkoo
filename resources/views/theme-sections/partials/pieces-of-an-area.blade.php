{{-- One thing in an area of a container, or the buttons and the lines of a list that stand behind one another. --}}
@if ($kind === 'button')
    <div class="lk-buttons">
        @foreach ($pieces as $piece)
            <a class="ml-btn is-{{ $piece['settings']['style'] }}" data-tb-card="{{ $piece['id'] ?? '' }}" href="{{ $piece['settings']['link'] ?: '#' }}">{{ $piece['settings']['title'] }}</a>
        @endforeach
    </div>
@elseif ($kind === 'usp')
    <ul class="lk-area__list">
        @foreach ($pieces as $piece)
            <li data-tb-card="{{ $piece['id'] ?? '' }}">
                <span class="ml-usp__icon">
                    @if (!empty($piece['settings']['image']))<img src="{{ $piece['settings']['image'] }}" alt="" width="22" height="22" loading="lazy">@else @include('theme-sections.partials.usp-icon', ['icon' => $piece['settings']['icon']]) @endif
                </span>
                <span>
                    @if (!empty($piece['settings']['link']))<a href="{{ $piece['settings']['link'] }}">{{ $piece['settings']['title'] }}</a>@else<strong>{{ $piece['settings']['title'] }}</strong>@endif
                    @if (!empty($piece['settings']['subtitle']))<small>{{ $piece['settings']['subtitle'] }}</small>@endif
                </span>
            </li>
        @endforeach
    </ul>
@elseif ($kind === 'picture')
    @php $piece = $pieces->first(); @endphp
    <figure class="lk-area__picture" data-tb-card="{{ $piece['id'] ?? '' }}">
        @if (!empty($piece['settings']['link']))<a href="{{ $piece['settings']['link'] }}">@endif
            <span class="lk-area__frame">@include('theme-sections.partials.picture', ['card' => $piece['settings'], 'section' => $s])</span>
            @if (!empty($piece['settings']['title']))<figcaption>{{ $piece['settings']['title'] }}</figcaption>@endif
        @if (!empty($piece['settings']['link']))</a>@endif
    </figure>
@else
    @php $piece = $pieces->first(); @endphp
    <div class="lk-area__words" data-tb-card="{{ $piece['id'] ?? '' }}">
        @if (!empty($piece['settings']['title']))<h3>{{ $piece['settings']['title'] }}</h3>@endif
        @if (!empty($piece['settings']['content']))<p>{{ $piece['settings']['content'] }}</p>@endif
    </div>
@endif
