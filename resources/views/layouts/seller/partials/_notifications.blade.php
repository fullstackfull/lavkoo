{{-- One thing that happened is one line, and what is settled leaves the list. --}}
<div class="v2-dropdown">
    <button class="v2-icon-btn" type="button" data-v2-dropdown-toggle data-v2-tooltip="{{ translate('notifications') }}" aria-label="{{ translate('notifications') }}">
        <x-k.icon name="bell" :size="19" />
        @if (($scNotificationUnread ?? 0) > 0)<span class="v2-badge-dot">{{ $scNotificationUnread > 99 ? '99+' : $scNotificationUnread }}</span>@endif
    </button>
    <div class="v2-dropdown-menu k-told">
        <header class="k-told__head">
            <h2>{{ translate('notifications') }}</h2>
            @if ($scReadAllUrl = \App\Services\SellerCenter\Shell::route('seller.notifications.read-all'))
                <a href="{{ $scReadAllUrl }}">{{ translate('mark_all_read') }}</a>
            @endif
            @if ($scPrefsUrl = \App\Services\SellerCenter\Shell::route('seller.settings.index'))
                <a class="k-round k-round--small" href="{{ $scPrefsUrl }}?section=notifications" aria-label="{{ translate('notification_preferences') }}"><x-k.icon name="settings" :size="16" /></a>
            @endif
        </header>
        @forelse ($scNotifications ?? [] as $notification)
            <a class="k-told__one {{ empty($notification['read']) ? 'is-new' : '' }}" href="{{ $notification['href'] ?? '#' }}">
                <b>{{ $notification['title'] }}</b><small>{{ $notification['meta'] ?? '' }}</small>
            </a>
        @empty
            <div class="k-told__none">
                <x-k.scene name="rings_link" :height="96" />
                <p><b>{{ translate('you_are_up_to_date') }}</b>{{ translate('notifications_about_orders_stock_payouts_and_compliance_appear_here') }}</p>
            </div>
        @endforelse
        @if ($scIssuesUrl = \App\Services\SellerCenter\Shell::route('seller.issues.index'))
            <a class="k-btn k-btn--secondary k-told__way" href="{{ $scIssuesUrl }}">{{ translate('open_issue_center') }}</a>
        @endif
    </div>
</div>
