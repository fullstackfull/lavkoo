@extends('layouts.admin.app')

@section('title', translate('coupon_Add'))

@section('content')
    @php
        use App\Services\CouponService;
        use App\Services\DiscountShares\DiscountAgreements;
        use App\Services\Storefront\CouponCountry;
        use App\Services\Storefront\ProductCountry;

        // A coupon's amounts are typed in the currency of its own storefront and never converted from another's, so the page is
        // read one storefront at a time rather than one row at a time.
        $tracksCouponCountry = CouponCountry::isTracked();
        $couponAmounts = CouponCountry::amountsOfEach(coupons: $coupons);
        $isAsked = request()->hasAny(['searchValue', 'status', 'days']);
    @endphp
    <x-k.area name="offers" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('coupons')">
            <x-slot:actions>
                @if (DiscountAgreements::areKept())
                    <a class="k-btn k-btn--secondary" href="{{ route('admin.coupon.agreements') }}">{{ translate('agreements_of_the_shops') }}</a>
                @endif
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('new_coupon') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @isset($howMany)
            @include('admin-views.coupon.partials._their-days')
        @endisset

        <x-k.maker :open="$coupons->total() === 0 && !$isAsked">
            <x-k.bench>
                <form action="{{route('admin.coupon.add')}}" method="POST" novalidate="novalidate" id="coupon-add-ajax-submit" class="k-pane k-sheet">
                    @csrf
                    @include('admin-views.coupon.partials._fields')
                </form>
                <x-slot:side>@include('admin-views.coupon.partials._ticket')</x-slot:side>
            </x-k.bench>
        </x-k.maker>

        <x-k.data-view :title="translate('coupon_list')" :count="$coupons->total()" :selectable="true" :order="$sorting" :names="['ends' => translate('duration'), 'used' => translate('Total_Used')]"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Title_or_Code_or_Discount_Type')">
            <x-slot:quick>
                @php $kept = array_filter(['searchValue' => requestString('searchValue'), 'days' => requestString('days')]) + $sorting->inTheAddress(); @endphp
                <a class="k-quick" href="{{ route('admin.coupon.add', $kept) }}" @if (!request()->filled('status')) aria-current="true" @endif>{{ translate('all') }}</a>
                <a class="k-quick" href="{{ route('admin.coupon.add', ['status' => 1, ...$kept]) }}" @if (request('status') === '1') aria-current="true" @endif>{{ translate('active') }}</a>
                <a class="k-quick" href="{{ route('admin.coupon.add', ['status' => 0, ...$kept]) }}" @if (request('status') === '0') aria-current="true" @endif>{{ translate('Disabled') }}</a>
            </x-slot:quick>

            <x-slot:bulk>
                <x-k.button variant="secondary" size="sm" icon="check" data-k-bulk-status="1">{{ translate('turn_on') }}</x-k.button>
                <x-k.button variant="secondary" size="sm" icon="eye-off" data-k-bulk-status="0">{{ translate('turn_off') }}</x-k.button>
                <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.coupon.export', ['searchValue' => request('searchValue')] + $sorting->inTheAddress()) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
            </x-slot:bulk>

            <table class="k-table k-table--folds k-coupons">
                <thead>
                <tr>
                    <th class="k-cell--pick"><input type="checkbox" data-k-select-all aria-label="{{ translate('select_all') }}"></th>
                    <th>{{ translate('discount') }}</th>
                    <th>{{ translate('coupon') }}</th>
                    <x-k.sort :order="$sorting" by="ends">{{ translate('duration') }}</x-k.sort>
                    <x-k.sort :order="$sorting" by="used" class="k-table__num">{{ translate('Total_Used') }}</x-k.sort>
                    <th>{{ translate('discount_bearer') }}</th>
                    <th>{{ translate('status') }}</th>
                    <th><span class="visually-hidden">{{ translate('action') }}</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($coupons as $coupon)
                    @php
                        $isFree = $coupon['coupon_type'] === 'free_delivery';
                        $isOut = strtotime($coupon['expire_date']) < strtotime('today') || $coupon['status'] != 1;
                    @endphp
                    <tr>
                        <td class="k-cell--pick">
                            <input type="checkbox" data-k-row-select value="{{ $coupon['id'] }}" aria-label="{{ translate('select_coupon') }} {{ $coupon['id'] }}">
                        </td>
                        <td class="k-cell--stub">
                            <span class="k-stub {{ $isOut ? 'is-out' : '' }}">
                                @if ($isFree)<small>{{ translate('free_Delivery') }}</small>@else<span class="k-num">{{ $couponAmounts[$coupon['id']]['discount'] }}</span>@endif
                            </span>
                        </td>
                        <td class="k-cell--grows">
                            <strong class="k-table__key" dir="auto" title="{{ $coupon['title'] }}">{{ $coupon['title'] }}</strong>
                            <span class="k-table__under">
                                <code>{{ $coupon['code'] }}</code>
                                @if ($coupon['coupon_type'] === 'first_order')<span>{{ translate('first_Order') }}</span>@endif
                                @if ($tracksCouponCountry)<bdi>{{ ProductCountry::label(country: $coupon['storefront_country'] ?: ProductCountry::defaultCountry()) }}</bdi>@endif
                            </span>
                            <span class="k-table__under">{{ translate('minimum_purchase') }}: <span class="k-num">{{ $couponAmounts[$coupon['id']]['minimumPurchase'] }}</span></span>
                        </td>
                        <td class="k-cell--term"><x-k.term :from="$coupon['start_date']" :to="$coupon['expire_date']" /></td>
                        <td class="k-table__num" data-k-name="{{ translate('Total_Used') }}">
                            <span class="k-num">{{ number_format($coupon['order_count']) }}</span>
                            @if ($coupon['limit'])<span class="k-table__under">{{ translate('for_each_customer') }}: <span class="k-num">{{ number_format($coupon['limit']) }}</span></span>@endif
                        </td>
                        <td class="k-cell--payer">{{ CouponService::whoPaysInWords(coupon: $coupon) }}</td>
                        <td class="k-cell--switch">
                            <form action="{{ route('admin.coupon.status', [$coupon['id'], $coupon['status'] ? 0 : 1]) }}" method="post" id="coupon_status{{ $coupon['id'] }}-form" class="coupon_status_form">
                                @csrf
                                <label class="switcher" for="coupon_status{{ $coupon['id'] }}">
                                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="coupon_status{{ $coupon['id'] }}" {{ $coupon['status'] == 1 ? 'checked' : '' }}
                                           aria-label="{{ translate('status') }} {{ $coupon['code'] }}"
                                           data-modal-type="input-change-form"
                                           data-modal-form="#coupon_status{{ $coupon['id'] }}-form"
                                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/coupon-status-on.png') }}"
                                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/coupon-status-off.png') }}"
                                           data-on-title="{{ translate('Want_to_Turn_ON_Coupon_Status') . '?' }}"
                                           data-off-title="{{ translate('Want_to_Turn_OFF_Coupon_Status') . '?' }}"
                                           data-on-message="<p>{{ translate('if_enabled_this_coupon_will_be_available_on_the_website_and_customer_app') }}</p>"
                                           data-off-message="<p>{{ translate('if_disabled_this_coupon_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                                           data-on-button-text="{{ translate('turn_on') }}"
                                           data-off-button-text="{{ translate('turn_off') }}">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                        </td>
                        <td class="k-cell--do">
                            <div class="k-table__actions">
                                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon get-quick-view" data-id="{{ $coupon['id'] }}" title="{{ translate('view') }}" aria-label="{{ translate('view') }}"><x-k.icon name="eye" :size="16" /></button>
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.coupon.update', [$coupon['id']]) }}" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}"><x-k.icon name="edit" :size="16" /></a>
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" href="javascript:" data-id="coupon-{{ $coupon['id'] }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></a>
                                <form action="{{ route('admin.coupon.delete', [$coupon['id']]) }}" method="post" id="coupon-{{ $coupon['id'] }}">@csrf @method('delete')</form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($coupons) == 0)
                <x-k.empty :scene="$isAsked ? 'search_none' : 'ticket'" :title="translate('no_coupon_found')" :text="request('searchValue') ? translate('no_coupon_matches_your_search') : null" />
            @endif

            @if ($coupons->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $coupons->firstItem() }}–{{ $coupons->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $coupons->total() }}</span>
                    </span>
                    <div>{!! $coupons->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>

        <div class="modal fade k-dialog" id="quick-view" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ translate('coupon') }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content" id="quick-view-modal"></div>
            </div>
        </div>
    </div>

    <span id="get-detail-url" data-url="{{ route('admin.coupon.quick-view-details') }}"></span>
@endsection

@push('script')
    <script>
        "use strict";
        (function () {
            var view = document.querySelector('[data-k-selectable]');
            if (!view) return;

            var endpoint = @json(route('admin.coupon.bulk-status'));
            var csrf = document.querySelector('meta[name="csrf-token"]');
            var labels = {
                confirm: @json(translate('apply_this_to')),
                coupons: @json(translate('coupons')),
                working: @json(translate('updating_coupons')),
                failed: @json(translate('could_not_update_the_coupons')),
            };

            view.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-k-bulk-status]');
                if (!trigger) return;

                var ids = Kohl.selectedIds(view);
                if (!ids.length) return;
                if (!confirm(labels.confirm + ' ' + ids.length + ' ' + labels.coupons + '?')) return;

                trigger.disabled = true;
                Kohl.toast({title: labels.working, duration: 2000});

                fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
                    },
                    body: JSON.stringify({ids: ids, status: Number(trigger.getAttribute('data-k-bulk-status'))})
                })
                    .then(function (response) { return response.json(); })
                    .then(function (body) {
                        Kohl.toast({
                            title: body.message || labels.failed,
                            tone: body.status === 1 ? 'success' : 'danger',
                        });
                        if (body.updated) setTimeout(function () { location.reload(); }, 1000);
                        else trigger.disabled = false;
                    })
                    .catch(function () {
                        Kohl.toast({title: labels.failed, tone: 'danger'});
                        trigger.disabled = false;
                    });
            });
        })();

        $(document).ready(function () {

            function toggleCustomDate(wrapper) {
                let selectValue = wrapper.find('.date-type-select').val();

                if (selectValue === 'custom') {
                    wrapper.find('.custom-date-div').slideDown(200);
                } else {
                    wrapper.find('.custom-date-div').slideUp(200);
                }
            }

            $(document).on('change', '.date-type-select', function () {
                let wrapper = $(this).closest('.date-filter-wrapper');
                toggleCustomDate(wrapper);
            });

            $('.date-filter-wrapper').each(function () {
                toggleCustomDate($(this));
            });

            // --- free delivery collapse
            function toggleCollapse(wrapper) {
                let isChecked = wrapper.find('.free-del-input').is(':checked');

                if (isChecked) {
                    wrapper.find('.discount-type-div').slideUp(200);
                } else {
                    wrapper.find('.discount-type-div').slideDown(200);
                }
            }

            $(document).on('change', '.free-del-input', function () {
                let wrapper = $(this).closest('.free-delivery-collapse');
                toggleCollapse(wrapper);
            });

            $('.free-delivery-collapse').each(function () {
                toggleCollapse($(this));
            });

        });
    </script>
@endpush
