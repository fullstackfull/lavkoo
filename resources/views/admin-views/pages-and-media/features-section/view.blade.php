@extends('layouts.admin.app')

@section('title', translate('features_Section'))

@section('content')
    <x-k.area name="pages" script />
    @php
        $kept = settingRowList($featuresSectionBottom);
    @endphp
    <div class="content container-fluid">
        <x-k.page-header :title="translate('features_Section')" :subtitle="translate('small_cards_with_a_sign_a_name_and_a_line_of_text')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="plus" id="add-this-features-card-bottom" data-k-another>{{ translate('a_new_card') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.pages-and-media._pages-and-media-inline-menu')

        <x-k.word class="k-features__word">{{ translate('no_page_of_the_shop_draws_these_cards_at_present_for_the_signs_customers_do_see_use_our_commitments_or_the_theme_editor') }}</x-k.word>

        <form action="{{ route('admin.pages-and-media.features-section.submit') }}" method="POST"
              enctype="multipart/form-data">
            @csrf
            <ul class="k-features" id="features-Section-bottom-row" data-k-features>
                @foreach ($kept as $key => $item)
                    @php
                        $imageArray = [
                            'image_name' => is_array($item['icon'] ?? null) ? ($item['icon']['image_name'] ?? '') : ($item['icon'] ?? ''),
                            'storage' => is_array($item['icon'] ?? null) ? ($item['icon']['storage'] ?? 'public') : 'public',
                        ];
                        $imagePath = storageLink('banner', $imageArray['image_name'], $imageArray['storage']);
                    @endphp
                    <li class="k-pane k-feature">
                        <img src="{{ getStorageImages(path: $imagePath, type: 'backend-basic') }}" alt="" loading="lazy">
                        <div>
                            <h2 dir="auto">{{ $item['title'] }}</h2>
                            <p dir="auto">{{ $item['subtitle'] }}</p>
                        </div>
                        <button type="button" class="k-round k-round--small remove_icon_box_with_titles" data-title="{{ $item['title'] }}" data-subtitle="{{ $item['subtitle'] }}" aria-label="{{ translate('Delete') }}: {{ $item['title'] }}" data-k-tip="{{ translate('Delete') }}"><x-k.icon name="trash" :size="17" /></button>
                    </li>
                @endforeach
            </ul>
            @if (count($kept) === 0)
                <section class="k-pane" data-k-features-none>
                    <x-k.empty scene="shelf" :title="translate('there_is_no_card_yet')">
                        <x-slot:action><x-k.button data-k-another>{{ translate('a_new_card') }}</x-k.button></x-slot:action>
                    </x-k.empty>
                </section>
            @endif
            <div data-k-features-save hidden>
                <x-k.save making>
                    <button type="submit" class="btn btn-primary">{{ translate('save_the_new_cards') }}</button>
                </x-k.save>
            </div>
        </form>
    </div>

    <template id="k-feature-new">
        <li class="k-pane k-feature k-feature--new">
            <x-k.drop fit="contain" src="">
                <input type="file" data-picture="promise_icon" name="features_section_bottom_icon[]" class="upload-file__input single_file_input" aria-label="{{ translate('upload_icon') }}" accept=".webp, .jpg, .png, .jpeg, .gif">
            </x-k.drop>
            <div>
                <x-k.field :label="translate('Title')" required>
                    <input type="text" class="form-control" name="features_section_bottom[title][]" value="" dir="auto" required aria-label="{{ translate('Title') }}" placeholder="{{ translate('type_your_title_text') }}">
                </x-k.field>
                <x-k.field :label="translate('Sub_Title')" required>
                    <textarea class="form-control" name="features_section_bottom[subtitle][]" rows="2" dir="auto" required aria-label="{{ translate('Sub_Title') }}" placeholder="{{ translate('type_your_subtitle_text') }}"></textarea>
                </x-k.field>
                <x-media-guide for="promise_icon" />
            </div>
            <button type="button" class="k-round k-round--small" data-k-not-this aria-label="{{ translate('take_this_card_away') }}" data-k-tip="{{ translate('take_this_card_away') }}"><x-k.icon name="close" :size="17" /></button>
        </li>
    </template>
    <span id="get-feature-section-icon-remove-route"
          data-action="{{ route('admin.pages-and-media.features-section.icon-remove') }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/admin/features-and-company-reliability-section.js') }}"></script>
@endpush
