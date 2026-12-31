@extends('layouts.admin.app')

@section('title', translate('what_to_order'))

@use('App\Services\Marketplace\Buying\BuyingDesk')
@php
    $here = static fn (array $change): string => route('admin.marketplace.purchase-orders.suggested', array_filter([...$asked, ...$change], filled(...)));
    $isToOrder = $asked['view'] === BuyingDesk::TO_ORDER;
    $isNarrowed = $asked['supplier'] !== null || $asked['country'] !== null || $asked['warehouse'] !== null || $asked['search'] !== '';
    $stops = ['gone' => translate('gone_today'), 'this_week' => translate('within_a_week'), 'next_week' => translate('within_two_weeks'), 'later' => translate('after_that')];
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_to_order')" :subtitle="translate('what_runs_out_and_how_much_of_it_to_order_from_whom')">
            <x-slot:actions>
                <a href="{{ route('admin.marketplace.purchase-orders.index', ['status' => 'draft']) }}" class="k-btn k-btn--secondary">{{ translate('the_drafts') }}</a>
                <a href="{{ route('admin.marketplace.purchase-orders.suggested.export', array_filter($asked, filled(...))) }}" class="k-btn k-btn--secondary"><x-k.icon name="download" :size="16" />{{ translate('export') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-dry" aria-labelledby="dry-title">
            <div class="k-dry__sum">
                <h2 id="dry-title">{{ translate('to_order_now') }}</h2>
                <strong class="k-num">{{ number_format($toOrder) }}</strong>
                <p>{{ translate('they_run_out_before_a_new_delivery_is_here') }}</p>
            </div>
            <ol class="k-dry__road">
                @foreach ($stops as $stop => $name)
                    <li @class(['is-' . $stop, 'is-none' => $steps[$stop] === 0])>
                        <i class="k-dry__bottle" aria-hidden="true"></i>
                        <b class="k-num">{{ number_format($steps[$stop]) }}</b>
                        <span>{{ $name }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="k-dry__rule">
                <span>{{ translate('an_order_lasts') }}: <b>{{ countOf(of: 'day', count: $rule->coverDays()) }}</b></span>
                <span>{{ translate('a_delivery_takes') }}: <b>{{ countOf(of: 'day', count: $rule->deliveryDays()) }}</b></span>
                <span>{{ translate('kept_in_reserve') }}: <b>{{ countOf(of: 'day', count: $rule->reserveDays()) }}</b></span>
                <a href="{{ route('admin.settings.policies.group', ['group' => 'inventory']) }}">{{ translate('change_the_rule') }}</a>
            </p>
        </section>

        @if (!$isCounted)
            <form class="k-first-count" action="{{ route('admin.marketplace.purchase-orders.suggested.count') }}" method="post">
                @csrf
                <x-k.word>{{ translate('how_fast_the_goods_sell_is_counted_every_night') }}</x-k.word>
                <button class="k-btn k-btn--primary">{{ translate('count_it_now') }}</button>
            </form>
        @endif

        <form method="get" class="k-sieve k-sieve--buying">
            <div class="k-sieve__which">
                <x-k.choose for="buying-view" look="words" :label="translate('which_goods')">
                    <x-k.choice :value="BuyingDesk::TO_ORDER">{{ translate('to_order') }}: <span class="k-num">{{ number_format($toOrder) }}</span></x-k.choice>
                    <x-k.choice :value="BuyingDesk::UNSURE">{{ translate('without_a_number') }}: <span class="k-num">{{ number_format($unsure) }}</span></x-k.choice>
                </x-k.choose>
                <select name="view" id="buying-view" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('which_goods') }}">
                    <option value="{{ BuyingDesk::TO_ORDER }}" @selected($isToOrder)>{{ translate('to_order') }}</option>
                    <option value="{{ BuyingDesk::UNSURE }}" @selected(!$isToOrder)>{{ translate('without_a_number') }}</option>
                </select>
            </div>
            <div class="k-sieve__more">
                <select name="supplier" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('supplier') }}">
                    <option value="">{{ translate('all_suppliers') }}</option>
                    @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected($asked['supplier'] === $supplier->id)>{{ $supplier->name }}@if ($ofSuppliers[$supplier->id] ?? 0) ({{ $ofSuppliers[$supplier->id] }})@endif</option>@endforeach
                    <option value="0" @selected($asked['supplier'] === 0)>{{ translate('without_a_supplier') }}@if ($ofSuppliers[0] ?? 0) ({{ $ofSuppliers[0] }})@endif</option>
                </select>
                @if ($countries !== [])
                    <select name="country" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('country') }}">
                        <option value="">{{ translate('all_countries') }}</option>
                        @foreach ($countries as $country => $name)<option value="{{ $country }}" @selected($asked['country'] === $country)>{{ $name }}</option>@endforeach
                    </select>
                @endif
                @if ($warehouses->count() > 1)
                    <select name="warehouse" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('warehouse') }}">
                        <option value="">{{ translate('all_warehouses') }}</option>
                        @foreach ($warehouses as $warehouseId => $name)<option value="{{ $warehouseId }}" @selected($asked['warehouse'] === $warehouseId)>{{ $name }}</option>@endforeach
                    </select>
                @endif
                <div class="k-search"><x-k.icon name="search" :size="15" /><input type="search" name="search" class="k-input" value="{{ $asked['search'] }}" placeholder="{{ translate('name_or_code') }}" aria-label="{{ translate('name_or_code') }}"></div>
            </div>
        </form>
        @if ($asked['warehouse'] !== null)<x-k.word>{{ translate('these_goods_stand_in_this_warehouse_the_number_is_for_all_warehouses_together') }}</x-k.word>@endif

        @if ($lines->isEmpty())
            <x-k.empty :scene="$isNarrowed ? 'search_none' : 'bottle_full'" :title="translate($isNarrowed ? 'nothing_here_is_like_this' : ($isToOrder ? 'nothing_has_to_be_ordered_today' : 'every_product_here_has_a_number'))" :text="translate($isToOrder ? 'what_you_have_and_what_is_on_its_way_lasts_until_a_new_delivery' : 'goods_with_too_few_sales_or_a_near_expiry_date_would_stand_here')">
                @if ($isNarrowed)
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ $here(['supplier' => null, 'country' => null, 'warehouse' => null, 'search' => null]) }}">{{ translate('show_all') }}</a></x-slot:action>
                @endif
            </x-k.empty>
        @elseif ($isToOrder)
            <form action="{{ route('admin.marketplace.purchase-orders.suggested.draft') }}" method="post" data-k-basket data-money="{{ json_encode((object) $money) }}">
                @csrf
                @if ($errors->any())<x-k.word tone="danger">@foreach (array_unique($errors->all()) as $wrong)<span>{{ $wrong }}</span>@endforeach</x-k.word>@endif
                <label class="k-needs__all"><input type="checkbox" class="k-tick" data-k-take-all> {{ translate('tick_all_on_this_page') }}</label>
                <ol class="k-needs">
                    @foreach ($lines as $line)@include('admin-views.marketplace.partials.supply._need', ['i' => $loop->index, 'kind' => $line['kind'], 'advice' => $line['advice'], 'one' => $goods[$line['kind']->productId] ?? null, 'was' => (int) old('lines.' . $loop->index . '.product_id') === $line['kind']->productId ? old('lines.' . $loop->index) : null])@endforeach
                </ol>
                <div class="k-needs__foot">
                    <p>{{ translate('ticked_lines') }}: <b class="k-num" data-k-taken>0</b> <span>{{ translate('drafts') }}: <b class="k-num" data-k-drafts>0</b></span><small>{{ translate('one_draft_for_each_supplier_nothing_is_sent') }}</small></p>
                    <button class="k-btn k-btn--primary">{{ translate('write_the_drafts') }}</button>
                </div>
            </form>
        @else
            <ol class="k-needs">
                @foreach ($lines as $line)@include('admin-views.marketplace.partials.supply._need', ['i' => null, 'kind' => $line['kind'], 'advice' => $line['advice'], 'one' => $goods[$line['kind']->productId] ?? null, 'was' => null])@endforeach
            </ol>
        @endif
        @if ($lines->hasPages()){{ $lines->links() }}@endif
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="buying-terms" aria-labelledby="buying-terms-title" data-k-terms-drawer @if ($errors->hasAny(['smallest_order', 'carton_of', 'supplier_id'])) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="buying-terms-title">{{ translate('how_a_supplier_sends_it') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.purchase-orders.suggested.terms') }}" method="post">
            @csrf
            <input type="hidden" name="product_id" value="{{ old('product_id') }}">
            <p class="k-newone__of"><bdi data-k-terms-name></bdi></p>
            <x-k.field :label="translate('supplier')" for="terms-supplier" required :error="$errors->first('supplier_id')">
                <select name="supplier_id" id="terms-supplier" class="form-control" required>
                    <option value="">{{ translate('choose_a_supplier') }}</option>
                    @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>@endforeach
                </select>
            </x-k.field>
            <div class="k-newone__two">
                <x-k.field :label="translate('smallest_order')" for="terms-smallest" :hint="translate('pieces')" :error="$errors->first('smallest_order')">
                    <input type="number" name="smallest_order" id="terms-smallest" class="form-control" min="1" inputmode="numeric" value="{{ old('smallest_order') }}">
                </x-k.field>
                <x-k.field :label="translate('pieces_in_a_carton')" for="terms-carton" :hint="translate('pieces')" :error="$errors->first('carton_of')">
                    <input type="number" name="carton_of" id="terms-carton" class="form-control" min="1" inputmode="numeric" value="{{ old('carton_of') }}">
                </x-k.field>
            </div>
            <label class="k-needs__all"><input type="checkbox" class="k-tick" name="is_usual" value="1" @checked(old('is_usual'))> {{ translate('it_is_usually_ordered_from_this_supplier') }}</label>
            <button class="k-btn k-btn--primary">{{ translate('save') }}</button>
        </form>
    </div>
@endsection
