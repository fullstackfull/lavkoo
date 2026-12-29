@use('App\Services\Fulfillment\Support\HtmlSanitizer')
{{-- Everything told of the product, in every language, read at the side of the page. --}}
<div class="offcanvas-sidebar k-asks k-reading" id="offcanvasProductDetails">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content" role="dialog" aria-modal="true" aria-label="{{ translate('product_details') }}">
        <div class="offcanvas-header">
            <div>
                @foreach ($languages as $language)
                    <h3 id="product-name-heading-{{ $language }}" class="product-name-heading-title" dir="auto" data-k-told="{{ $language }}" @if ($language !== $defaultLanguage) hidden @endif>{{ $nameIn($language) }}</h3>
                @endforeach
            </div>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            <x-k.languages id="offcanvas-pills-tab">
                @foreach ($languages as $language)
                    <a class="nav-link action-for-lang-tab-offcanvas {{ $language === $defaultLanguage ? 'active' : '' }}" href="javascript:" role="tab" data-k-tongue="{{ $language }}">{{ languageNameForItsReaders(code: $language, name: ucfirst(getLanguageName($language))) }}</a>
                @endforeach
            </x-k.languages>
            @foreach ($languages as $language)
                <div class="language-wise-offcanvas-details" id="{{ $language }}-offcanvas-form" role="tabpanel" data-k-told="{{ $language }}" @if ($language !== $defaultLanguage) hidden @endif>
                    <div class="rich-editor-html-content" dir="auto">{!! HtmlSanitizer::ofAnEditor($toldIn($language)) !!}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>
