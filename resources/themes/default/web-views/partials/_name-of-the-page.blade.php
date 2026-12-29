{{-- What the owner wrote in the panel for this page, else the name the page gives itself, which its section has escaped. --}}
@php($__written = \App\Services\Seo\WrittenForAPage::title($robotsMetaContentData ?? null))
@if ($__written){{ $__written }}@else{!! $__env->yieldContent('title') !!}@endif
