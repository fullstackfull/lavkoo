{{-- From which side a language is read, seen as a small page of it. Given: $of, the ending of the ids; $reads, the answer that stands. --}}
<div class="k-choices k-reads" role="radiogroup" aria-label="{{ translate('Direction') }}">
    <div class="k-choice k-reads__one" dir="ltr">
        <input class="form-check-input" type="radio" name="direction" id="direction_left{{ $of }}" value="ltr" @checked($reads !== 'rtl')>
        <label for="direction_left{{ $of }}">{{ translate('Left_to_Right') }}</label>
        <span class="k-reads__page" aria-hidden="true"><i></i><i></i><i></i></span>
    </div>
    <div class="k-choice k-reads__one" dir="rtl">
        <input class="form-check-input" type="radio" name="direction" id="direction_right{{ $of }}" value="rtl" @checked($reads === 'rtl')>
        <label for="direction_right{{ $of }}">{{ translate('Right_to_Left') }}</label>
        <span class="k-reads__page" aria-hidden="true"><i></i><i></i><i></i></span>
    </div>
</div>
