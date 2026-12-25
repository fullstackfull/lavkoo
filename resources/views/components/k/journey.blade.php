@props([
    'title' => null,
    'total' => null,
    'steps',          // the way an order goes, in its order: [['label' =>, 'count' =>, 'href' =>], …]
    'exits' => [],    // where an order leaves that way: the same shape
])
<section {{ $attributes->merge(['class' => 'k-journey']) }}>
    @if ($title)
        <header class="k-journey__head">
            <h2 class="k-journey__title">{{ $title }}</h2>
            @if ($total !== null)<span class="k-num k-journey__total">{{ $total }}</span>@endif
        </header>
    @endif
    <div class="k-journey__body">
        <ol class="k-journey__steps">
            @foreach ($steps as $step)
                <li>
                    <a href="{{ $step['href'] }}" class="k-journey__step{{ (int) $step['count'] > 0 ? '' : ' is-empty' }}">
                        <span class="k-journey__count k-num">{{ $step['count'] }}</span>
                        <span class="k-journey__label">{{ $step['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
        @if ($exits)
            <ul class="k-journey__exits">
                @foreach ($exits as $exit)
                    <li>
                        <a href="{{ $exit['href'] }}">
                            <span>{{ $exit['label'] }}</span>
                            <span class="k-num">{{ $exit['count'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
