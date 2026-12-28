{{-- The sheet of paper: everything a reader will see, in the place where he will see it. $desk: what lies on it (WhatLiesOnTheDesk), $picture: what the cover may be, $isNew: nothing was written yet. --}}
<article class="k-manu__paper" aria-label="{{ translate('the_article') }}">
    <x-k.languages class="lang_tab k-manu__langs" :label="translate('the_text_in')">
        @foreach($languages as $lang)
            <a class="nav-link lang-link form-system-language-tab {{$lang == $defaultLanguage ? 'active':''}}" href="javascript:" role="tab" id="{{$lang}}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
        @endforeach
    </x-k.languages>

    <div class="k-manu__cover blog-image-div d-flex" @if ($isNew) data-k-needs="{{ translate('the_cover') }}" @endif>
        <x-k.drop shape="16/9" :src="$desk['cover']" for="the-cover" :alt="translate('Thumbnail')">
            @if ($isNew)
                <input type="file" data-picture="blog_cover" name="image" id="the-cover" class="upload-file__input single_file_input action-upload-color-image" data-max-size="{{ getFileUploadMaxSize() }}"
                       accept="{{getFileUploadFormats(skip: '.svg')}}" data-required-msg="{{ translate('Thumbnail_is_required') }}" data-imgpreview="pre_img_viewer" aria-label="{{ translate('Thumbnail') }}">
            @else
                <input type="file" data-picture="blog_cover_changed" name="image" id="the-cover" data-required-msg="{{ translate('thumbnail_image_is_required') }}" class="upload-file__input single_file_input"
                       accept="{{getFileUploadFormats(skip:'.svg')}}" value="" aria-label="{{ translate('Thumbnail') }}" {{ empty($desk['cover']) ? 'required' : '' }}>
            @endif
        </x-k.drop>
        <x-media-guide :for="$picture" />
        <span class="error-msg k-field__error d-none" role="alert">{{ translate('Invalid_file_type') }}</span>
    </div>

    @foreach($languages as $lang)
        <div class="k-manu__title {{$lang != $defaultLanguage ? 'd-none':''}} form-system-language-form" id="{{$lang}}-form">
            <div class="outline-wrapper" id="title-container-{{ getLanguageCode(country_code: $lang) }}">
                <label class="visually-hidden" for="{{ getLanguageCode(country_code: $lang) }}_title">{{ translate('title')}}</label>
                <textarea name="title[{{$lang}}]" class="form-control" id="{{ getLanguageCode(country_code: $lang) }}_title" rows="1" dir="auto"
                          placeholder="{{ translate('the_title_of_the_article') }}" data-required-msg="{{ translate('title_field_is_required') }}" {{$lang == $defaultLanguage ? 'required':''}}>{{ $desk['words'][$lang]['title'] }}</textarea>
            </div>
            <x-k.writes class="blog_title_auto_fill" :id="'title-' . getLanguageCode(country_code: $lang) . '-action-btn'" :asks="route('admin.blog.title-auto-fill')" :lang="getLanguageCode(country_code: $lang)" :item="['title' => $desk['words'][$lang]['title']]" />
        </div>
        <input type="hidden" name="lang[{{$lang}}]" value="{{$lang}}" id="lang-{{$lang}}">
    @endforeach

    {{-- The line under a title in a magazine. It is printed as it is filled in. --}}
    <div class="k-manu__byline">
        <div class="k-manu__of">
            <label for="writer">{{ translate('the_writer') }}</label>
            <input type="text" name="writer" id="writer" value="{{ old('writer', $desk['writer']) }}" class="form-control" placeholder="{{ translate('name_of_the_writer') }}" maxlength="50" dir="auto">
        </div>
        <div class="k-manu__of k-manu__of--topic">
            <label for="blog-category-select">{{ translate('Category') }}</label>
            <select class="custom-select" name="blog_category" id="blog-category-select" data-text="{{ translate('select') }}" data-route="{{ route('admin.blog.category.get-list') }}">
                <option value="" selected disabled>{{ translate('select') }}</option>
                @foreach($topics as $id => $name)
                    <option value="{{ $id }}" {{ $desk['category'] == $id ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            <a data-bs-toggle="offcanvas" href="#offcanvasCategory" role="button" class="k-round k-round--small category-sidebar-toggle" aria-label="{{ translate('Manage_Category') }}" data-k-tip="{{ translate('Manage_Category') }}"><x-k.icon name="folder" :size="16" /></a>
        </div>
        <div class="k-manu__of">
            <label for="publish_date">{{ translate('Publish_Date') }}</label>
            <input type="date" name="publish_date" id="publish_date" class="form-control" value="{{ $desk['date'] }}" placeholder="{{ translate('Select_Date') }}" autocomplete="off">
        </div>
    </div>

    @foreach($languages as $lang)
        <div class="k-manu__text {{$lang != $defaultLanguage ? 'd-none':''}} form-system-description-language-form" id="{{ $lang}}-description-form">
            <x-k.writes class="blog_description_auto_fill" :id="'description-' . getLanguageCode(country_code: $lang) . '-action-btn'" :asks="route('admin.blog.description-auto-fill')" :lang="getLanguageCode(country_code: $lang)" :item="['description' => $desk['words'][$lang]['description']]" />
            <div class="outline-wrapper" id="editor-container-{{ getLanguageCode(country_code: $lang) }}">
                <div id="description-{{ getLanguageCode(country_code: $lang) }}-editor" class="quill-editor" data-k-asks="{{ translate('begin_to_write') }}">{!! $desk['words'][$lang]['description'] !!}</div>
                <textarea name="description[{{$lang}}]" id="description-{{ getLanguageCode(country_code: $lang) }}" class="k-manu__kept" aria-label="{{ translate('text_of_the_article') }}"
                          data-required-msg="{{ translate('Description_field_is_required') }}" {{ $lang == $defaultLanguage ? 'required' : '' }}>{!! $desk['words'][$lang]['description'] !!}</textarea>
            </div>
        </div>
    @endforeach
</article>
