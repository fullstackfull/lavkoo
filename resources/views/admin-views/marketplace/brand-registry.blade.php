@extends('layouts.admin.app')

@section('title', translate('brand_registry'))

@section('content')
    <x-k.area name="trade" script />
    @php
        $asked = $claims->filter(static fn ($claim): bool => $claim->isPending());
        $answered = $claims->reject(static fn ($claim): bool => $claim->isPending());
        [$asked, $forNoBrand] = $asked->partition(static fn ($claim): bool => $claim->brand !== null);
    @endphp
    <div class="content container-fluid">
        <x-k.page-header :title="translate('brand_registry')" :subtitle="translate('decide_who_may_sell_under_a_brand_and_on_what_evidence')">
            <x-slot:actions>
                <form class="k-callup" method="get">
                    <select name="status" class="form-control" aria-label="{{ translate('status') }}" onchange="this.form.submit()">
                        <option value="">{{ translate('all_statuses') }}</option>
                        @foreach (['submitted','under_review','approved','rejected','revoked','draft'] as $status)
                            <option value="{{ $status }}" {{ $statusFilter === $status ? 'selected' : '' }}>{{ translate($status) }}</option>
                        @endforeach
                    </select>
                </form>
            </x-slot:actions>
        </x-k.page-header>

        <form class="k-watch {{ $enforcing ? 'is-on' : '' }}" action="{{ route('admin.marketplace.brand-registry.enforcement') }}" method="post">
            @csrf
            <label class="k-yesno">
                <input class="k-switch" type="checkbox" name="enforce" value="1" {{ $enforcing ? 'checked' : '' }}>
                <span>
                    <b>{{ translate('refuse_listings_under_a_brand_the_seller_is_not_entitled_to_sell') }}</b>
                    <small>{{ translate('off_by_default_while_off_mismatches_are_reported_to_sellers_but_nothing_is_blocked') }}. {{ translate('a_brand_nobody_has_claimed_stays_open_to_everybody') }}.</small>
                </span>
            </label>
            <button class="k-btn k-btn--secondary" data-k-sure="{{ translate('press_again_to_change_it_for_every_shop') }}">{{ translate('save_settings') }}</button>
        </form>

        @if ($claims->isEmpty())
            <x-k.empty scene="rings_link" :title="translate('no_brand_claims_yet')" />
        @endif
        @if ($asked->isNotEmpty())
            <h2 class="k-title">{{ translate('they_ask_for_a_seal') }}</h2>
            <div class="k-asks">
                @foreach ($asked as $claim)
                    @include('admin-views.marketplace.partials._claim', ['shop' => $shops[$claim->seller_id] ?? null, 'counted' => $exposure[$claim->id] ?? []])
                @endforeach
            </div>
        @endif
        @if ($forNoBrand->isNotEmpty())
            <details class="k-gone" @if ($asked->isEmpty()) open @endif>
                <summary><b>{{ translate('claims_for_brands_that_are_no_longer_there') }}</b> <span class="k-num">{{ $forNoBrand->count() }}</span></summary>
                <div class="k-asks">
                    @foreach ($forNoBrand as $claim)
                        @include('admin-views.marketplace.partials._claim', ['shop' => $shops[$claim->seller_id] ?? null, 'counted' => $exposure[$claim->id] ?? []])
                    @endforeach
                </div>
            </details>
        @endif
        @if ($answered->isNotEmpty())
            <h2 class="k-title">{{ translate('already_decided') }}</h2>
            <div class="k-seals">
                @foreach ($answered as $claim)
                    @include('admin-views.marketplace.partials._claim', ['shop' => $shops[$claim->seller_id] ?? null, 'counted' => $exposure[$claim->id] ?? []])
                @endforeach
            </div>
        @endif
        @if ($claims instanceof \Illuminate\Contracts\Pagination\Paginator || $claims instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <div class="mt-3">{{ $claims->links() }}</div>
        @endif
    </div>
@endsection
