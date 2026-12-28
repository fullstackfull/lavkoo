@props(['shape' => '1/1', 'src' => null, 'default' => null, 'for' => null, 'fit' => 'cover', 'round' => false, 'canBeRemoved' => false, 'alt' => ''])
{{-- The place a picture is laid down in, in the shape of the picture that is asked for ("2/1"). The slot is the raw field of the page:
     <input type="file" class="upload-file__input single_file_input" name="…" accept="…" data-max-size="…">. $src is what is kept now, $default what a reset brings back.
     The classes upload-file* are the hooks of single-image-upload.js, which shows the picture that was chosen. --}}
<div {{ $attributes->merge(['class' => 'upload-file k-drop' . ($round ? ' k-drop--round' : '') . ($fit === 'contain' ? ' k-drop--whole' : '')]) }} style="--k-shape: {{ $shape }}">
    {{ $slot }}
    <label class="upload-file__wrapper k-drop__place" @if ($for) for="{{ $for }}" @endif>
        <span class="upload-file-textbox k-drop__ask">
            <x-k.icon name="image" :size="24" />
            <b>{{ translate('choose_a_picture') }}</b>
            <span>{{ translate('or_drop_it_here') }}</span>
        </span>
        <img class="upload-file-img" loading="lazy" src="{{ $src }}" data-default-src="{{ $default ?? $src }}" alt="{{ $alt }}">
    </label>
    <div class="overlay k-drop__ways">
        <button type="button" class="k-round k-round--small view_btn" aria-label="{{ translate('look_at_the_picture') }}"><x-k.icon name="eye" :size="17" /></button>
        <button type="button" class="k-round k-round--small edit_btn" aria-label="{{ translate('change_the_picture') }}"><x-k.icon name="edit" :size="17" /></button>
        @if ($canBeRemoved)
            <button type="button" class="k-round k-round--small remove_btn" aria-label="{{ translate('remove_the_picture') }}"><x-k.icon name="trash" :size="17" /></button>
        @endif
    </div>
</div>
