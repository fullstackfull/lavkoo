@extends('layouts.admin.app')

@section('title', translate('banner_Setup'))

@section('content')
    @php
        use App\Services\BannerService;
        use App\Services\Banner\BannersByTheirPlace;

        $asked = array_filter(['searchValue' => requestString('searchValue'), 'market' => $market]);
        $hung = $banners->groupBy('banner_type')->sortBy(fn ($here, $place) => array_search($place, array_keys(BannerService::PLACEMENT_TAGS)));
    @endphp
    <x-k.area name="windows" script />
    <div class="content container-fluid k-banners">
        <x-k.page-header :title="translate('banner_Setup')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="plus" id="main-banner-add" data-k-make>{{ translate('add_banner') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.banner.partials._ways', ['open' => 'list'])
        @include('admin-views.banner.partials._window')

        <x-k.maker :open="$banners->total() === 0 && !$isAsked">
            <x-k.bench id="main-banner">
                <form action="{{ route('admin.banner.store') }}" method="post" enctype="multipart/form-data"
                      class="banner_form form-advance-validation form-advance-file-validation non-ajax-form-validate k-pane k-sheet" novalidate="novalidate">
                    @csrf
                    @include('admin-views.banner.partials._fields')
                    <x-k.save :making="true">
                        <button class="btn btn-secondary cancel px-4" type="reset">{{ translate('reset') }}</button>
                        <button id="add" type="submit" class="btn btn-primary px-4">{{ translate('hang_the_banner') }}</button>
                    </x-k.save>
                </form>
                <x-slot:side>@include('admin-views.banner.partials._seen', ['picture' => null, 'phonePicture' => null])</x-slot:side>
            </x-k.bench>
        </x-k.maker>

        <x-k.data-view id="banner-table" :title="translate('every_banner_that_was_made')" :count="$banners->total()" searchName="searchValue" :searchValue="isset($bannerTypes[requestString('searchValue')]) ? '' : requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_place_or_by_what_it_opens')">
            <x-slot:quick>
                <a class="k-quick" href="{{ route('admin.banner.list', $asked) }}" @if ($state === null) aria-current="true" @endif>{{ translate('all') }}</a>
                <a class="k-quick" href="{{ route('admin.banner.list', ['state' => BannersByTheirPlace::SHOWN, ...$asked]) }}" @if ($state === BannersByTheirPlace::SHOWN) aria-current="true" @endif>{{ translate('they_hang_now') }}</a>
                <a class="k-quick" href="{{ route('admin.banner.list', ['state' => BannersByTheirPlace::HIDDEN, ...$asked]) }}" @if ($state === BannersByTheirPlace::HIDDEN) aria-current="true" @endif>{{ translate('hidden') }}</a>
            </x-slot:quick>
            <x-slot:actions>
                <form action="{{ url()->current() }}" method="GET" class="k-banners__place">
                    @foreach (array_filter(['market' => $market, 'state' => $state]) as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                        <select class="form-select" name="searchValue" onchange="this.form.submit()" aria-label="{{ translate('banner_type') }}">
                            <option value="">{{ translate('every_place') }}</option>
                            @foreach ($bannerTypes as $key => $name)
                                <option value="{{ $key }}" {{ request('searchValue') == $key ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                </form>
            </x-slot:actions>

            <div class="k-rails">
                @foreach ($hung as $place => $here)
                    @include('admin-views.banner.partials._rail')
                @endforeach
            </div>

            @if (count($banners) == 0)
                <x-k.empty :scene="$isAsked ? 'search_none' : 'shelf'" :title="translate('no_banner_found')"
                           :text="request('searchValue') ? translate('no_banner_matches_your_filter') : null">
                    @if ($isAsked)
                        <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.banner.list') }}">{{ translate('show_every_banner') }}</a></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($banners->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $banners->firstItem() }}–{{ $banners->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $banners->total() }}</span>
                    </span>
                    <div>{!! $banners->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>

        @if (!empty($themeGroups) && !$isAsked)
            @include('admin-views.banner.partials._of-the-design')
        @endif
    </div>

    <span id="route-admin-banner-store" data-url="{{ route('admin.banner.store') }}"></span>
    <span id="route-admin-banner-delete" data-url="{{ route('admin.banner.delete') }}"></span>
@endsection

@push('script')
    @include('admin-views.banner.partials._scripts')
@endpush
