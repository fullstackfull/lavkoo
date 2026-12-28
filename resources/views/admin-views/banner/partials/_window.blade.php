{{-- What a customer sees hanging in the shop now, one market at a time or all of them. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $kept = array_filter(['searchValue' => requestString('searchValue'), 'state' => $state]);
@endphp
<section class="k-pane k-night k-stage k-shopwindow">
    <header class="k-shopwindow__head">
        <h2 class="k-title">{{ translate('what_hangs_in_the_shop_now') }}</h2>
        @if (count($promotionMarkets->choices()) > 1)
            <nav class="k-segments" data-k-segments aria-label="{{ translate('markets') }}">
                <a href="{{ route('admin.banner.list', $kept) }}" @if ($market === null) aria-current="true" @endif>{{ translate('every_market') }}</a>
                @foreach ($promotionMarkets->choices() as $choice)
                    <a href="{{ route('admin.banner.list', ['market' => $choice, ...$kept]) }}" @if ($market === $choice) aria-current="true" @endif>{{ StorefrontChoice::nameOf($choice) }}</a>
                @endforeach
            </nav>
        @endif
    </header>
    @include('admin-views.banner.partials._plan', ['as' => 'window'])
</section>
