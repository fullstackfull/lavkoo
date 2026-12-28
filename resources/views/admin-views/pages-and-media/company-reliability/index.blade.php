@extends('layouts.admin.app')

@section('title', translate('Our_Commitments'))

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Our_Commitments')" :subtitle="translate('four_short_promises_that_stand_on_the_home_page_beside_every_product_and_in_the_basket')" />

        @include('admin-views.pages-and-media._pages-and-media-inline-menu')

        @php
            $signs = ['delivery_info' => 'shipping', 'safe_payment' => 'secure', 'return_policy' => 'returns', 'authentic_product' => 'authentic'];
        @endphp
        <form action="{{ route('admin.pages-and-media.company-reliability') }}" method="POST"
              enctype="multipart/form-data" class="form-advance-validation form-advance-file-validation non-ajax-form-validate">
            @csrf
            <div class="k-pane k-vows">
                @foreach (settingRowList($companyReliabilityData) as $key => $value)
                    @php
                        $imageArray = [
                            'image_name' => is_array($value['image'] ?? null) ? ($value['image']['image_name'] ?? '') : ($value['image'] ?? ''),
                            'storage' => is_array($value['image'] ?? null) ? ($value['image']['storage'] ?? 'public') : 'public',
                        ];
                        $imagePath = storageLink('company-reliability',$imageArray['image_name'],$imageArray['storage']);
                    @endphp
                    <section class="k-vow" aria-labelledby="vow-{{ $key + 1 }}">
                        <input type="hidden" name="item_{{ $key + 1 }}" value="{{ $value['item'] }}">
                        <header>
                            <h2 id="vow-{{ $key + 1 }}">{{ translate($value['item']) }}</h2>
                            <label class="switcher" for="vow-status-{{ $key + 1 }}">
                                <input class="switcher_input" type="checkbox" name="status_{{ $key + 1 }}" id="vow-status-{{ $key + 1 }}" value="1" data-k-name="{{ translate($value['item']) }}" aria-label="{{ translate('show_this_card') }}: {{ translate($value['item']) }}" {{ $value['status'] == 1 ? 'checked' : '' }}>
                                <span class="switcher_control"></span>
                            </label>
                        </header>
                        <div class="k-vow__sign">
                            <x-k.drop round fit="contain" :src="$imagePath['path'] ?? ''" :for="'vow-image-' . ($key + 1)">
                                <input type="file" id="vow-image-{{ $key + 1 }}" data-k-name="{{ translate($value['item']) }}" data-picture="promise_icon" name="image_{{ $key + 1 }}" aria-label="{{ translate('Upload_Icon') }}: {{ translate($value['item']) }}"
                                       class="upload-file__input single_file_input"
                                       data-max-size="{{ getFileUploadMaxSize() }}"
                                       data-required-msg="{{ translate($value['item'] . '_image_field_name_is_required') }}"
                                       accept="{{ getFileUploadFormats(skip: '.svg') }}" value="">
                            </x-k.drop>
                            <span class="k-vow__own" aria-hidden="true">@include('theme-sections.partials.usp-icon', ['icon' => $signs[$value['item']] ?? 'shipping'])</span>
                        </div>
                        <x-k.field :error="$errors->first('title_' . ($key + 1))">
                            <textarea class="form-control k-vow__words" name="title_{{ $key + 1 }}" dir="auto" rows="2" maxlength="40" required data-k-name="{{ translate($value['item']) }}"
                                      aria-label="{{ translate('Title') }}: {{ translate($value['item']) }}"
                                      placeholder="{{ translate('type_your_title_text') }}"
                                      data-required-msg="{{ translate('title_field_name_is_required') }}"
                                      data-k-letters>{{ old('title_' . ($key + 1), $saidOf($value['title'] ?? '')) }}</textarea>
                            <small class="k-vow__letters k-num" data-k-letters-left></small>
                        </x-k.field>
                        <x-media-guide for="promise_icon" />
                    </section>
                @endforeach
            </div>
            <x-k.word class="k-vows__word">{{ translate('a_promise_you_have_not_reworded_is_shown_to_every_customer_in_his_own_language_your_own_words_are_shown_as_you_write_them') }}</x-k.word>

            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>

    @include("layouts.admin.partials.offcanvas._company-reliability-setup")
@endsection
