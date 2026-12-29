@props(['paginator' => null, 'sizes' => [25, 50, 100]])
{{-- The foot of a list of the centre: which rows these are, how many stand on a page, and the pages. --}}
@if ($paginator && $paginator->total() > 0)
    <span class="k-pager__info">
        {{ translate('showing') }} <span class="k-num">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</span>
        {{ translate('of') }} <span class="k-num">{{ $paginator->total() }}</span>
    </span>
    <form method="GET" class="k-foot__size">
        @foreach (request()->except(['size', 'page']) as $name => $value)
            @if (!is_array($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
        @endforeach
        <label for="k-rows-a-page">{{ translate('rows_per_page') }}</label>
        <select name="size" id="k-rows-a-page" class="k-pick" data-k-sends>
            @foreach ($sizes as $size)
                <option value="{{ $size }}" @selected((int) request('size', $paginator->perPage()) === $size)>{{ $size }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="k-btn k-btn--sm">{{ translate('show_them') }}</button></noscript>
    </form>
    @if ($paginator->hasPages())<div>{!! $paginator->links() !!}</div>@endif
@endif
