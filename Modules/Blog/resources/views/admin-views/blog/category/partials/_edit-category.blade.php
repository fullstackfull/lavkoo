<section class="category-edit-form k-topics__card is-changed d--none" aria-labelledby="a-kept-topic">
    <h3 id="a-kept-topic">{{ translate('change_the_name') }}</h3>
    @if (count($languages) > 1)
        <x-k.languages class="lang_tab" :label="translate('the_text_in')">
            @foreach($languages as $lang)
                <a class="nav-link lang-link form-dynamic-language-tab {{$lang == $defaultLanguage ? 'active':''}}" href="javascript:" role="tab" data-lang="{{ $lang }}" data-common="edit-category-lang"
                   data-target-selector=".edit-category-lang-{{ $lang }}" id="edit-{{$lang}}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
            @endforeach
        </x-k.languages>
    @endif
    <form action="{{ route('admin.blog.category.update') }}" method="POST" class="category-form-submit k-topics__form" id="blog-category-update-form">
        @csrf
        <div class="category-section">
            @foreach($languages as $lang)
                <div class="{{$lang != $defaultLanguage ? 'd-none':''}} edit-category-lang edit-category-lang-{{ $lang }}" data-lang="{{ $lang }}">
                    <label class="visually-hidden" for="edit-{{$lang}}_category_name">{{ translate('Category_Name') }}</label>
                    <input type="text" name="name[{{$lang}}]" class="form-control category_name" id="edit-{{$lang}}_category_name" placeholder="{{ translate('Category_Name') }}" dir="auto" {{$lang == $defaultLanguage ? 'required':''}}>
                </div>
                <input type="hidden" name="lang[{{$lang}}]" value="{{$lang}}" id="edit-lang-{{$lang}}">
            @endforeach
        </div>
        <input type="hidden" name="id" value="" id="edit-category-id">
        <button type="button" id="category-form-cancel-btn" class="btn btn-secondary">{{ translate('Cancel') }}</button>
        <button class="btn btn-primary category-form-submit-btn" data-type="update" data-form="#blog-category-update-form" data-route="{{ route('admin.blog.category.update') }}">{{ translate('Save') }}</button>
    </form>
</section>
