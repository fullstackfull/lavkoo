{{-- A shop, in the line or beside it. Only a shop that stands in the line is sent, and it is sent in its place. --}}
<li data-k-shop="{{ $shop['name'] }}">
    <input type="hidden" name="vendor_priorities_id[]" value="{{ $shop['id'] }}" @disabled(!$stands)>
    <img src="{{ $shop['picture'] }}" alt="">
    <b dir="auto">{{ $shop['name'] }}</b>
    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-k-queue-move="-1" aria-label="{{ translate('move_up') }}: {{ $shop['name'] }}"><x-k.icon name="chevron-up" :size="16" /></button>
    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-k-queue-move="1" aria-label="{{ translate('move_down') }}: {{ $shop['name'] }}"><x-k.icon name="chevron-down" :size="16" /></button>
    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-k-queue-out aria-label="{{ translate('take_out_of_the_line') }}: {{ $shop['name'] }}"><x-k.icon name="close" :size="16" /></button>
    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-k-queue-in aria-label="{{ translate('put_in_the_line') }}: {{ $shop['name'] }}"><x-k.icon name="plus" :size="16" /></button>
</li>
