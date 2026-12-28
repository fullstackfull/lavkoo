@extends('layouts.admin.app')

@section('title', translate('edit_draft_blog'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
    <x-k.area name="magazine" script />
@endpush

@section('content')
    <div class="content container-fluid service-description-wrapper">
        <x-k.page-header :title="translate('edit_draft_blog')" :back="route('admin.blog.view')">
            <x-slot:actions>
                @include('blog::admin-views.blog.partials._ways-to-see-it')
                <a href="{{ route('admin.blog.draft-preview', ['id' => $blog['id']]) }}" target="_blank" class="k-btn k-btn--quiet">
                    <x-k.icon name="external" :size="17" /><span>{{ translate('see_it_in_the_shop') }}</span>
                </a>
            </x-slot:actions>
        </x-k.page-header>

        <form action="{{ route('admin.blog.update', [$blog['id']]) }}" method="POST" enctype="multipart/form-data" id="blog-ajax-form" class="k-manu" data-k-manuscript="paper">
            @csrf
            <input type="hidden" name="id" value="{{ $blog->id }}">
            <div class="k-manu__desk">
                <div class="k-manu__sheets">
                    @include('blog::admin-views.blog.partials._sheet', ['picture' => 'blog_cover_changed', 'isNew' => false])
                    {{-- What search engines are told is kept once for an article, not once more for its draft: beside an article readers have, it is changed with the article. --}}
                    @if (!$blog->is_published)
                        @include('blog::admin-views.blog.partials._seo-section', [
                            'seo' => $blog->seoInfo,
                            'share' => $blog->seoInfo?->image ? getStorageImages(path: $blog->seoInfo->image_full_url, type: 'backend-banner') : null,
                        ])
                    @endif
                </div>
                @include('blog::admin-views.blog.partials._beside-the-sheet')
            </div>
            @include('blog::admin-views.blog.partials._proof', ['reads' => $blog['click_count']])

            <input type="hidden" name="status" id="status" value="1">
            <input type="hidden" name="is_draft" id="is_draft" value="0">
            <input type="hidden" name="clear_draft" id="clear_draft" value="0">
            <input type="hidden" name="page" id="page" value="draft">
            <x-k.save class="k-manu__save">
                <button type="button" id="reset" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#throw-the-draft-away">{{ translate('throw_the_draft_away') }}</button>
                <button type="button" class="btn btn-outline-primary save-draft">{{ translate('keep_the_draft') }}</button>
                <button type="button" class="btn btn-primary publish" data-bs-toggle="modal" data-bs-target="#toggle-status-publish-modal">{{ translate('publish_the_draft') }}</button>
            </x-k.save>
        </form>
    </div>

    <x-k.dialog id="throw-the-draft-away" size="narrow" :title="translate('throw_this_draft_away')"
                :lead="$blog->is_published ? translate('the_article_stays_as_readers_have_it') : translate('it_was_never_published_so_the_whole_article_is_deleted')">
        <div class="k-manu__answers">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('keep_it') }}</button>
            <button type="button" class="btn btn-danger clear-draft" data-bs-dismiss="modal">{{ translate('throw_the_draft_away') }}</button>
        </div>
    </x-k.dialog>
    @include('blog::admin-views.blog.partials._publish-modal')
    @include('blog::admin-views.blog.category.index')

    @if(getActiveAIProviderConfigCache())
        @include("blog::admin-views.blog.partials.ai-sidebar")
    @endif
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor-init.js') }}"></script>
    @include('blog::admin-views.blog.partials._blog-script')
    @include('blog::admin-views.blog.category.partials._script')
@endpush
