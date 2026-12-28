{{-- The line one writes on, at the thumb: files, the words, a smile and the lit button.
     $name of the text field, $kinds of files: rows of ['id', 'name', 'picture' => the guide, 'icon', 'title', 'accept', 'largest' in MB], $hasSmiles; the form around it is the page's. --}}
<ul class="lk-picks" data-lk-picks data-too-large="{{ translate('File_size_is_too_large') }}" data-word-remove="{{ translate('remove') }}"></ul>
<div class="lk-writes">
    <x-lk.button kind="round" icon="plus" :label="translate('add_a_picture_or_a_file')" data-lk-open="what-can-be-sent" />
    <textarea name="{{ $name }}" @if ($id ?? null) id="{{ $id }}" @endif rows="1" placeholder="{{ translate('write_your_message_here') }}" aria-label="{{ translate('write_your_message_here') }}"></textarea>
    @if ($hasSmiles ?? false)<x-lk.button kind="round" icon="smile" :label="translate('emoji')" id="trigger" :data-word-close="translate('close')" :data-words="json_encode(\App\Utils\WordsOfTheSmilePicker::all())" />@endif
    <button type="submit" id="msgSendBtn" class="lk-btn is-main lk-writes__send" aria-label="{{ translate('send') }}"><x-lk.icon name="send" directional /></button>
</div>
<x-lk.window id="what-can-be-sent" :title="translate('add_a_picture_or_a_file')">
    <div class="lk-sends">
        @foreach ($kinds as $kind)
            <div>
                <label class="lk-sends__kind">
                    <x-lk.icon :name="$kind['icon']" /><span>{{ $kind['title'] }}</span>
                    <input type="file" id="{{ $kind['id'] }}" name="{{ $kind['name'] }}[]" data-picture="{{ $kind['picture'] }}" data-largest="{{ $kind['largest'] }}" data-max-size="{{ $kind['largest'] }}" accept="{{ $kind['accept'] }}" multiple>
                </label>
                <x-media-guide :for="$kind['picture']" />
            </div>
        @endforeach
    </div>
</x-lk.window>
