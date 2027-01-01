@extends('layouts.admin.app')

@section('title', translate('provider_fulfillments'))

@section('content')
    @php
        use App\Services\Fulfillment\RoadOfAParcel;

        $kept = array_diff_key($filters, ['stop' => true, 'status' => true, 'attention' => true, 'q' => true]);
        $list = static fn (array $asked = []): string => route('admin.fulfillment-providers.fulfillments.index', $asked + $kept);
        $stops = $exits = [];
        foreach (RoadOfAParcel::STOPS as $place => $name) {
            $stops[] = ['key' => "stop-$place", 'label' => translate($name), 'count' => $counts['stops'][$place], 'href' => $list(['stop' => $place])];
        }
        foreach (['cancelled' => 1, 'returned' => 4] as $left => $after) {
            $exits[] = ['key' => $left, 'label' => translate("fulfillment_status_$left"), 'count' => $counts[$left], 'href' => $list(['status' => $left]), 'after' => $after];
        }
        $stands = isset($filters['stop']) ? "stop-{$filters['stop']}" : (($filters['status'] ?? '') ?: 'all');
        $isAsked = array_filter($filters, static fn (mixed $value): bool => filled($value)) !== [];
    @endphp
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('provider_fulfillments')" :subtitle="translate('provider_fulfillments_subtitle')" :back="route('admin.fulfillment-providers.index')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="history" :href="route('admin.fulfillment-providers.logs')">{{ translate('what_was_said_between_us') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($counts['all'] > 0)
            <x-k.journey class="k-parcels__roads" :all="['label' => translate('all'), 'count' => $counts['all'], 'href' => $list()]" :at="$stands" :steps="$stops" :exits="$exits" aria-label="{{ translate('where_the_parcels_are') }}" />
        @endif

        <form method="GET" action="{{ route('admin.fulfillment-providers.fulfillments.index') }}" class="k-parcels__ask" role="search">
            @if (!empty($filters['account']))<input type="hidden" name="account" value="{{ $filters['account'] }}">@endif
            @isset($filters['stop'])<input type="hidden" name="stop" value="{{ $filters['stop'] }}">@endisset
            <div class="k-parcels__find">
                <label class="visually-hidden" for="filter-q">{{ translate('search') }}</label>
                <input class="form-control" id="filter-q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ translate('reference_order_or_tracking') }}">
                <button class="k-round" type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
            </div>
            <x-k.choose for="filter-provider" look="words" :label="translate('provider')">
                <x-k.choice value="">{{ translate('all') }}</x-k.choice>
                @foreach ($providers as $provider)<x-k.choice :value="$provider->value">{{ config("fulfillment.providers.{$provider->value}.label") }}</x-k.choice>@endforeach
            </x-k.choose>
            <select class="form-select" id="filter-provider" name="provider" onchange="this.form.requestSubmit()">
                <option value="">{{ translate('all') }}</option>
                @foreach ($providers as $provider)
                    <option value="{{ $provider->value }}" @selected(($filters['provider'] ?? '') === $provider->value)>{{ config("fulfillment.providers.{$provider->value}.label") }}</option>
                @endforeach
            </select>
            <label class="visually-hidden" for="filter-status">{{ translate('status') }}</label>
            <select class="form-select" id="filter-status" name="status" onchange="this.form.requestSubmit()">
                <option value="">{{ translate('every_status') }}</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ translate($status->labelKey()) }}</option>
                @endforeach
            </select>
            <label class="k-parcels__only" for="filter-attention"><input class="k-switch" type="checkbox" id="filter-attention" name="attention" value="1" @checked(!empty($filters['attention'])) onchange="this.form.requestSubmit()">{{ translate('needs_attention_only') }}</label>
            @if ($isAsked)<a class="k-btn k-btn--quiet k-btn--sm" href="{{ route('admin.fulfillment-providers.fulfillments.index') }}"><x-k.icon name="close" :size="15" />{{ translate('reset') }}</a>@endif
        </form>

        @if ($fulfillments->isEmpty())
            <x-k.empty scene="van_drive" :title="translate($isAsked ? 'no_parcel_like_this' : 'no_provider_fulfillments')" :text="translate($isAsked ? 'try_another_reference_or_take_a_filter_away' : 'no_provider_fulfillments_help')" />
        @else
            <ul class="k-parcels">
                @foreach ($fulfillments as $fulfillment)
                    @php
                        $country = $fulfillment->accountCountry();
                    @endphp
                    <li>
                        <a class="k-goods k-parcels__goods" href="{{ route('admin.fulfillment-providers.fulfillments.show', $fulfillment->id) }}" tabindex="-1" aria-hidden="true">
                            @forelse ($fulfillment->items->take(2) as $item)<img src="{{ getStorageImages(path: $item->product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="62" loading="lazy">@empty<x-k.scene name="parcel" :height="56" />@endforelse
                            @if (($units = $fulfillment->items->sum('quantity')) > 1)<b class="k-num" dir="ltr">×{{ $units }}</b>@endif
                        </a>
                        <div class="k-parcels__who">
                            <h2><a href="{{ route('admin.fulfillment-providers.fulfillments.show', $fulfillment->id) }}" class="k-num">{{ $fulfillment->reference }}</a></h2>
                            <p><a href="{{ route('admin.orders.details', ['id' => $fulfillment->order_id]) }}">{{ translate('order') }} <span class="k-num">#{{ $fulfillment->order_id }}</span></a><span><bdi>{{ config("fulfillment.providers.{$fulfillment->provider}.label", $fulfillment->provider) }}</bdi>@if (\App\Services\Storefront\StorefrontChoice::isTold(country: $country))<x-k.flag :market="$country" />@endif</span></p>
                        </div>
                        <div class="k-parcels__road">
                            @include('admin-views.fulfillment.partials._status-badge', ['status' => $fulfillment->status])
                            @include('admin-views.fulfillment.partials._road', ['parcel' => $fulfillment])
                            @if ($fulfillment->hold_reason && $fulfillment->status === \App\Enums\Fulfillment\FulfillmentStatus::Held)
                                <p>{{ translate($fulfillment->hold_reason) }}</p>
                            @endif
                            @if ($fulfillment->last_error_message && in_array($fulfillment->status, [\App\Enums\Fulfillment\FulfillmentStatus::Failed, \App\Enums\Fulfillment\FulfillmentStatus::RetryWait, \App\Enums\Fulfillment\FulfillmentStatus::NeedsAttention], true))
                                <p>{{ \Illuminate\Support\Str::limit($fulfillment->last_error_message, 80) }}</p>
                            @endif
                        </div>
                        <div class="k-parcels__what">
                            <p>{{ translate('items') }}: <b class="k-num">{{ $fulfillment->items->sum('quantity') }}</b></p>
                            @if ($fulfillment->payment_mode === \App\Enums\Fulfillment\PaymentMode::CashOnDelivery)
                                <p>{{ translate('cash_to_collect') }}: <b class="k-num">{{ besideItsCode(written: amountInFigures(amount: (float) $fulfillment->cod_amount, decimals: $fulfillment->money_decimals, currencyCode: $fulfillment->currency), currencyCode: $fulfillment->currency) }}</b></p>
                            @else
                                <p>{{ translate('payment_mode_' . $fulfillment->payment_mode->value) }}</p>
                            @endif
                        </div>
                        <div class="k-parcels__when">
                            <p class="k-num">{{ $fulfillment->tracking_number ?? translate('no_number_yet') }}</p>
                            @if ($fulfillment->updated_at)<p><time datetime="{{ $fulfillment->updated_at->toIso8601String() }}" title="{{ translate('updated') }}">{{ dateForItsReaders($fulfillment->updated_at, 'j M, g:i A') }}</time></p>@endif
                        </div>
                        <a class="k-round" href="{{ route('admin.fulfillment-providers.fulfillments.show', $fulfillment->id) }}" aria-label="{{ translate('view') }} {{ $fulfillment->reference }}"><x-k.icon name="chevron-end" directional :size="18" /></a>
                    </li>
                @endforeach
            </ul>
            {{ $fulfillments->links() }}
        @endif
    </div>
@endsection
