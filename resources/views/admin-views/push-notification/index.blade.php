@extends('layouts.admin.app')

@section('title', translate('Notification_Messages'))

@section('content')
    @php($language = $language->value ?? '["en"]')
    @php($default_lang = json_decode($language)[0])
    {{-- Opened in the language of the reader where the texts are asked for in it. --}}
    @php($shownLanguage = collect(json_decode($language))->first(fn (string $code): bool => \App\Services\Storefront\AppLanguageCode::of($code) === app()->getLocale(), $default_lang))
    {{-- `?:` and not a default, so an empty type lands on the customers. --}}
    @php($tab = request('type') ?: 'customer')
    @php($userType = $tab === 'vendor' ? 'seller' : ($tab === 'deliveryman' ? 'delivery_man' : 'customer'))
    @php($platformMessages = $userType === 'seller' ? $vendorMessages : ($userType === 'delivery_man' ? $deliveryManMessages : $customerMessages))
    @php($road = ['userType' => $userType, 'platformMessages' => $platformMessages, 'shownLanguage' => $shownLanguage])
    <x-k.area name="messages" script />
    <div class="content container-fluid k-messages">
        <x-k.page-header :title="translate('Notification_Messages')" :subtitle="translate('the_words_the_phone_shows_at_every_stop')">
            <x-slot:actions>
                <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#docsModal">{{ translate('what_can_be_filled_in') }}</button>
            </x-slot:actions>
        </x-k.page-header>
        <div class="k-route__whose">
            @include('admin-views.push-notification._push-notification-inline-menu')
            @include('admin-views.push-notification.partials._market-chooser')
        </div>

        <x-k.bench>
            {{-- One market's own wording, or the platform's (I1-03). --}}
            @if(($market ?? null) !== null)
                @include("admin-views.push-notification.partials._market-notification", $road)
            @elseif($tab === 'customer')
                @include("admin-views.push-notification.partials._customer-notification", $road)
            @elseif($tab === 'vendor')
                @include("admin-views.push-notification.partials._vendor-notification", $road)
            @elseif($tab === 'deliveryman')
                @include("admin-views.push-notification.partials._deliveryman-notification", $road)
            @endif
            <x-slot:side>
                @component('admin-views.notification.partials._phone')
                    <p class="k-lockscreen__to">
                        <span data-k-seen-when>{{ translate('arrives_when') }}</span> <b data-k-seen-stop></b>
                        <span data-k-seen-off hidden>{{ translate('switched_off_nothing_arrives') }}</span>
                    </p>
                @endcomponent
            </x-slot:side>
        </x-k.bench>
    </div>

    <x-k.dialog id="docsModal" :title="translate('what_can_be_filled_in')" :lead="translate('it_is_replaced_when_the_message_leaves')" scene="parcel">
        <div class="modal-body"><dl class="k-braces">
            <div><dt><code dir="ltr">{{ '{userName}' }}</code></dt><dd>{{ translate('the_name_of_the_user_who_placed_the_order') }}</dd></div>
            <div><dt><code dir="ltr">{{ '{orderId}' }}</code></dt><dd>{{ translate('the_unique_ID_of_the_order') }}</dd></div>
            <div><dt><code dir="ltr">{{ '{deliveryManName}' }}</code></dt><dd>{{ translate('the_name_of_the_delivery_person') }}</dd></div>
            <div><dt><code dir="ltr">{{ '{shopName}' }}</code></dt><dd>{{ translate('the_name_of_the_shop_of_the_order') }}</dd></div>
            <div><dt><code dir="ltr">{{ '{time}' }}</code></dt><dd>{{ translate('the_moment_it_is_sent_and_the_delivery_day_where_that_day_is_set') }}</dd></div>
        </dl></div>
        <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></div>
    </x-k.dialog>

    @include("layouts.admin.partials.offcanvas._notification-configuration")
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/admin/notification.js') }}"></script>
@endpush
