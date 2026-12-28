@extends('layouts.front-end.app')

@section('title', translate('my_Wishlists'))

@section('content')
    <x-lk.room :title="translate('wishlist')" :text="$wishlists->total() > 0 ? countOf('product', $wishlists->total()) : null">
        @if ($wishlists->total() > 0)<x-slot:end><x-lk.scene name="heart" :height="92" early /></x-slot:end> @endif
        <div id="set-wish-list" data-lk-shelf data-page="{{ $wishlists->currentPage() }}" data-all="{{ route('wishlists') }}">
            @include('web-views.partials._wish-list-data', ['wishlists' => $wishlists, 'brand_setting' => $brand_setting])
        </div>
    </x-lk.room>
@endsection
