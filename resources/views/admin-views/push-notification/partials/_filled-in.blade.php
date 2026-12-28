{{-- What can be put into the text of a stop: a touch writes it where the cursor stands. --}}
<p class="k-stop__braces" role="status" hidden></p>
@if ($one['words'] !== [])
    <div class="k-stop__words" role="group" aria-label="{{ translate('put_into_the_text') }}">
        <span>{{ translate('put_into_the_text') }}</span>
        @foreach ($one['words'] as $brace => $word)
            <button type="button" class="k-stop__word" data-k-put="{{ $brace }}" data-k-sample="{{ $word['sample'] }}" title="{{ $brace }}"><x-k.icon name="plus" :size="13" />{{ $word['name'] }}</button>
        @endforeach
    </div>
@else
    <p class="k-stop__note">{{ translate('this_message_is_sent_word_for_word') }}</p>
@endif
@if ($one['waits'])
    <p class="k-stop__note">{{ translate('this_message_is_not_sent_yet') }}</p>
@endif
