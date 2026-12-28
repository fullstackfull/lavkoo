@extends('layouts.admin.app')

@section('title', translate('banner'))

@section('content')
    <x-k.area name="windows" script />
    <div class="content container-fluid k-banners">
        <x-k.page-header :title="translate('banner_update_form')" :subtitle="$bannerTypes[$banner['banner_type']] ?? null" :back="route('admin.banner.list')" :backLabel="translate('banners')">
            <x-slot:actions>
                <x-k.badge :tone="$banner['published'] ? 'success' : 'neutral'">{{ $banner['published'] ? translate('published') : translate('hidden') }}</x-k.badge>
            </x-slot:actions>
        </x-k.page-header>
        <x-k.bench>
            <form action="{{ route('admin.banner.update', [$banner['id']]) }}" method="post" enctype="multipart/form-data"
                  class="banner_form form-advance-validation form-advance-file-validation non-ajax-form-validate k-pane k-sheet" novalidate="novalidate">
                @csrf
                @include('admin-views.banner.partials._fields')
                <x-k.save>
                    <button class="btn btn-secondary px-4" type="reset">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>
                @include('admin-views.banner.partials._seen', ['picture' => getStorageImages(path: $banner['photo_full_url'], type: 'banner'), 'phonePicture' => $banner['mobile_photo'] ? getStorageImages(path: $banner['mobile_photo_full_url'], type: 'banner') : null])
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    @include('admin-views.banner.partials._scripts')
@endpush
