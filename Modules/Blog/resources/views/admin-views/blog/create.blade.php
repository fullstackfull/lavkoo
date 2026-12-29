@extends('layouts.admin.app')

@section('title', translate('write_an_article'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
    <x-k.area name="magazine" script />
@endpush

@section('content')
    <div class="content container-fluid service-description-wrapper">
        <x-k.page-header :title="translate('write_an_article')" :back="route('admin.blog.view')">
            <x-slot:actions>
                @include('blog::admin-views.blog.partials._ways-to-see-it')
            </x-slot:actions>
        </x-k.page-header>

        <form action="{{ route('admin.blog.store') }}" method="POST" enctype="multipart/form-data" id="blog-ajax-form" data-k-manuscript="paper"
              class="k-manu form-advance-validation form-advance-inputs-validation form-advance-file-validation" novalidate>
            @csrf
            <div class="k-manu__desk">
                <div class="k-manu__sheets">
                    @include('blog::admin-views.blog.partials._sheet', ['picture' => 'blog_cover', 'isNew' => true])
                    @include('blog::admin-views.blog.partials._seo-section', ['seo' => null, 'share' => null])
                </div>
                @include('blog::admin-views.blog.partials._beside-the-sheet')
            </div>
            @include('blog::admin-views.blog.partials._proof', ['reads' => 0])

            <input type="hidden" name="status" id="status" value="1">
            <input type="hidden" name="is_draft" id="is_draft" value="0">
            <x-k.save making>
                <button type="reset" id="reset" class="btn btn-secondary reset-form">{{ translate('begin_anew') }}</button>
                <button type="button" class="btn btn-outline-primary save-draft">{{ translate('keep_as_a_draft') }}</button>
                <button type="button" class="btn btn-primary publish" data-bs-toggle="modal" data-bs-target="#toggle-status-publish-modal">{{ translate('Publish') }}</button>
            </x-k.save>
        </form>
    </div>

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
