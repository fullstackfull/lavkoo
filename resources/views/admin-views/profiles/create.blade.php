@extends('layouts.admin.app')

@section('title', translate('new_profile'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('new_profile')" :subtitle="translate('nobody_sees_it_before_you_publish_it')" :back="route('admin.profiles.index')" :backLabel="translate('people_and_shops')" />
        <form method="post" action="{{ route('admin.profiles.store') }}" class="k-pane k-sheet">
            @csrf
            <x-k.part :title="translate('who_is_it')">
                <x-k.line :label="translate('type')" for="type_id" required>
                    <select class="form-select" id="type_id" name="type_id" required>
                        @foreach ($types as $id => $type)<option value="{{ $id }}" @selected((int) old('type_id') === $id)>{{ $type['name'] }}@unless ($type['is_active']) ({{ translate('this_type_is_off') }})@endunless</option>@endforeach
                    </select>
                </x-k.line>
                <x-k.line :label="translate('the_shop_behind_it')" for="shop_id" :hint="translate('a_person_who_only_recommends_has_none')">
                    <select class="form-select" id="shop_id" name="shop_id">
                        <option value="">{{ translate('no_shop_it_is_a_person') }}</option>
                        @foreach ($shops as $shop)<option value="{{ $shop->id }}" @selected((int) old('shop_id') === $shop->id)>{{ $shop->name }}</option>@endforeach
                    </select>
                    @error('shop_id')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                </x-k.line>
                @include('admin-views.profiles._gender', ['profile' => null])
            </x-k.part>
            <x-k.part :title="translate('what_the_page_says')">@include('admin-views.profiles._words', ['profile' => null])</x-k.part>
            <x-k.save making><button type="submit" class="btn btn-primary px-4">{{ translate('make_the_profile') }}</button></x-k.save>
        </form>
    </div>
@endsection
