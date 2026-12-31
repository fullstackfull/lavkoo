{{-- The room of a person who looks after the own page: smaller than a panel, in the same clothes. $at names the page that is open. --}}
@php
    use App\Models\Profile\ProfileChangeRequest;
    use App\Services\Profiles\Commission\CommissionStage;
    use App\Services\Profiles\Credit\ProfileLinks;
    use App\Services\Profiles\ProfileSettingWords;
    use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;

    $__state = $last?->state;
    $__isOpen = in_array($__state, [ProfileChangeRequest::DRAFT, ProfileChangeRequest::SENT_BACK], true) && $parts !== [];
    $__isWaiting = $__state === ProfileChangeRequest::WAITING;
@endphp
<!DOCTYPE html>
<html lang="{{ \App\Services\Localization\LanguageOfAFolder::of(str_replace('_', '-', app()->getLocale())) }}" dir="{{ session()->get('direction') ?? 'ltr' }}"{{ \App\Services\Localization\NamesOfTheMonths::onAPage() }}>
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="nofollow, noindex">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title')</title>
    <link rel="shortcut icon" href="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'own-icon') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/libs/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/libs/bootstrap/bootstrap.rtl.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/admin/css/style.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/admin/css/custom.css') }}">
    {!! ToastMagic::styles() !!}
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/kohl/css/console.css') }}">
    <link rel="expect" href="#k-page-stands" blocking="render">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/css/panels.css') }}">
    @include('layouts.partials._script-words')
</head>
@include('layouts.partials._panel-words')
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/panels.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/motion.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/forms.js') }}"></script>
<body class="k k-console v2-active k-own">
<x-k.area name="people" script />

<header class="k-own__top">
    <a class="k-own__logo" href="{{ route('member.page') }}"><img src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'own-logo') }}" alt="{{ getWebConfig(name: 'company_name') }}"></a>
    <span class="k-own__who">
        <b><bdi>{{ $card['name'] ?: $profile->slug }}</bdi></b>
        <x-k.avatar :src="$card['avatar']" :name="$card['name']" />
    </span>
    <form method="post" action="{{ route('member.logout') }}">@csrf<button class="k-btn k-btn--ghost">{{ translate('sign_out') }}</button></form>
</header>

<main class="k-own__room k-people">
    <x-k.page-header :title="translate('my_page')" :subtitle="translate('customers_see_your_changes_after_the_shop_approves_them')">
        @if ($__shared = app(ProfileLinks::class)->pageToShare($member->profile))
            <x-slot:actions>@include('web-views.member._share', ['shared' => ['page-0' => ['address' => $__shared]], 'choice' => 'page-0', 'named' => $card['name'], 'looks' => 'k-btn k-btn--secondary', 'word' => translate('share_my_page')])</x-slot:actions>
        @endif
    </x-k.page-header>
    <x-k.tabs :items="array_values(array_filter([
        ['label' => $member->may('words') || !$member->may('pictures') ? translate('my_words_and_pictures') : translate('pictures'), 'href' => route('member.page'), 'active' => $at === 'page'],
        $member->may('goods') ? ['label' => translate('products_i_recommend'), 'href' => route('member.goods'), 'active' => $at === 'goods'] : null,
        $member->may('look') ? ['label' => translate('the_look'), 'href' => route('member.look'), 'active' => $at === 'look'] : null,
        app(ProfileLinks::class)->areSeen() ? ['label' => translate('my_links_and_figures'), 'href' => route('member.links'), 'active' => $at === 'links'] : null,
        app(CreatorAdvice::class)->isSeen() ? ['label' => translate('advice_for_my_page'), 'href' => route('member.advice'), 'active' => $at === 'advice'] : null,
        app(CommissionStage::class)->isSeen() ? ['label' => translate('what_i_earn'), 'href' => route('member.earnings'), 'active' => $at === 'earnings'] : null,
        ['label' => translate('password'), 'href' => route('member.password'), 'active' => $at === 'password'],
    ]))" />

    @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @if ($__state === ProfileChangeRequest::SENT_BACK)
        <div class="k-word k-word--warning" role="status"><x-k.icon name="undo" :size="17" /><div><b>{{ translate('the_shop_asks_you_to_change_something') }}</b><p dir="auto">{{ $last->reason }}</p></div></div>
    @endif

    @if ($__isOpen || $__isWaiting)
        <section class="k-pane k-people__room k-own__way" aria-label="{{ translate('where_your_changes_are') }}">
            <x-k.steps :items="[translate('you_write'), translate('the_shop_reads'), translate('customers_see_it')]" :at="$__isWaiting ? 1 : 0" />
            <p class="k-own__parts">{{ translate('you_changed') }}: {{ sideBySide(array_map(ProfileSettingWords::ability(...), $parts)) }}</p>
            <div class="k-own__do">
                <form method="post" action="{{ route('member.look-at') }}" target="_blank">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="eye" :size="16" /> {{ translate('look_at_the_page') }}</button></form>
                @if ($__isWaiting)
                    <form method="post" action="{{ route('member.take-back') }}">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="undo" :size="16" /> {{ translate('take_it_back') }}</button></form>
                @else
                    <form method="post" action="{{ route('member.throw-away') }}">@csrf<button class="k-btn k-btn--ghost" data-k-sure="{{ translate('throw_your_changes_away_question') }}">{{ translate('throw_my_changes_away') }}</button></form>
                    <form method="post" action="{{ route('member.send') }}">@csrf<button class="k-btn k-btn--primary"><x-k.icon name="send" :size="16" /> {{ translate('send_to_the_shop') }}</button></form>
                @endif
            </div>
        </section>
    @elseif ($__state === ProfileChangeRequest::APPROVED)
        <div class="k-word k-word--good" role="status"><x-k.icon name="check" :size="17" /><p>{{ translate('your_last_changes_were_approved') }}: {{ dateForItsReaders($last->decided_at, 'j F Y') }}</p></div>
    @endif

    <fieldset class="k-people k-own__sheet" @disabled($isLocked)>@yield('content')</fieldset>
</main>
<i id="k-page-stands" hidden></i>

<script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/backend/libs/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/single-image-upload.js') }}"></script>
{!! ToastMagic::scripts() !!}
@stack('script')
</body>
</html>
