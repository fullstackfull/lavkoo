{{-- One line of the carousel. Its place in the list is its place in the app. --}}
<li class="k-lines__line carousel-text-row">
    <input type="text" name="texts[]" class="form-control" dir="auto" value="{{ $text }}" placeholder="{{ translate('Enter_promotional_text') }}" aria-label="{{ translate('Enter_promotional_text') }}" maxlength="500">
    <button type="button" class="k-round k-round--sm" data-k-move="-1" title="{{ translate('move_up') }}" aria-label="{{ translate('move_up') }}"><x-k.icon name="chevron-up" :size="16" /></button>
    <button type="button" class="k-round k-round--sm" data-k-move="1" title="{{ translate('move_down') }}" aria-label="{{ translate('move_down') }}"><x-k.icon name="chevron-down" :size="16" /></button>
    <button type="button" class="k-round k-round--sm remove-carousel-text" title="{{ translate('Remove') }}" aria-label="{{ translate('Remove') }}"><x-k.icon name="trash" :size="15" /></button>
</li>
