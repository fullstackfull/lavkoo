{{-- What the message says. $notification is null for a new one. --}}
@php $picture = $notification && !empty($notification['image']) ? getStorageImages(path: $notification->image_full_url, type: 'backend-basic') : null; @endphp
<x-k.part :title="translate('what_does_it_say')">
    <div class="k-part__fields">
        <x-k.field :label="translate('commerce_word_title')" for="notification-title" required :hint="translate('a_phone_shows_about_forty_letters_of_a_title')">
            <input type="text" name="title" id="notification-title" class="form-control" dir="auto" value="{{ $notification['title'] ?? old('title') }}" placeholder="{{ translate('new_notification') }}" required>
        </x-k.field>
        <x-k.field :label="translate('description')" for="notification-description" required>
            <textarea name="description" id="notification-description" class="form-control text-area-max-min" dir="auto" rows="4" required>{{ $notification['description'] ?? old('description') }}</textarea>
        </x-k.field>
    </div>
</x-k.part>
<x-k.part :title="translate('a_picture_with_it')" :lead="translate('it_may_also_go_without_one')">
    <x-k.drop class="upload-file" shape="2 / 1" :src="$picture">
        <input type="file" data-picture="notification" name="image" class="upload-file__input single_file_input" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}">
    </x-k.drop>
    <x-media-guide for="notification" />
</x-k.part>
