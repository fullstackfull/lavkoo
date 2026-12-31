@extends('layouts.admin.app')

@section('title', translate('add_new_notification'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        use App\Services\SellerCenter\Moment;
        use App\Services\Storefront\StorefrontChoice;

        $nameTheDay = static fn (string $day): string => match ($day) {
            now()->toDateString() => translate('today'),
            now()->subDay()->toDateString() => translate('yesterday'),
            default => Moment::day(\Illuminate\Support\Carbon::parse($day)),
        };
    @endphp
    <x-k.area name="supply" script />
    <x-k.area name="messages" script />
    <div class="content container-fluid k-messages">
        <x-k.page-header :title="translate('send_notification')" :subtitle="translate('one_message_to_every_customer_with_the_app')">
            <x-slot:actions><x-k.button :href="route('admin.customer-messages.groups.index')" icon="customers">{{ translate('write_to_a_group_instead') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <x-k.bench>
            <form action="{{route('admin.notification.index')}}" data-k-needs method="post" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                @include('admin-views.notification.partials._fields', ['notification' => null])
                @if (count($marketChoices ?? []) > 0)
                    <x-k.part class="k-markets" data-k-markets :title="translate('markets_this_notification_is_for')" :lead="$mayChooseEveryMarket ? translate('choose_none_to_send_to_every_market') : translate('choose_none_to_send_to_every_market_you_work_with')">
                        <div class="k-field">
                            <label class="form-label" for="broadcast-markets">{{ translate('markets_this_notification_is_for') }}</label>
                            <select name="storefront_countries[]" id="broadcast-markets" class="form-control" multiple size="{{ min(count($marketChoices), 6) }}">
                                @foreach ($marketChoices as $market)
                                    <option value="{{ $market }}">{{ StorefrontChoice::nameOf($market) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </x-k.part>
                @endif
                <x-k.save :making="true">
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="{{ config('app.mode') != 'demo' ? 'submit' : 'button' }}" class="btn btn-primary px-4 {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('send_Notification') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>
                @component('admin-views.notification.partials._phone', ['note' => translate('it_leaves_at_once_and_cannot_be_called_back')])
                    @if (count($marketChoices ?? []) > 0)
                        <p class="k-lockscreen__to">
                            <span>{{ translate('it_goes_to') }}</span>
                            <b data-k-when="!storefront_countries">{{ $broadcastMarkets->named(markets: $mayChooseEveryMarket ? [] : $marketChoices) }}</b>
                            <b data-k-when="storefront_countries" data-k-mirror="storefront_countries" hidden></b>
                        </p>
                    @endif
                @endcomponent
            </x-slot:side>
        </x-k.bench>

        <x-k.data-view :title="translate('what_was_sent')" :count="$notifications->total()" searchName="searchValue" :searchValue="$searchValue" :searchPlaceholder="translate('search_by_title')">
            <div class="k-sent">
                @if ($notifications->isNotEmpty())
                    <div class="k-sent__heads" aria-hidden="true"><div class="k-sent__facts"><span>{{ translate('it_left_at') }}</span>@if (count($marketChoices ?? []) > 0)<span class="is-wide">{{ translate('markets') }}</span>@endif<span>{{ translate('times_sent') }}</span><span>{{ translate('opened_in_the_app') }}</span></div></div>
                @endif
                @foreach ($notifications->groupBy(fn ($sent) => $sent['created_at']?->toDateString() ?? '') as $day => $ofTheDay)
                    <section class="k-sent__day">
                        <h3>{{ $day === '' ? translate('the_day_is_not_known') : $nameTheDay($day) }}</h3>
                        <ol>
                            @foreach ($ofTheDay as $notification)
                                @include('admin-views.notification.partials._sent')
                            @endforeach
                        </ol>
                    </section>
                @endforeach
            </div>

            @if (count($notifications) <= 0)
                <x-k.empty :scene="request('searchValue') ? 'search_none' : 'bell'" :title="translate('no_data_found')"
                           :text="request('searchValue') ? translate('no_notification_matches_your_search') : translate('the_first_message_will_stand_here')" />
            @endif

            @if ($notifications->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $notifications->firstItem() }}–{{ $notifications->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $notifications->total() }}</span>
                    </span>
                    <div>{!! $notifications->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
    <span id="get-resend-notification-route-and-text" data-text="{{ translate('resend_notification') }}" data-to="{{ translate('it_goes_to') }}" data-yes="{{ translate('send_again') }}" data-no="{{ translate('cancel') }}" data-last="{{ translate('it_leaves_at_once_and_cannot_be_called_back') }}" data-picture="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/bell.webp') }}" data-action="{{ route('admin.notification.resend-notification') }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/notification.js') }}"></script>
@endpush
