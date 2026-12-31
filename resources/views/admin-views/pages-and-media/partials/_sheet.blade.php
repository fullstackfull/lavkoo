{{-- The page itself as a sheet of paper: its band, its name and its text stand where the shop shows them. $businessPage is null while a new one is written. --}}
<div class="k-pane k-folio-sheet">
    <div class="k-folio-sheet__band">
        <x-k.drop shape="7/1" :src="$businessPage?->banner_full_url['path'] ?? ''" :canBeRemoved="!$businessPage" for="page-banner">
            <input type="file" id="page-banner" data-picture="page_banner" name="banner" class="upload-file__input single_file_input" aria-label="{{ translate('Title_Background_Image') }}"
                   data-max-size="{{ getFileUploadMaxSize() }}"
                   accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" value="">
        </x-k.drop>
        <div class="k-folio-sheet__guide">
            <x-media-guide for="page_banner" />
            @if($businessPage?->banner_full_url['path'] ?? null)
                <x-k.button icon="trash" size="sm" class="delete-page-setup-image" :data-id="$businessPage['id']">{{ translate('delete_the_picture') }}</x-k.button>
            @endif
        </div>
    </div>
    <div class="k-folio-sheet__words">
        <x-k.field :label="translate('Page_Title')" for="title-of-the-page" required :error="$errors->first('title') ?: $errors->first('slug')">
            <input class="form-control k-folio-sheet__title" id="title-of-the-page" name="title" dir="auto" autocomplete="off" placeholder="{{ translate('type_page_title') }}"
                   value="{{ old('title', $businessPage['title'] ?? '') }}" data-required-msg="{{ translate('page_title_is_required') }}" required data-k-page-title>
        </x-k.field>
        <x-k.in-other-languages :of="$businessPage" :fields="['title' => translate('Page_Title')]" />
        <x-k.field :label="translate('text_of_the_page')" required :error="$errors->first('description')">
            <div id="description-page-editor" class="quill-editor">{!! old('description', $businessPage['description'] ?? '') !!}</div>
            <textarea name="description" id="description-page" hidden data-required-msg="{{ translate('page_description_is_required') }}" required>{!! old('description', $businessPage['description'] ?? '') !!}</textarea>
        </x-k.field>
    </div>
</div>
