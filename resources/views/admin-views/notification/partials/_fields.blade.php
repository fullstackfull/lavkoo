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
@if ($leads->isReady())
    @php $chosen = $leads->chosenIn(link: $notification['link'] ?? null); @endphp
    <x-k.part :title="translate('what_does_it_open')" :lead="translate('a_tap_opens_this_page_in_the_app_and_in_a_browser')">
        <div class="k-part__fields">
            <x-k.field :label="translate('the_page')" for="notification-leads-to">
                <select name="leads_to" id="notification-leads-to" class="form-control">
                    @foreach ($leads::KINDS as $kind)
                        <option value="{{ $kind }}" @selected(old('leads_to', $chosen['kind']) === $kind)>{{ translate($leads->nameOf(kind: $kind)) }}</option>
                    @endforeach
                </select>
            </x-k.field>
            @foreach ($leads::FOUND_BY_NAME as $kind)
                <div data-k-when="leads_to={{ $kind }}" @if ($chosen['kind'] !== $kind) hidden @endif>
                    <x-k.field :label="translate($leads->nameOf(kind: $kind))" for="notification-leads-to-{{ $kind }}">
                        <x-k.pick :url="route('admin.notification.pages', ['kind' => $kind])" :says="translate('search_by_name')" :known="$chosen['kind'] === $kind && $chosen['reference'] ? ['id' => $chosen['reference'], 'name' => $chosen['label'] ?? $chosen['reference']] : null" only>
                            <input type="text" class="form-control" name="leads_to_one[{{ $kind }}]" id="notification-leads-to-{{ $kind }}" value="{{ $chosen['kind'] === $kind ? $chosen['reference'] : '' }}">
                        </x-k.pick>
                    </x-k.field>
                </div>
            @endforeach
            <div data-k-when="leads_to=collection" @if ($chosen['kind'] !== 'collection') hidden @endif>
                <x-k.field :label="translate('a_list_page')" for="notification-leads-to-collection">
                    <select name="leads_to_one[collection]" id="notification-leads-to-collection" class="form-control">
                        @foreach ($leads->collections() as $collection)
                            <option value="{{ $collection }}" @selected($chosen['reference'] === $collection)>{{ translate($collection) }}</option>
                        @endforeach
                    </select>
                </x-k.field>
            </div>
            @foreach (['search' => 'the_words_that_are_searched_for', 'url' => 'another_address'] as $kind => $says)
                <div data-k-when="leads_to={{ $kind }}" @if ($chosen['kind'] !== $kind) hidden @endif>
                    <x-k.field :label="translate($says)" for="notification-leads-to-{{ $kind }}">
                        <input type="text" class="form-control" dir="{{ $kind === 'url' ? 'ltr' : 'auto' }}" name="leads_to_one[{{ $kind }}]" id="notification-leads-to-{{ $kind }}" value="{{ $chosen['kind'] === $kind ? $chosen['reference'] : '' }}">
                    </x-k.field>
                </div>
            @endforeach
        </div>
    </x-k.part>
@endif
