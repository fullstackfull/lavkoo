@php use App\Models\Profile\ProfileCollection; use App\Models\Profile\PublicProfile; use App\Services\Profiles\ProfileSettingWords; @endphp
@extends('layouts.admin.app')

@section('title', $card['name'] ?: $profile->slug)

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="$card['name'] ?: $profile->slug" :subtitle="ProfileSettingWords::status($profile->status)" :back="route('admin.profiles.index')" :backLabel="translate('people_and_shops')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.profiles.settings.show', ['step' => 'profile', 'id' => $profile->id]) }}"><x-k.icon name="palette" :size="16" /> {{ translate('look_and_settings') }}</a>
                <form method="post" action="{{ route('admin.profiles.look', $profile) }}" target="_blank">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="eye" :size="16" /> {{ translate('look_at_the_page') }}</button></form>
            </x-slot:actions>
        </x-k.page-header>

        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        <form method="post" action="{{ route('admin.profiles.update', $profile) }}" enctype="multipart/form-data" class="k-pane k-sheet">
            @csrf
            <x-k.part :title="translate('is_it_shown')">
                <x-k.line :label="translate('Status')" for="status" kind="middle">
                    <select class="form-select" id="status" name="status">
                        @foreach (PublicProfile::STATUSES as $status)<option value="{{ $status }}" @selected(old('status', $profile->status) === $status)>{{ ProfileSettingWords::status($status) }}</option>@endforeach
                    </select>
                </x-k.line>
                @foreach (['on_web' => translate('shown_on_the_website'), 'on_app' => translate('shown_in_the_app'), 'is_verified' => translate('verified_by_this_shop'), 'is_featured' => translate('stands_first')] as $switch => $label)
                    <x-k.line :label="$label" :for="$switch" kind="switch">
                        <input type="hidden" name="{{ $switch }}" value="0">
                        <label class="switcher"><input class="switcher_input" type="checkbox" id="{{ $switch }}" name="{{ $switch }}" value="1" @checked(old($switch, $profile->getAttribute($switch)))><span class="switcher_control"></span></label>
                    </x-k.line>
                @endforeach
                <x-k.line :label="translate('place_in_the_list')" for="sort" kind="middle" :hint="translate('the_smaller_the_earlier')"><input class="form-control" type="number" id="sort" name="sort" value="{{ old('sort', $profile->sort) }}"></x-k.line>
                <x-k.line :label="translate('from_day')" for="visible_from" kind="middle" :hint="translate('left_empty_it_is_always_shown')"><input class="form-control" type="datetime-local" id="visible_from" name="visible_from" value="{{ old('visible_from', $profile->visible_from?->format('Y-m-d\TH:i')) }}"></x-k.line>
                <x-k.line :label="translate('until_day')" for="visible_until" kind="middle"><input class="form-control" type="datetime-local" id="visible_until" name="visible_until" value="{{ old('visible_until', $profile->visible_until?->format('Y-m-d\TH:i')) }}"></x-k.line>
            </x-k.part>

            <x-k.part :title="translate('what_the_page_says')">@include('admin-views.profiles._words')</x-k.part>

            <x-k.part :title="translate('pictures')" :lead="$profile->shop ? translate('left_empty_the_pictures_of_the_shop_stand_here') : null">
                <div class="k-people__pictures">
                    @foreach (['avatar' => [translate('picture_of_the_card'), '4/5', 'profile_portrait'], 'cover' => [translate('wide_picture'), '16/9', 'profile_cover']] as $place => [$label, $shape, $purpose])
                        <div>
                            <span class="k-field__label">{{ $label }}</span>
                            <x-k.drop :shape="$shape" :for="$place" :src="$profile->getAttribute($place) ? $card[$place] : ''">
                                <input type="file" data-picture="{{ $purpose }}" class="upload-file__input single_file_input" id="{{ $place }}" name="{{ $place }}" accept=".jpg,.jpeg,.png,.webp" data-max-size="{{ getFileUploadMaxSize() }}">
                            </x-k.drop>
                            <x-media-guide :for="$purpose" />
                            @if ($profile->getAttribute($place))<label class="k-people__without"><input type="checkbox" name="without_{{ $place }}" value="1"> {{ translate('take_this_picture_away') }}</label>@endif
                        </div>
                    @endforeach
                </div>
                <x-k.line :label="translate('address_of_a_video')" for="video_url" :hint="translate('it_opens_in_a_new_window_for_example_on_youtube')"><input class="form-control" type="url" id="video_url" name="video_url" maxlength="255" dir="ltr" placeholder="https://" value="{{ old('video_url', $profile->video_url) }}"></x-k.line>
            </x-k.part>

            <x-k.part :title="translate('who_is_it')">
                <x-k.line :label="translate('type')" for="type_id" kind="middle">
                    <select class="form-select" id="type_id" name="type_id">
                        @foreach ($types as $id => $type)<option value="{{ $id }}" @selected((int) old('type_id', $profile->type_id) === $id)>{{ $type['name'] }}@unless ($type['is_active']) ({{ translate('this_type_is_off') }})@endunless</option>@endforeach
                    </select>
                </x-k.line>
                <x-k.line :label="translate('also_listed_as')" kind="whole">
                    <div class="k-people__also">
                        @foreach ($types as $id => $type)
                            @if ($id !== $profile->type_id && $type['is_active'])<label class="k-check"><input type="checkbox" name="other_types[]" value="{{ $id }}" @checked(in_array($id, array_map('intval', old('other_types', $profile->otherTypes->modelKeys())), true))> {{ $type['name'] }}</label>@endif
                        @endforeach
                    </div>
                </x-k.line>
                @include('admin-views.profiles._gender')
                @if ($profile->shop)<x-k.line :label="translate('the_shop_behind_it')" kind="middle"><b dir="auto">{{ $profile->shop->name }}</b></x-k.line>@endif
                <x-k.line :label="translate('address_of_the_page')" for="slug" :hint="translate('an_earlier_address_goes_on_leading_here')">
                    <div class="k-people__address" dir="ltr"><span>/{{ $profile->type->prefix }}/</span><input class="form-control" type="text" id="slug" name="slug" maxlength="60" pattern="[a-z0-9\-]+" value="{{ old('slug', $profile->slug) }}"></div>
                </x-k.line>
            </x-k.part>
            <x-k.save><button type="submit" class="btn btn-primary px-4">{{ translate('save') }}</button></x-k.save>
        </form>

        <h2 class="k-title k-people__goods-name">{{ translate('products_they_recommend') }}</h2>
        @foreach ($profile->collections as $list)
            @include('admin-views.profiles._goods', ['action' => route('admin.profiles.goods.update', [$profile, $list->id])])
        @endforeach
        <details class="k-people__new" @if ($profile->collections->isEmpty()) open @endif>
            <summary><x-k.icon name="plus" :size="17" /> {{ translate('a_new_list_of_products') }}</summary>
            @include('admin-views.profiles._goods', ['list' => null, 'action' => route('admin.profiles.goods.store', $profile)])
        </details>
    </div>
@endsection
