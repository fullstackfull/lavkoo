{{-- The two pictures of a profile. Pass $profile and $card, where the addresses of the pictures stand. --}}
<div class="k-people__pictures">
    @foreach (['avatar' => [translate('picture_of_the_card'), '4/5', 'profile_portrait'], 'cover' => [translate('wide_picture'), '16/9', 'profile_cover']] as $place => [$label, $shape, $purpose])
        <div>
            <span class="k-field__label">{{ $label }}</span>
            <x-k.drop :shape="$shape" :for="$place" :src="$profile->getAttribute($place) ? $card[$place] : ''">
                <input type="file" data-picture="{{ $purpose }}" class="upload-file__input single_file_input" id="{{ $place }}" name="{{ $place }}" accept=".jpg,.jpeg,.png,.webp" data-max-size="{{ getFileUploadMaxSize() }}">
            </x-k.drop>
            <x-media-guide :for="$purpose" />
            @if ($profile->getAttribute($place))<label class="k-people__without"><input type="checkbox" name="without_{{ $place }}" value="1"> {{ translate('take_this_picture_away') }}</label>@endif
        </div>
    @endforeach
</div>
