{{-- What can be put into the text of a stop: a touch writes it where the cursor stands. --}}
<p class="k-stop__braces" role="status" hidden></p>
@if ($one['words'] !== [])
    <div class="k-stop__words" role="group" aria-label="{{ translate('put_into_the_text') }}">
        <span>{{ translate('put_into_the_text') }}</span>
        @foreach ($one['words'] as $brace => $word)
            <button type="button" class="k-stop__word" data-k-put="{{ $brace }}" data-k-sample="{{ $word['sample'] }}" title="{{ $brace }}"><x-k.icon name="plus" :size="13" />{{ $word['name'] }}</button>
        @endforeach
        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-bs-toggle="modal" data-bs-target="#docsModal" title="{{ translate('what_can_be_filled_in') }}" aria-label="{{ translate('what_can_be_filled_in') }}"><x-k.icon name="help" :size="17" /></button>
    </div>
@else
    <p class="k-stop__note">{{ translate('this_message_is_sent_word_for_word') }}</p>
@endif
@if ($one['waits'])
    <p class="k-stop__note">{{ translate('this_message_is_not_sent_yet') }}</p>
@endif
