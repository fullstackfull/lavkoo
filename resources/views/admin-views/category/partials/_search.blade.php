<form action="{{ url()->current() }}" method="GET" role="search" class="k-tree-search">
    @if ($under ?? null)<input type="hidden" name="under" value="{{ $under['id'] }}">@endif
    <div class="k-search">
        <x-k.icon name="search" :size="15" />
        <input type="search" name="searchValue" class="k-input" value="{{ requestString('searchValue') }}" placeholder="{{ translate('search_by_category') }}" aria-label="{{ translate('search_by_category') }}">
    </div>
    {{ $slot ?? '' }}
</form>
