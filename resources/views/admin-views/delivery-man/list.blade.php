@extends('layouts.admin.app')

@section('title', translate('deliveryman_List'))

@section('content')
    @php
        $kept = array_filter([
            'holds' => requestString('holds'),
            'sort_by' => requestString('sort_by'),
            'searchValue' => requestString('searchValue'),
        ]);
        $asked = array_filter(['stands' => requestString('stands')]) + $kept;
        $holdsOnly = requestString('holds') === '1';
        $sorts = ['latest' => translate('newest_first'), 'oldest' => translate('oldest_first'), 'rating' => translate('best_rated_first')];
        $sorted = requestString('sort_by') ?: 'latest';
    @endphp
    <x-k.area name="team" />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('delivery_men')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download" :href="route('admin.delivery-man.export', ['searchValue' => request('searchValue'), 'sort_by' => request('sort_by')] + $asked)">{{ translate('export') }}</x-k.button>
                <x-k.button variant="primary" icon="plus" :href="route('admin.delivery-man.add')">{{ translate('Add_Delivery_Man') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($stands['all'] > 0)
            @include('admin-views.delivery-man.partials._road')
            @if ($showsMoney)
                <section class="k-pouches">
                    <h2>{{ translate('the_cash_they_have_on_them') }}</h2>
                    @if ($holdsOnly || $cashInAllHands->isNotEmpty())
                        <a class="k-quick" @if ($holdsOnly) aria-current="true" @endif href="{{ route('admin.delivery-man.list', $holdsOnly ? array_diff_key($asked, ['holds' => null]) : ['holds' => 1] + $asked) }}">{{ $holdsOnly ? translate('show_all_riders') : translate('only_those_with_cash') }}</a>
                    @endif
                    <div>
                    @forelse ($cashInAllHands as $pouch)
                        <p>
                            <svg viewBox="0 0 34 30" width="34" height="30" aria-hidden="true"><path class="is-bag" d="M3 11h28v13a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4z"/><path class="is-flap" d="M3 11 6 3.500A2.500 2.500 0 0 1 8.300 2h17.400A2.500 2.500 0 0 1 28 3.500l3 7.500-14 8z"/><circle cx="17" cy="17" r="2.400"/></svg>
                            <b class="k-num">{{ $pouch['written'] }}</b>
                            <span>{{ translate('with_riders') }}: <span class="k-num">{{ $pouch['holders'] }}</span></span>
                        </p>
                    @empty
                        <p class="is-none">{{ translate('no_rider_has_cash_of_the_shop_on_them') }}</p>
                    @endforelse
                    </div>
                </section>
            @endif
        @endif

        <x-k.data-view class="k-riders" searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Name_or_Email_or_Phone')">
            <x-slot:actions>
                <nav class="k-riders__order" aria-label="{{ translate('Sort_By') }}">
                    @foreach ($sorts as $sortKey => $sortLabel)
                        <a href="{{ route('admin.delivery-man.list', ['sort_by' => $sortKey, 'searchValue' => request('searchValue')] + $asked) }}" @if ($sorted === $sortKey) aria-current="true" @endif>{{ $sortLabel }}</a>
                    @endforeach
                </nav>
            </x-slot:actions>

            <table @class(['k-table k-table--folds k-riders__table', 'is-bare' => count($deliveryMens) == 0])>
                <thead>
                <tr>
                    <th class="k-cell--grows">{{ translate('delivery_man') }}</th>
                    <th class="k-cell--road">
                        <span class="visually-hidden">{{ translate('orders_with_them_now_by_when_they_left') }}</span>
                        <span class="k-out__head" aria-hidden="true"><span>{{ translate('today') }}</span><span>{{ translate('yesterday') }}</span><span>{{ translate('days_ago_within_a_week') }}</span><span>{{ translate('older') }}</span></span>
                    </th>
                    @if ($showsMoney)<th class="k-table__num k-cell--cash">{{ translate('cash_in_hand') }}</th>@endif
                    <th class="k-cell--stars">{{ translate('rating') }}</th>
                    <th class="k-cell--switch">{{ translate('may_work') }}</th>
                    <th class="k-cell--do"><span class="visually-hidden">{{ translate('action') }}</span></th>
                </tr>
                </thead>
                <tbody id="set-rows">
                @foreach ($deliveryMens as $deliveryMen)
                    @include('admin-views.delivery-man.partials._rider-row', ['carried' => $carried->get($deliveryMen['id'], []), 'held' => $cashOf->get($deliveryMen['id'], [])])
                @endforeach
                </tbody>
            </table>

            @if (count($deliveryMens) == 0)
                <x-k.empty :scene="$asked ? 'search_none' : 'van'" :title="translate('No_Deliveryman_Found')"
                           :text="$asked ? translate('no_rider_matches_what_you_asked_for') : translate('add_the_first_rider_and_hand_them_an_order')">
                    <x-slot:action>
                        @if ($asked)
                            <x-k.button variant="secondary" :href="route('admin.delivery-man.list')">{{ translate('show_all_riders') }}</x-k.button>
                        @else
                            <x-k.button variant="primary" icon="plus" :href="route('admin.delivery-man.add')">{{ translate('Add_Delivery_Man') }}</x-k.button>
                        @endif
                    </x-slot:action>
                </x-k.empty>
            @endif

            @if ($deliveryMens->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $deliveryMens->firstItem() }}–{{ $deliveryMens->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $deliveryMens->total() }}</span>
                    </span>
                    <div>{!! $deliveryMens->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection

@push('script_2')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deliveryman.js') }}"></script>
@endpush
