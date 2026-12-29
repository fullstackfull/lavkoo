@php
    use App\Services\SellerCenter\Shell;
    $scSeller = auth('seller')->user();
    $doors = app(\App\Services\Marketplace\OpenDoors::class);
    $scStaff = $doors->person()?->staff;
    $scName = $scStaff?->name ?? trim(($scSeller->f_name ?? '') . ' ' . ($scSeller->l_name ?? ''));
@endphp
<header class="v2-header">
    <div class="v2-header-brand">
        <button class="v2-sidebar-toggle" id="v2-sidebar-toggle" type="button" data-v2-tooltip="{{ translate('Collapse_sidebar') }}" aria-label="{{ translate('Toggle_sidebar') }}"
                data-v2-tip-expanded="{{ translate('Collapse_sidebar') }}" data-v2-tip-collapsed="{{ translate('Expand_sidebar') }}">
            <svg class="v2-sb-icon v2-sb-collapse" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/><path d="M21 4v16"/></svg>
            <svg class="v2-sb-icon v2-sb-expand" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/><path d="M3 4v16"/></svg>
        </button>
    </div>

    <nav class="v2-crumbs" id="v2-header-crumbs" aria-label="{{ translate('Breadcrumb') }}"></nav>

    <div class="v2-header-right">
        <button class="v2-search-btn k-seek-open" type="button" data-k-seek-open aria-label="{{ translate('search') }}" aria-keyshortcuts="Meta+K Control+K">
            <x-k.icon name="search" :size="17" /><span>{{ translate('search') }}</span><kbd dir="ltr">⌘K</kbd>
        </button>

        {{-- How close the rows stand and which language is read are remembered for the person; where the bar has no room they stand in the menu of the account. --}}
        <div class="k-segments k-bar-choice" data-k-segments role="group" aria-label="{{ translate('table_density') }}">
            <a href="{{ route('seller.preferences.density', ['value' => 'compact', 'back' => request()->fullUrl()]) }}" @if (Shell::density() === 'compact') aria-current="true" @endif
               aria-label="{{ translate('compact') }}" data-k-tip="{{ translate('compact') }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg></a>
            <a href="{{ route('seller.preferences.density', ['value' => 'comfortable', 'back' => request()->fullUrl()]) }}" @if (Shell::density() === 'comfortable') aria-current="true" @endif
               aria-label="{{ translate('comfortable') }}" data-k-tip="{{ translate('comfortable') }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 18h16"/><path d="M4 12h16"/></svg></a>
        </div>
        <div class="k-segments k-bar-choice" data-k-segments role="group" aria-label="{{ translate('language') }}">
            <a href="{{ route('seller.preferences.direction', ['value' => 'rtl', 'back' => request()->fullUrl()]) }}" lang="ar" @if (Shell::isRtl()) aria-current="true" @endif aria-label="العربية">ع</a>
            <a href="{{ route('seller.preferences.direction', ['value' => 'ltr', 'back' => request()->fullUrl()]) }}" lang="en" @if (!Shell::isRtl()) aria-current="true" @endif aria-label="English">En</a>
        </div>

        <button class="v2-icon-btn" type="button" id="v2-theme-toggle" data-v2-tooltip="{{ translate('dark_mode') }}" aria-label="{{ translate('dark_mode') }}">
            <svg class="v2-theme-icon v2-theme-moon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>
            <svg class="v2-theme-icon v2-theme-sun" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M19.1 4.9l-1.4 1.4M6.3 17.7l-1.4 1.4"/></svg>
        </button>

        @include('layouts.seller.partials._notifications')

        <a class="v2-icon-btn k-bar-help" href="{{ route('seller.help') }}" data-v2-tooltip="{{ translate('help') }}" aria-label="{{ translate('help') }}"><x-k.icon name="help" :size="19" /></a>

        <div class="v2-dropdown">
            <button class="v2-avatar-wrap" type="button" data-v2-dropdown-toggle data-v2-tooltip="{{ translate('account') }}" aria-label="{{ translate('account') }} {{ $scName }}">
                <span class="v2-avatar"><img src="{{ getStorageImages(path: $scStaff ? '' : ($scSeller->image_full_url ?? ''), type: 'backend-profile') }}" alt=""></span>
                <span class="v2-profile-inline" aria-hidden="true"><span class="v2-profile-inline-name" dir="auto">{{ $scStaff?->name ?? $scSeller->f_name ?? '' }}</span><span class="v2-profile-inline-role">{{ $scRoleLabel ?? translate('owner') }}</span></span>
                <span class="v2-avatar-caret" aria-hidden="true"><x-k.icon name="chevron-down" :size="12" /></span>
            </button>
            <div class="v2-dropdown-menu k-account">
                <p class="k-account__who"><b dir="auto">{{ $scShop->name ?? $scName }}</b><span>{{ $scRoleLabel ?? translate('owner') }}</span><span>{{ translate('seller_id') }} <span class="k-num">{{ $scSeller->id ?? '' }}</span></span></p>

                <div class="k-account__choices">
                    <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('table_density') }}">
                        <a href="{{ route('seller.preferences.density', ['value' => 'compact', 'back' => request()->fullUrl()]) }}" @if (Shell::density() === 'compact') aria-current="true" @endif>{{ translate('compact') }}</a>
                        <a href="{{ route('seller.preferences.density', ['value' => 'comfortable', 'back' => request()->fullUrl()]) }}" @if (Shell::density() === 'comfortable') aria-current="true" @endif>{{ translate('comfortable') }}</a>
                    </div>
                    <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('language') }}">
                        <a href="{{ route('seller.preferences.direction', ['value' => 'rtl', 'back' => request()->fullUrl()]) }}" lang="ar" @if (Shell::isRtl()) aria-current="true" @endif>العربية</a>
                        <a href="{{ route('seller.preferences.direction', ['value' => 'ltr', 'back' => request()->fullUrl()]) }}" lang="en" @if (!Shell::isRtl()) aria-current="true" @endif>English</a>
                    </div>
                </div>

                @if ($doors->open(url('vendor/profile/index')))
                    <a class="v2-dropdown-item" href="{{ url('vendor/profile/index') }}"><x-k.icon name="user" :size="16" />{{ translate('my_profile') }}</a>
                @endif
                @if ($scSettingsUrl = \App\Services\SellerCenter\Shell::route('seller.settings.index'))
                    <a class="v2-dropdown-item" href="{{ $scSettingsUrl }}"><x-k.icon name="languages" :size="16" />{{ translate('language_and_numerals') }}</a>
                    <a class="v2-dropdown-item" href="{{ $scSettingsUrl }}?section=notifications"><x-k.icon name="bell" :size="16" />{{ translate('notification_preferences') }}</a>
                @endif
                <a class="v2-dropdown-item" href="{{ url('vendor/shop/index') }}"><x-k.icon name="store" :size="16" />{{ translate('store_profile') }}</a>
                @if ($scStoreSettingsUrl = \App\Services\SellerCenter\Shell::route('seller.settings.index'))
                    <a class="v2-dropdown-item" href="{{ $scStoreSettingsUrl }}?section=store"><x-k.icon name="settings" :size="16" />{{ translate('store_settings') }}</a>
                @endif
                <a class="v2-dropdown-item" href="{{ route('seller.help') }}#keyboard-shortcuts"><x-k.icon name="help" :size="16" />{{ translate('keyboard_shortcuts') }}</a>
                <div class="v2-dropdown-divider"></div>
                <a class="v2-dropdown-item" href="{{ url('vendor/staff-auth/login') }}"><x-k.icon name="customers" :size="16" />{{ translate('switch_staff_account') }}</a>
                <a class="v2-dropdown-item v2-dropdown-item-danger" href="{{ route('vendor.auth.logout') }}"><x-k.icon name="undo" :size="16" />{{ translate('sign_out') }}</a>
            </div>
        </div>
    </div>
</header>
