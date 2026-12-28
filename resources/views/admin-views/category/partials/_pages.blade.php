<div class="k-pager">
    @if ($categories->total() > 0)
        <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $categories->firstItem() }}–{{ $categories->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $categories->total() }}</span></span>
    @endif
    <div>{!! $categories->appends(request()->except('page'))->links() !!}</div>
</div>
