<section class="category-create-form k-topics__card" aria-labelledby="a-new-topic">
    <h3 id="a-new-topic">{{ translate('a_new_category') }}</h3>
    @if (count($languages) > 1)
        <x-k.languages class="lang_tab" :label="translate('the_text_in')">
            @foreach($languages as $lang)
                <a class="nav-link lang-link form-dynamic-language-tab {{$lang == $defaultLanguage ? 'active':''}}" href="javascript:" role="tab" data-lang="{{ $lang }}" data-common="category-lang-tab"
                   data-target-selector=".category-lang-{{ $lang }}-tab">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
            @endforeach
        </x-k.languages>
    @endif
    <form action="{{ route('admin.blog.category.add') }}" method="POST" class="category-form-submit k-topics__form" id="blog-category-add-form">
        @csrf
        <div class="category-section">
            @foreach($languages as $lang)
                <div class="{{$lang != $defaultLanguage ? 'd-none':''}} category-lang-tab category-lang-{{ $lang }}-tab" data-lang="{{ $lang }}">
                    <label class="visually-hidden" for="{{$lang}}_category_name">{{ translate('Category_Name') }}</label>
                    <input type="text" name="name[{{$lang}}]" class="form-control category_name" id="{{$lang}}_category_name" placeholder="{{ translate('Category_Name') }}" dir="auto">
                </div>
                <input type="hidden" name="lang[{{$lang}}]" value="{{$lang}}" id="topic-lang-{{$lang}}">
            @endforeach
        </div>
        <button class="btn btn-primary category-form-submit-btn" data-type="add" data-form="#blog-category-add-form" data-route="{{ route('admin.blog.category.add') }}">{{ translate('add') }}</button>
    </form>
</section>
