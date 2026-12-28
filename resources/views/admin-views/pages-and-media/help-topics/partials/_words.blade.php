{{-- What one question is made of. $help is null for a new one. --}}
@php
    $of = $help['id'] ?? 'new';
    $places = max(15, (int) ($help['ranking'] ?? 1));
@endphp
<div class="k-qa__words">
    <x-k.field :label="translate('the_question')" :for="'faq-question-' . $of" required :error="$help ? null : $errors->first('question')">
        <input type="text" class="form-control" id="faq-question-{{ $of }}" name="question" dir="auto" value="{{ $help['question'] ?? old('question') }}"
               @if ($ofSellers ?? false) maxlength="50" @endif data-required-msg="{{ translate('question_field_is_required') }}" placeholder="{{translate('type_Question')}}" required>
    </x-k.field>
    <x-k.field :label="translate('its_place')" :for="'faq-ranking-' . $of" :help="translate('place_1_is_read_first_two_of_one_place_stand_in_the_order_they_were_written')">
        <select class="form-select" id="faq-ranking-{{ $of }}" name="ranking">
            @for($i = 1; $i <= $places; $i++)
                <option value="{{ $i }}" @selected((int) ($help['ranking'] ?? old('ranking', 1)) === $i)>{{ $i }}</option>
            @endfor
        </select>
    </x-k.field>
    <x-k.field :label="translate('the_answer')" :for="'faq-answer-' . $of" required :error="$help ? null : $errors->first('answer')" class="is-whole">
        <textarea class="form-control" id="faq-answer-{{ $of }}" name="answer" dir="auto" rows="4"
                  @if ($ofSellers ?? false) maxlength="150" @endif data-required-msg="{{ translate('answer_field_is_required') }}" placeholder="{{translate('type_Answer')}}" required>{{ $help['answer'] ?? old('answer') }}</textarea>
    </x-k.field>
</div>
