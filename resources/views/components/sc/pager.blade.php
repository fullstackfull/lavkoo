@props(['paginator' => null, 'sizes' => [25, 50, 100]])
{{-- The foot of a list of the centre: which rows these are, how many stand on a page, and the way on. --}}
@use('App\Services\SellerCenter\Copy')
@if ($paginator && $paginator->total() > 0)
    <div {{ $attributes->merge(['class' => 'k-foot']) }}>
        <span class="sc-num k-foot__which">{{ Copy::line('showing_range', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</span>
        <form method="GET" class="k-foot__size">
            @foreach (request()->except(['size', 'page']) as $name => $value)
                @if (!is_array($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
            @endforeach
            <label for="k-rows-a-page">{{ translate('rows_per_page') }}</label>
            <select name="size" id="k-rows-a-page" class="k-input" data-k-sends>
                @foreach ($sizes as $size)
                    <option value="{{ $size }}" @selected((int) request('size', $paginator->perPage()) === $size)>{{ $size }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="k-btn k-btn--sm">{{ translate('show_them') }}</button></noscript>
        </form>
        @if ($paginator->hasPages())
            <nav class="k-foot__ways" aria-label="{{ translate('pages') }}">
                <a class="k-round" href="{{ $paginator->onFirstPage() ? '#' : $paginator->previousPageUrl() }}" aria-label="{{ translate('previous_page') }}" @if ($paginator->onFirstPage()) aria-disabled="true" tabindex="-1" @else rel="prev" @endif><x-k.icon name="chevron-start" :size="16" /></a>
                <span class="k-num">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
                <a class="k-round" href="{{ $paginator->hasMorePages() ? $paginator->nextPageUrl() : '#' }}" aria-label="{{ translate('next_page') }}" @if (!$paginator->hasMorePages()) aria-disabled="true" tabindex="-1" @else rel="next" @endif><x-k.icon name="chevron-end" :size="16" /></a>
            </nav>
        @endif
    </div>
@endif
