@props([
    'title' => null,
    'count' => null,
    'searchPlaceholder' => null,
    'searchName' => 'search',
    'searchValue' => null,
    'searchable' => true,   // false where the page writes its own search, or has none
    'selectable' => false,
    'order' => null,        // the OrderOfAList of a list whose heads put it in order (x-k.sort): on a phone the heads are gone and one field stands for them
    'names' => [],          // what its columns are called there: ['amount' => 'المبلغ']
])
{{--
    The one collection surface, replacing 142 hand-rolled tables.

    Slots: `tabs` (saved views), `quick` (the filters that are asked for most, one
    press each), `filters` (applied chips), `bulk` (actions shown while rows are
    selected), default (the table), `pager`.

    Filter state belongs in the URL — the search field posts a plain GET so a
    filtered view stays shareable and bookmarkable, which the current offcanvas
    filters are not.
--}}
<div {{ $attributes->merge(['class' => 'k-card k-view']) }} @if ($selectable) data-k-selectable @endif>
    @isset($tabs)
        <div class="k-view__toolbar" style="padding-block-end:0">
            <nav class="k-tabs k-grow">{{ $tabs }}</nav>
        </div>
    @endisset

    <div class="k-view__toolbar">
        @if ($title)
            <h3 class="k-card__title">
                {{ $title }}
                @if ($count !== null)<span class="k-tab__count k-num">{{ $count }}</span>@endif
            </h3>
        @endif

        @if ($searchable)<form method="get" class="k-view__toolbar-grow" role="search">
            @foreach (request()->except([$searchName, 'page']) as $name => $asked)
                @foreach (Arr::wrap($asked) as $part => $value)
                    @php $key = is_array($asked) ? $name . '[' . $part . ']' : $name; @endphp
                    @if (is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
            @endforeach
            <div class="k-search">
                <x-k.icon name="search" :size="15" />
                <input type="search" class="k-input" name="{{ $searchName }}"
                       {{-- requestString, not request(): htmlspecialchars() rejects an array, so
                            `?searchValue[]=x` took down every list screen built on this component.
                            The hidden fields above already guard with is_scalar; this one did not. --}}
                       value="{{ $searchValue ?? requestString($searchName) }}"
                       placeholder="{{ $searchPlaceholder ?? translate('search') }}"
                       aria-label="{{ $searchPlaceholder ?? translate('search') }}">
            </div>
        </form>@endif

        @isset($quick)<nav class="k-view__quick" aria-label="{{ translate('Filter') }}">{{ $quick }}</nav>@endisset
        @isset($actions)<div class="k-row">{{ $actions }}</div>@endisset
    </div>

    @isset($filters)<div class="k-view__chips">{{ $filters }}</div>@endisset

    @isset($bulk)
        <div class="k-bulk" data-k-bulk hidden>
            <span class="k-bulk__count"><span data-k-bulk-count class="k-num">0</span> {{ translate('selected') }}</span>
            <div class="k-bulk__actions">{{ $bulk }}</div>
        </div>
    @endisset

    <div class="k-table-wrap">@if ($order && $names && $count !== 0)<x-k.sort-by :order="$order" :names="$names" class="k-sort-by--folded" />@endif{{ $slot }}</div>

    @isset($pager)<div class="k-pager">{{ $pager }}</div>@endisset
</div>
