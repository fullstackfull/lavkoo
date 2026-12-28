{{-- The stars one gives: large, and the word for them under them. `id` tells several on one page apart, `rating` is what was given before. --}}
@php($__stars = [1 => 'poor', 2 => 'average', 3 => 'good', 4 => 'very_Good', 5 => 'excellent'])
<x-lk.area name="voices" />
<fieldset class="star-rating-form lk-rate">
    <legend>{{ $question ?? translate('rate_the_quality') }}</legend>
    <input class="rating" name="rating" value="{{ $rating ?: null }}" hidden>
    <div class="lk-rate__line">
        @foreach ($__stars as $index => $word)
            <input type="radio" id="st-{{ $id }}-{{ $index }}" value="{{ $index }}" name="star-radio" autocomplete="off" aria-label="{{ $index }} / 5, {{ translate($word) }}" @checked($rating === $index) required>
            <label for="st-{{ $id }}-{{ $index }}" aria-hidden="true"></label>
        @endforeach
    </div>
    <output id="result" class="lk-rate__word">{{ $rating ? translate($__stars[$rating]) : '' }}</output>
</fieldset>
@pushOnce('script', 'lk-rate')
    <span id="get-status-text" hidden data-poor="{{ translate('poor') }}" data-average="{{ translate('average') }}" data-good="{{ translate('good') }}" data-great="{{ translate('very_Good') }}" data-excellent="{{ translate('excellent') }}"></span>
    <script>
        'use strict';
        /* Several products of an order are reviewed on one page, each in a window of its own: what is chosen in one stays there. */
        $(document).on("change", ".star-rating-form input[name='star-radio']", function () {
            const form = $(this).closest(".star-rating-form"), words = $("#get-status-text");
            form.find("input[name=rating]").val(this.value);
            form.find("#result").text([words.data("poor"), words.data("average"), words.data("good"), words.data("great"), words.data("excellent")][this.value - 1]);
        });
    </script>
@endPushOnce
