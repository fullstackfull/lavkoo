@extends('layouts.seller.app')

@section('title', translate($issue->title))

@php
    use App\Services\SellerCenter\Copy;
    use App\Services\SellerCenter\IssueAction;
    use App\Services\SellerCenter\Moment;
    use App\Services\SellerCenter\Shell;
    use Illuminate\Support\Carbon;

    $action = IssueAction::resolve($issue->action_key, $issue->action_params);
    $title = translate($issue->title);
    $escalations = $issue->metadata['escalations'] ?? [];
    $scenes = ['orders' => 'parcel_open', 'shipping' => 'van', 'inventory' => 'bottle_low', 'catalog' => 'shelf', 'pricing' => 'ticket', 'returns' => 'rings_apart', 'finance' => 'receipt', 'integrations' => 'rings_link'];
    $kinds = ['product' => 'products', 'product_group' => 'products', 'catalog_check' => 'products', 'pricing_check' => 'products', 'brand' => 'products', 'order' => 'orders', 'order_state' => 'orders', 'shipment_group' => 'orders', 'finance_check' => 'orders', 'refund_request' => 'returns', 'return_group' => 'returns'];
    $moreProducts = max(0, count((array) ($issue->action_params['product_ids'] ?? [])) - $touched['products']->count());
@endphp

@section('content')
    <x-k.page-header :title="$title" :back="route('seller.issues.index')" :backLabel="translate('nav_issue_center')" />

    <article class="k-pane k-epistle is-{{ $issue->severity }}">
        <header>
            <x-k.scene :name="$scenes[$issue->category] ?? 'bell'" :height="104" />
            <p class="k-epistle__when">{{ translate('noticed_on') }} {{ dateForItsReaders($issue->first_detected_at, 'l j F, g:i A') }}</p>
            <span class="k-epistle__stamp">{{ translate($issue->isLive() ? $issue->severity : $issue->status) }}</span>
        </header>

        <section class="k-epistle__lead">
            <p dir="auto">{{ $issue->body ?: $title }}</p>
            @if ($issue->isLive() && $issue->due_at)
                <div class="k-epistle__due"><span>{{ translate('it_has_time_until') }}</span> @include('seller-views.partials._due', ['at' => $issue->due_at, 'withDay' => true])</div>
            @endif
        </section>

        <section>
            <h2>{{ translate('why_it_matters') }}</h2>
            <p>{{ translate($kinds[$issue->entity_type] ?? 'items') }}: <b class="k-num">{{ number_format($issue->affected_count) }}</b></p>
            @if ($issue->impactInOneCurrency())<p>{{ translate('estimated_exposure') }}: <b class="k-num">{{ accountMoney(currencyCode: $issue->impactCurrency(), amount: $issue->impactInOneCurrency()) }}</b></p>@endif
            <div class="k-epistle__weight" aria-hidden="true" style="--k-part:{{ (int) $issue->impact_score }}"><i></i></div>
            <p class="k-epistle__quiet">{{ translate('weight_in_your_shop_out_of_a_hundred') }}: <b class="k-num">{{ $issue->impact_score }}</b></p>
        </section>

        @if ($issue->isLive())
            <section>
                <h2>{{ translate('what_to_do') }}</h2>
                <p>{{ translate('it_closes_by_itself_when_the_cause_is_gone') }}</p>
                @if ($action['href'])<a class="k-btn k-btn--primary" href="{{ $action['href'] }}">{{ $action['label'] }}</a>@endif
            </section>
        @endif

        @if ($touched['products']->isNotEmpty() || $touched['orders'] !== [] || !empty($issue->action_params['barcodes']))
            <section>
                <h2>{{ translate('what_it_touches') }}</h2>
                @if ($touched['products']->isNotEmpty())
                    <ul class="k-epistle__goods">
                        @foreach ($touched['products'] as $product)
                            <li><a @if ($goodsUrl = Shell::route('seller.products.index', ['ids' => $product->id])) href="{{ $goodsUrl }}" @endif>
                                <img src="{{ getStorageImages(path: $touched['pictures'][$product->id] ?? null, type: 'backend-product') }}" alt="" width="52" height="62" loading="lazy">
                                <b dir="auto">{{ $product->getRawOriginal('name') }}</b>
                                <span>{{ translate('stock') }}: <span class="k-num">{{ number_format((int) $product->current_stock) }}</span></span>
                            </a></li>
                        @endforeach
                    </ul>
                    @if ($moreProducts > 0 && $action['href'])<p><a href="{{ $action['href'] }}">{{ Copy::line('and_n_more', ['count' => $moreProducts]) }}</a></p>@endif
                @endif
                @if ($touched['orders'] !== [])
                    <ul class="k-epistle__orders">
                        @foreach (array_slice($touched['orders'], 0, 20) as $orderId)<li><a class="k-chip" @if ($orderUrl = Shell::route('seller.orders.show', $orderId)) href="{{ $orderUrl }}" @endif>{{ translate('order') }} <bdi class="k-num">{{ $orderId }}</bdi></a></li>@endforeach
                        @if (count($touched['orders']) > 20 && $action['href'])<li><a href="{{ $action['href'] }}">{{ Copy::line('and_n_more', ['count' => count($touched['orders']) - 20]) }}</a></li>@endif
                    </ul>
                @endif
                @if (!empty($issue->action_params['barcodes']))
                    <ul class="k-epistle__orders">@foreach (array_slice((array) $issue->action_params['barcodes'], 0, 20) as $barcode)<li><span class="k-chip"><bdi class="k-num" dir="ltr">{{ $barcode }}</bdi></span></li>@endforeach</ul>
                @endif
            </section>
        @endif

        <section>
            <h2>{{ translate('its_story') }}</h2>
            <x-k.story>
                @if ($issue->resolved_at)
                    <x-k.moment state="now" icon="check" :name="translate($issue->resolution_type === 'auto' ? 'resolved_automatically' : 'resolved')" :when="Moment::stamp($issue->resolved_at)" />
                @else
                    <x-k.moment state="ahead" icon="check" :name="translate('it_closes_by_itself_when_the_cause_is_gone')" />
                    @if ($issue->last_detected_at && $issue->detection_count > 1)<x-k.moment state="now" icon="eye" :name="translate('it_was_still_so_when_we_looked_last')" :when="Moment::stamp($issue->last_detected_at)" />@endif
                @endif
                @foreach (array_reverse($escalations) as $escalation)
                    <x-k.moment icon="trend-up" :name="translate('severity_raised_from') . ' ' . translate($escalation['from'] ?? '') . ' ' . translate('to') . ' ' . translate($escalation['to'] ?? '')" :when="isset($escalation['at']) ? Moment::stamp(Carbon::parse($escalation['at'])) : null">
                        @if ($escalation['reason'] ?? null){{ translate($escalation['reason']) }}@endif
                    </x-k.moment>
                @endforeach
                <x-k.moment icon="alert" :name="translate('noticed_for_the_first_time')" :when="Moment::stamp($issue->first_detected_at)" />
            </x-k.story>
        </section>
    </article>
@endsection
