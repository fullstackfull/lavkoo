@extends('layouts.admin.app')

@section('title', translate('edit_most_demanded'))

@section('content')
    <x-k.area name="windows" script />
    <div class="content container-fluid k-banners">
        <x-k.page-header :title="translate('edit_most_demanded')" :back="route('admin.most-demanded.index')" :backLabel="translate('most_demanded')" />
        <x-k.bench>
            <form action="{{ route('admin.most-demanded.update', ['id'=>$mostDemandedProduct->id]) }}" method="post" enctype="multipart/form-data" class="k-pane k-sheet">
                @csrf
                @include('admin-views.theme-features.most-demanded.partials._fields')
                <x-k.save>
                    <button type="reset" id="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>@include('admin-views.theme-features.most-demanded.partials._seen', ['picture' => getStorageImages(path: $mostDemandedProduct->banner_full_url, type: 'backend-basic')])</x-slot:side>
        </x-k.bench>
    </div>
@endsection
