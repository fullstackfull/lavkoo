{{--
    The optional phone-shaped image, offered the same way wherever one exists.

    A picture that reads on a wide storefront is often unreadable once the app draws it in a small
    tile, so the merchant may upload a second one for the apps. Leaving it empty is the normal case:
    the apps fall back to the web image, which is why removing one is safe and why the checkbox
    below exists at all — an upload field can only replace, never take away.

    Parameters:
      $picture       what it is a picture of: a purpose of config/media-specifications.php.
      $storedImage   the stored file name, or null. Decides whether the preview and the remove
                     checkbox are shown at all.
      $previewUrl    a resolved url for the preview, or null.
      $inputId       unique element id on this page.
      $hint          one line under the field saying where this image is used.
      $shape         optional shape of the place it is laid down in (default 1/1).
      $fit           cover for a photograph, contain for a mark.
--}}
@php
    $inputId ??= 'mobile-image';
    $kept = ($storedImage ?? null) ? ($previewUrl ?? '') : '';
@endphp
<x-k.field class="k-of-the-app" :label="translate('mobile_app_image')" :for="$inputId" :help="$hint ?? null">
    <x-slot:beside><small class="k-optional">{{ translate('optional') }}</small></x-slot:beside>
    <x-k.drop :shape="$shape ?? '1/1'" :src="$kept" :for="$inputId" :fit="$fit ?? 'cover'">
        <input type="file" data-picture="{{ $picture }}" name="mobile_image" id="{{ $inputId }}"
               class="upload-file__input single_file_input"
               data-max-size="{{ getFileUploadMaxSize() }}"
               accept="{{ getFileUploadFormats(skip: '.svg') }}">
    </x-k.drop>
    <x-media-guide :for="$picture" />
    @if ($storedImage ?? null)
        <label class="k-take-away" for="remove-{{ $inputId }}">
            <input class="form-check-input m-0" type="checkbox" name="remove_mobile_image" value="1" id="remove-{{ $inputId }}">
            {{ translate('remove_the_mobile_image_and_use_the_web_image') }}
        </label>
    @endif
</x-k.field>
