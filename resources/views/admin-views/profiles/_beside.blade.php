{{-- The picture or film of one line. Pass $shown, $mayBe, $at and $of. --}}
@php($__id = "$of-beside-$at")
<details class="k-people__beside">
    <summary><x-k.icon name="image" :size="15" /> {{ $shown ? translate('its_picture_or_film') : translate('add_a_picture_or_a_film') }}</summary>
    <div>
        @if ($shown)@include('admin-views.profiles._beside-shown')@endif
        @if (array_intersect($mayBe, ['picture', 'film']))
            <div class="k-field">
                <label class="k-field__label" for="{{ $__id }}">{{ match (true) { !in_array('film', $mayBe, true) => translate('a_picture_they_upload'), !in_array('picture', $mayBe, true) => translate('a_film_they_upload'), default => translate('a_picture_or_a_short_film') } }}</label>
                <input type="file" class="form-control" data-picture="beside_product" id="{{ $__id }}" name="products[{{ $at }}][beside]" accept=".webp,.jpg,.jpeg,.png,.mp4,.webm" data-max-size="{{ getFileUploadMaxSize() }}">
                <x-media-guide for="beside_product" />
            </div>
        @endif
        @if (in_array('link', $mayBe, true))
            <div class="k-field">
                <label class="k-field__label" for="{{ $__id }}-link">{{ translate('or_the_address_of_a_film_on_youtube') }}</label>
                <input type="url" class="form-control" id="{{ $__id }}-link" name="products[{{ $at }}][beside_link]" maxlength="300" dir="ltr" placeholder="https://youtu.be/…">
            </div>
        @endif
        @if ($shown)<label class="k-people__without"><input type="checkbox" name="products[{{ $at }}][without_beside]" value="1"> {{ translate('take_the_picture_or_film_away') }}</label>@endif
    </div>
</details>
