<button type="button" class="k-btn k-btn--secondary" data-k-drawer-open="k-asks" aria-haspopup="dialog">
    <x-k.icon name="filter" :size="15" /> {{ translate('Filter') }}
    @if ($narrowed = count($filters->chips()))<span class="k-count k-num">{{ $narrowed }}</span>@endif
</button>
