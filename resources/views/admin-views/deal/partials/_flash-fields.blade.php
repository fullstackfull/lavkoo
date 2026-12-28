{{-- A flash deal as four questions and what a search shows of it. A new one, or $deal when one is changed. --}}
@php $banner = $deal ? getStorageImages(path: $deal->banner_full_url, type: 'backend-basic') : null; @endphp
<input type="text" name="deal_type" value="flash_deal" hidden>
@include('admin-views.deal.partials._name-in-every-language', ['example' => translate('Mega_Flash_Sale')])
@include('admin-views.deal.partials._from-day-to-day')
<x-k.part :title="translate('which_picture')" :lead="translate('it_lies_behind_the_title_of_the_deal')">
    <div class="k-part__fields">
        <div class="k-field">
            <label class="k-field__label" for="custom-file-upload">{{ translate('banner_image') }}<span class="k-field__required" aria-hidden="true">*</span></label>
            <x-k.drop class="k-wide-picture" shape="5 / 1" :src="$banner">
                <input type="file" data-picture="deal_banner" name="image" id="custom-file-upload" class="upload-file__input single_file_input" data-required-msg="{{ translate('image_field_is_required') }}"
                       accept="{{ getFileUploadFormats(skip: '.svg,.webp') }}" data-max-size="{{ getFileUploadMaxSize() }}" {{ $deal?->banner_full_url ? '' : 'required' }}>
            </x-k.drop>
            <x-media-guide for="deal_banner" />
        </div>
    </div>
</x-k.part>
@include('admin-views.deal.partials._in-which-markets', ['lead' => translate('one_flash_deal_runs_in_each_market_at_a_time')])
@include('admin-views.deal.partials._search-and-sharing')
