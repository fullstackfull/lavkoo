<form action="{{ route('admin.blog.intro') }}" method="post" id="blog-intro-form">
    @csrf
    <div class="offcanvas offcanvas-end k-mag__drawer" tabindex="-1" id="offcanvas-name-of-the-magazine" aria-labelledby="name-of-the-magazine">
        <header class="offcanvas-header">
            <h2 id="name-of-the-magazine">{{ translate('name_and_opening_words') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </header>
        <div class="offcanvas-body" data-k-bench>
            @if (count($languages) > 1)
                <x-k.languages class="lang_tab" :label="translate('the_text_in')">
                    @foreach ($languages as $lang)
                        <a data-bs-toggle="pill" data-bs-target="#{{ $lang }}-form" role="tab" class="nav-link lang-link {{ $lang == $defaultLanguage ? 'active' : '' }}" id="{{ $lang }}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
                    @endforeach
                </x-k.languages>
            @endif
            <div class="tab-content">
                @foreach ($languages as $lang)
                    <div class="tab-pane fade {{ $lang == $defaultLanguage ? 'show active' : '' }} form-system-language-form" id="{{ $lang }}-form" role="tabpanel">
                        <div class="k-mag__banner" aria-hidden="true"><b dir="auto" data-k-mirror="title[{{ $lang }}]" data-k-empty="{{ translate('Blog') }}">{{ $titleData[$lang] ?? '' }}</b><span dir="auto" data-k-mirror="sub_title[{{ $lang }}]">{{ $subTitleData[$lang] ?? '' }}</span></div>
                        <x-k.field :label="translate('title')" :for="'intro-title-' . $lang" :required="$lang == $defaultLanguage">
                            <input type="text" value="{{ $titleData[$lang] ?? '' }}" name="title[{{$lang}}]" id="intro-title-{{ $lang }}" class="form-control" data-maxlength="100" dir="auto" {{ $lang == $defaultLanguage ? 'required' : '' }}>
                        </x-k.field>
                        <x-k.field :label="translate('opening_words')" :for="'intro-words-' . $lang">
                            <textarea name="sub_title[{{$lang}}]" id="intro-words-{{ $lang }}" class="form-control" rows="3" data-maxlength="200" dir="auto">{{ $subTitleData[$lang] ?? '' }}</textarea>
                        </x-k.field>
                    </div>
                @endforeach
            </div>
            <p class="k-mag__note">{{ translate('they_stand_over_the_blog_page_of_the_shop') }}</p>
        </div>
        <footer class="offcanvas-footer k-asks__end">
            <button type="reset" class="k-btn k-btn--secondary">{{ translate('reset') }}</button>
            <button type="submit" class="k-btn k-btn--primary">@if($titleData || $subTitleData){{ translate('update') }}@else{{ translate('save') }}@endif</button>
        </footer>
    </div>
</form>
