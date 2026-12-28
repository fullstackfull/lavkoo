{{-- The parts the website is built from (components/lk), in the look that is published. Nothing here is sold, sent or saved. The frame of the shop is seen in the shop; docs/design-system/README.md §12 names each part. --}}
@php
    $settings = app(\App\Services\Theme\StorefrontThemeRenderer::class)->publishedGlobalSettings(app(\App\Services\Theme\ThemeManager::class));
    $look = $settings['experience'] ?? app(\App\Services\Theme\Experience\ExperienceResolver::class)->resolve(own: []);
    $money = static fn (float $amount): string => webCurrencyConverter(amount: $amount);
    $picture = dynamicAsset(path: 'public/assets/lavkoo/scenes/gift.webp');
    $someone = [translate('name'), translate('phone_number')];
    $pages = new \Illuminate\Pagination\LengthAwarePaginator(items: range(1, 12), total: 96, perPage: 12, currentPage: 3, options: ['path' => url()->current()]);
    $stations = [
        ['name' => translate('order_placed'), 'icon' => 'orders', 'state' => 'done'],
        ['name' => translate('confirmed'), 'icon' => 'check', 'state' => 'done'],
        ['name' => translate('out_for_delivery'), 'icon' => 'truck', 'state' => 'now'],
        ['name' => translate('delivered'), 'icon' => 'home', 'state' => 'ahead'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session('direction') ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ translate('the_shop') }} · {{ translate('Design_System') }}</title>
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/theme.css') }}">
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/style.css') }}">
    @if ($settings)
        @include('partials.theme-global-tokens', ['themeSettings' => $settings])
    @endif
    @include('partials.experience.head', ['experience' => $look])
    <style>
        body.lk { padding: 24px 0 60px; }
        .is-gallery { display: grid; gap: 28px; padding-block: 36px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); align-items: stretch; }
        .is-gallery .is-row { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
        .is-gallery .is-stack { display: grid; gap: 16px; }
        .is-gallery .is-across { grid-column: 1 / -1; }
        .is-gallery code { display: block; margin-bottom: 12px; background: none; color: var(--lk-muted-text); font-size: 13px; direction: ltr; text-align: start; }
        .is-gallery .lk-receipt + .is-row { margin-top: 20px; }
        .is-gallery .is-lamp code { color: inherit; }
    </style>
</head>
<body id="top" class="lk" @foreach (\App\Services\Theme\Experience\ExperienceStyles::attributes($look) as $name => $value) {{ $name }}="{{ $value }}" @endforeach>
    <div class="container"><x-lk.stage :title="translate('the_shop')" :text="translate('Design_System')">
        <x-slot:do>
            <x-lk.button kind="main" icon="orders" onclick="lk.say(this.textContent)">{{ translate('add_to_cart') }}</x-lk.button>
            <x-lk.button :href="route('admin.design-system')">{{ translate('Design_System') }}</x-lk.button>
        </x-slot:do>
        <x-slot:scene><x-lk.scene name="bag_full" :height="260" early /></x-slot:scene>
    </x-lk.stage></div>

    <main class="container">
        <x-lk.page-head :title="translate('products')" :text="translate('the_shop')" :to="[translate('products') => null]">
            <x-lk.tabs :label="translate('products')"><button type="button" aria-selected="true">{{ translate('all') }}</button><button type="button">{{ translate('new') }}</button><button type="button">{{ translate('free_shipping') }}</button></x-lk.tabs>
        </x-lk.page-head>

        <div class="is-gallery">
            <x-lk.pane :title="translate('buttons')">
                <code>x-lk.button · chip · notice</code>
                <div class="is-stack">
                    <div class="is-row"><x-lk.button kind="main">{{ translate('save') }}</x-lk.button><x-lk.button>{{ translate('cancel') }}</x-lk.button><x-lk.button kind="line" icon="search">{{ translate('search') }}</x-lk.button><x-lk.button kind="back">{{ translate('remove') }}</x-lk.button><x-lk.button kind="text">{{ translate('all') }}</x-lk.button></div>
                    <div class="is-row"><x-lk.button kind="main" small>{{ translate('small') }}</x-lk.button><x-lk.button kind="round" icon="heart" :label="translate('add_to_wishlist')" /><x-lk.button kind="round" icon="bell" :label="translate('notifications')" /><x-lk.button kind="main" disabled>{{ translate('save') }}</x-lk.button>
                        <x-lk.button kind="main" onclick="lk.waits(this); setTimeout(() => lk.done(this), 1600)">{{ translate('add_to_cart') }}</x-lk.button></div>
                    <div class="is-row"><x-lk.chip on>{{ translate('all') }}</x-lk.chip><x-lk.chip :count="12">{{ translate('new') }}</x-lk.chip><x-lk.chip href="#top">{{ translate('home') }}</x-lk.chip></div>
                    <x-lk.notice kind="good">{{ translate('delivered') }}</x-lk.notice><x-lk.notice kind="warning">{{ translate('something_went_wrong') }}</x-lk.notice>
                </div>
            </x-lk.pane>

            <x-lk.pane :title="translate('name')">
                <code>x-lk.field · select · stepper · switch</code>
                <div class="is-stack">
                    <x-lk.field :label="$someone[0]" for="lk-show-name" icon="user" needed><input id="lk-show-name" type="text"></x-lk.field>
                    <x-lk.field :label="$someone[1]" for="lk-show-phone" :error="translate('this_field_is_required')"><input id="lk-show-phone" type="tel" dir="ltr" aria-invalid="true"></x-lk.field>
                    <x-lk.field :label="translate('size')" for="lk-show-size" free><x-lk.select><select id="lk-show-size"><option>{{ translate('small') }}</option><option>{{ translate('large') }}</option></select></x-lk.select></x-lk.field>
                    <div class="is-row">
                        <x-lk.stepper :label="translate('quantity')"><button type="button" data-lk-step="-1" aria-label="{{ translate('remove') }}"><x-lk.icon name="minus" /></button><input type="number" value="2" min="1" max="9" aria-label="{{ translate('quantity') }}"><button type="button" data-lk-step="1" aria-label="{{ translate('add_to_cart') }}"><x-lk.icon name="plus" /></button></x-lk.stepper>
                        <x-lk.switch :label="translate('notifications')"><input type="checkbox" checked></x-lk.switch>
                    </div>
                </div>
            </x-lk.pane>

            <x-lk.pane :title="translate('payment_method')">
                <code>x-lk.choice</code>
                <div class="is-stack">
                    <x-lk.choice :title="translate('cash_on_delivery')" :text="translate('delivery')"><x-slot:input><input type="radio" name="lk-show" checked></x-slot:input><x-slot:end><x-lk.plate>{{ translate('free') }}</x-lk.plate></x-slot:end></x-lk.choice>
                    <x-lk.choice :title="translate('wallet')" :text="translate('payment_method')"><x-slot:input><input type="radio" name="lk-show"></x-slot:input><x-slot:end>{{ $money(40) }}</x-slot:end></x-lk.choice>
                </div>
            </x-lk.pane>

            <x-lk.pane :title="translate('total')">
                <code>x-lk.receipt · price · stars</code>
                <x-lk.receipt :lines="[['label' => translate('subtotal'), 'value' => $money(120)], ['label' => translate('coupon_discount'), 'value' => $money(20), 'kind' => 'saving'], ['label' => translate('shipping'), 'value' => $money(15)]]" :sum="['label' => translate('total'), 'value' => $money(115)]" />
                <div class="is-row"><x-lk.price :now="$money(72)" :before="$money(90)" saving="20%" /><x-lk.stars :value="4.5" :count="28" /></div>
            </x-lk.pane>

            <x-lk.pane class="is-across" :title="translate('on_the_way')"><code>x-lk.road</code><x-lk.road :stations="$stations" /></x-lk.pane>

            <x-lk.pane lamp :title="translate('free_shipping')"><code>x-lk.pane lamp</code><p>{{ translate('continue_shopping') }}</p></x-lk.pane>
            <x-lk.ticket><b>{{ $money(20) }}</b><span>{{ translate('coupon_discount') }}</span><x-slot:stub><x-lk.button small>{{ translate('copy_code') }}</x-lk.button></x-slot:stub></x-lk.ticket>

            <x-lk.pane><code>x-lk.empty</code><x-lk.empty scene="bag_empty" :title="translate('Your_Cart_is_Empty')"><x-lk.button kind="main" :href="route('products')">{{ translate('continue_shopping') }}</x-lk.button></x-lk.empty></x-lk.pane>
            <x-lk.pane>
                <code>x-lk.window · bones · arch</code>
                <div class="is-stack">
                    <div class="is-row"><x-lk.button data-lk-open="lk-show-dialog">{{ translate('open') }}</x-lk.button><x-lk.button data-lk-open="lk-show-drawer" icon="filter">{{ translate('filter') }}</x-lk.button><x-lk.button onclick="lk.say(this.textContent, { kind: 'wrong' })">{{ translate('something_went_wrong') }}</x-lk.button></div>
                    <div class="is-row"><x-lk.arch :src="$picture" style="width:120px" :width="120" :height="150" /><x-lk.bones of="card" style="width:150px" /><x-lk.bones style="flex:1 1 180px" /></div>
                </div>
            </x-lk.pane>
            <x-lk.pager class="is-across" :pages="$pages" />
        </div>
    </main>

    <x-lk.window id="lk-show-dialog" :title="translate('notifications')" :text="translate('Website')"><p>{{ translate('continue_shopping') }}</p><x-slot:foot><x-lk.button data-lk-shut>{{ translate('cancel') }}</x-lk.button><x-lk.button kind="main" data-lk-shut>{{ translate('save') }}</x-lk.button></x-slot:foot></x-lk.window>
    <x-lk.window id="lk-show-drawer" kind="drawer" :title="translate('filter')"><div style="display:grid;gap:12px"><x-lk.choice many :title="translate('new')"><x-slot:input><input type="checkbox" checked></x-slot:input></x-lk.choice><x-lk.choice many :title="translate('free_shipping')"><x-slot:input><input type="checkbox"></x-slot:input></x-lk.choice></div></x-lk.window>

    @include('partials.experience.mode-toggle')
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/signature.js') }}?v={{ @filemtime(public_path('assets/lavkoo/js/signature.js')) ?: 1 }}" defer></script>
</body>
</html>
