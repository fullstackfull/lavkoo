@php
    use App\Services\Storefront\StorefrontChoice;

    $language = webConfigList(name: 'pnc_language');
    $defaultLanguage = $language[0] ?? getDefaultLanguage();
@endphp
@extends('layouts.admin.app')

@section('title', translate('deal_Of_The_Day'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('deal_of_the_day')" :subtitle="translate('one_product_in_front_of_every_customer_who_comes_today')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="plus" href="#new" data-k-make>{{ translate('put_in_a_product') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.maker>
            <x-k.bench>
                <form action="{{route('admin.deal.day') }}" method="post" novalidate="novalidate"
                      class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                    @csrf
                    @include('admin-views.deal.partials._which-product', ['chosen' => null])
                    @include('admin-views.deal.partials._name-in-every-language', ['deal' => null, 'example' => translate('Daily_Spotlight_Deal')])
                    <x-k.save :making="true">
                        <button type="reset" id="reset" class="btn btn-secondary px-4 reset-button">{{ translate('reset') }}</button>
                        <button type="submit" class="btn btn-primary px-4">{{ translate('put_it_in_the_niche') }}</button>
                    </x-k.save>
                </form>
                <x-slot:side>@include('admin-views.deal.partials._niche-of-the-day', ['deal' => null])</x-slot:side>
            </x-k.bench>
        </x-k.maker>

        @include('admin-views.deal.partials._niches-of-today')

        <x-k.data-view :title="translate('every_deal_of_the_day')" :count="$deals->total()"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Title')">

            <table class="k-table k-table--folds k-one-a-day">
                <thead>
                <tr>
                    <th>{{ translate('product') }}</th>
                    @if ($niches->isOnePerMarket())<th>{{ translate('market') }}</th>@endif
                    <th>{{ translate('added_on') }}</th>
                    <th>{{ translate('status') }}</th>
                    <th><span class="visually-hidden">{{ translate('action') }}</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($deals as $deal)
                    <tr @class(['is-standing' => $deal['status'] == 1])>
                        <td class="k-cell--grows">
                            <span class="k-one-a-day__what">
                                @if (isset($deal->product))
                                    <img src="{{ getStorageImages(path: $deal->product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                                @else
                                    <i class="is-bare" aria-hidden="true"></i>
                                @endif
                                <span>
                                    <strong class="k-table__key" dir="auto">{{ $deal['title'] }}</strong>
                                    @if (isset($deal->product))
                                        <span class="k-table__under" dir="auto">{{ $deal->product->name }}</span>
                                    @else
                                        <x-k.badge tone="warning">{{ translate('not_selected') }}</x-k.badge>
                                    @endif
                                </span>
                            </span>
                        </td>
                        @if ($niches->isOnePerMarket())
                            @php $market = $niches->marketOf(deal: $deal); @endphp
                            <td class="k-one-a-day__market"><span class="k-lands"><span><x-k.flag :market="$market" :size="18" />{{ StorefrontChoice::nameOf($market) }}</span></span></td>
                        @endif
                        <td class="k-one-a-day__day">{{ dateForItsReaders($deal['created_at'], 'j F Y') }}</td>
                        <td class="k-cell--switch">
                            <form action="{{route('admin.deal.day-status-update') }}" method="post"
                                  id="deal-of-the-day{{ $deal['id'] }}-form" class="no-reload-form reload-true">
                                @csrf
                                <input type="hidden" name="id" value="{{ $deal['id'] }}">
                                <label class="switcher" for="deal-of-the-day{{ $deal['id'] }}">
                                    <input
                                        class="switcher_input custom-modal-plugin"
                                        type="checkbox" value="1" name="status"
                                        id="deal-of-the-day{{ $deal['id'] }}"
                                        {{ $deal['status'] == 1 ? 'checked':'' }}
                                        aria-label="{{ translate('status') }}: {{ $deal['title'] }}"
                                        data-modal-type="input-change-form"
                                        data-modal-form="#deal-of-the-day{{ $deal['id'] }}-form"
                                        data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/deal-of-the-day-status-on.png') }}"
                                        data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/deal-of-the-day-status-off.png') }}"
                                        data-on-title="{{ translate('want_to_Turn_ON_Deal_of_the_Day_Status').'?' }}"
                                        data-off-title="{{ translate('want_to_Turn_OFF_Deal_of_the_Day_Status').'?' }}"
                                        data-on-message="<p>{{ translate('if_enabled_this_deal_of_the_day_will_be_available_on_the_website_and_customer_app') }}</p><p>{{ translate($niches->isOnePerMarket() ? 'the_one_that_stands_in_the_niche_of_its_market_is_switched_off' : 'the_one_that_stands_in_the_niche_is_switched_off') }}</p>"
                                        data-off-message="<p>{{ translate('if_disabled_this_deal_of_the_day_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                                        data-on-button-text="{{ translate('turn_on') }}"
                                        data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                        </td>
                        <td class="k-cell--do">
                            <div class="k-table__actions">
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{route('admin.deal.day-update',[$deal['id']]) }}" data-k-tip="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $deal['title'] }}"><x-k.icon name="edit" :size="16" /></a>
                                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data-without-form" data-action="{{route('admin.deal.day-delete') }}" data-id="{{ $deal['id'] }}" data-k-tip="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $deal['title'] }}"><x-k.icon name="trash" :size="16" /></button>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if(count($deals)==0)
                <x-k.empty :scene="request('searchValue') ? 'search_none' : 'gift'" :title="translate('no_data_found')"
                           :text="request('searchValue') ? translate('no_deal_matches_your_search') : null" />
            @endif

            @if ($deals->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $deals->firstItem() }}–{{ $deals->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $deals->total() }}</span>
                    </span>
                    <div>{!! $deals->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>

        @include('admin-views.deal.partials._who-pays-for-a-deal')
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/search-product.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
    <script>
        $('.search-all-type-product').off('focus click');
    </script>
@endpush
