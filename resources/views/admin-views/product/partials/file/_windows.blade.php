@use('App\Services\Fulfillment\Support\HtmlSanitizer')
{{-- The whole text in every language, and the note a shop reads when its product is refused. --}}
<div class="offcanvas offcanvas-end k-reading" tabindex="-1" id="offcanvasProductDetails" aria-label="{{ translate('product_details') }}">
    <div class="offcanvas-header">
        <div>
            @foreach ($languages as $language)
                <h3 id="product-name-heading-{{ $language }}" dir="auto" class="product-name-heading-title {{ $language == $defaultLanguage ? '' : 'd-none' }}">{{ $nameIn($language) }}</h3>
            @endforeach
        </div>
        <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
    </div>
    <div class="offcanvas-body">
        <x-k.languages id="offcanvas-pills-tab">
            @foreach ($languages as $language)
                <a class="nav-link action-for-lang-tab-offcanvas {{ $language == $defaultLanguage ? 'active' : '' }}" href="javascript:"
                   data-name="{{ $nameIn($language) }}" data-name-field="#product-name-heading-{{ $language }}"
                   data-target-tab="#{{ $language }}-offcanvas-form" data-target-group=".language-wise-offcanvas-details"
                   data-bs-toggle="pill" role="tab" id="{{ $language }}-link">{{ languageNameForItsReaders(code: $language, name: ucfirst(getLanguageName($language))) }}</a>
            @endforeach
        </x-k.languages>
        <div class="tab-content" id="offcanvas-pills-tabContent">
            @foreach ($languages as $language)
                <div class="tab-pane fade language-wise-offcanvas-details {{ $language == $defaultLanguage ? 'show active' : '' }}" id="{{ $language }}-offcanvas-form" aria-labelledby="{{ $language }}-link" role="tabpanel">
                    <div class="rich-editor-html-content" dir="auto">
                        {!! HtmlSanitizer::ofAnEditor($toldIn($language)) !!}
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<x-k.dialog id="publishNoteModal" :title="translate('deined_note')" size="narrow">
    <form action="{{ route('admin.products.deny', ['id' => $product['id']]) }}" method="post" id="product-status-denied">
        @csrf
        <div class="modal-body">
            <label class="k-field form-group"><span class="visually-hidden">{{ translate('deined_note') }}</span>
                <textarea class="form-control k-textarea" name="denied_note" rows="4" data-maxlength="100"></textarea>
                <span class="text-body-light k-field__hint k-num"></span>
            </label>
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('close') }}</button>
            <button type="button" class="k-btn k-btn--danger form-submit"
                    data-message="{{ asked(translate('want_to_reject_this_product_request')) }}"
                    data-redirect-route="{{ route('admin.products.list', ['vendor', 'request_status' => $product['request_status']]) }}"
                    data-form-id="product-status-denied">{{ translate('reject') }}</button>
        </div>
    </form>
</x-k.dialog>
