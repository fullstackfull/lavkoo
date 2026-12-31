{{-- One message that was sent: at the start as it lay on the phones, at the end where it went, who opened it, and what can still be done with it. --}}
@php
    use App\Services\SellerCenter\Moment;

    $mayChangeBroadcast = $broadcastMarkets->mayChange($notification['storefront_countries']);
@endphp
<li @class(['k-sent__one', 'is-off' => $notification['status'] != 1])>
    <article class="k-ringing">
        <div class="k-ringing__said">
            <h4 class="k-ringing__title" dir="auto" title="{{ $notification['title'] }}">{{ $notification['title'] }}</h4>
            <p class="k-ringing__text" dir="auto" title="{{ $notification['description'] }}">{{ $notification['description'] }}</p>
        </div>
        @if (!empty($notification['image']))
            <img loading="lazy" alt="" src="{{ getStorageImages(path: $notification->image_full_url, type: 'backend-basic') }}">
        @endif
    </article>
    <dl class="k-sent__facts">
        <div><dt>{{ translate('it_left_at') }}</dt><dd class="k-num">{{ Moment::time($notification['created_at']) }}</dd></div>
        @if (count($marketChoices ?? []) > 0)
            <div class="is-wide"><dt>{{ translate('markets') }}</dt><dd>{{ $broadcastMarkets->named(markets: $broadcastMarkets->of($notification['storefront_countries'] ?? null)) }}</dd></div>
        @endif
        @if (!empty($notification['link']))
            @php $leadsTo = $leads->chosenIn(link: $notification['link']); @endphp
            <div class="is-wide"><dt>{{ translate('it_opens') }}</dt><dd><a href="{{ $notification['link'] }}" target="_blank" rel="noopener" dir="auto">{{ $leadsTo['label'] ?? translate($leadsTo['kind'] === 'collection' ? $leadsTo['reference'] : $leads->nameOf(kind: $leadsTo['kind'])) }}</a></dd></div>
        @endif
        <div><dt>{{ translate('times_sent') }}</dt><dd class="k-num" id="count-{{ $notification->id }}">{{ $notification['notification_count'] }}</dd></div>
        <div><dt>{{ translate('opened_in_the_app') }}</dt><dd class="k-num">{{ $readers[$notification->id] ?? 0 }}</dd></div>
    </dl>
    <div class="k-sent__ways">
        <form action="{{route('admin.notification.update-status')}}" method="post" id="notification-status{{ $notification['id'] }}-form" class="no-reload-form">
            @csrf
            <input type="hidden" name="id" value="{{ $notification['id'] }}">
            <label class="switcher" for="notification-status{{ $notification['id'] }}" title="{{ translate('listed_in_the_app') }}">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="notification-status{{ $notification['id'] }}"
                       {{ $notification['status'] == 1 ? 'checked' : '' }}
                       @disabled(!$mayChangeBroadcast)
                       aria-label="{{ translate('listed_in_the_app') }}"
                       data-modal-type="input-change-form"
                       data-modal-form="#notification-status{{ $notification['id'] }}-form"
                       data-on-title="{{ asked(translate('Want_to_Turn_ON_Notification_Status')) }}"
                       data-off-title="{{ asked(translate('Want_to_Turn_OFF_Notification_Status')) }}"
                       data-on-message="<p>{{ translate('customers_find_it_again_in_the_list_of_the_app') }}</p>"
                       data-off-message="<p>{{ translate('it_leaves_the_list_of_the_app_and_stays_here') }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </form>
        @if ($mayChangeBroadcast)
            <button type="button" class="k-round k-round--sm resend-notification" title="{{ translate('resend') }}" aria-label="{{ translate('resend') }}" data-id="{{ $notification->id }}" data-title="{{ $notification['title'] }}" data-to="{{ $broadcastMarkets->named(markets: $broadcastMarkets->of($notification['storefront_countries'] ?? null)) }}"><x-k.icon name="refresh" :size="16" /></button>
            <a class="k-round k-round--sm" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('admin.notification.update', [$notification['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
            <button type="button" class="k-round k-round--sm delete-data-without-form" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-action="{{ route('admin.notification.delete') }}" data-id="{{ $notification['id'] }}"><x-k.icon name="trash" :size="16" /></button>
        @endif
    </div>
</li>
