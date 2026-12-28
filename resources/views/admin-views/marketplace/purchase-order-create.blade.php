@extends('layouts.admin.app')

@section('title', translate('new_purchase_order'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('new_purchase_order')" :subtitle="translate('it_stays_a_draft_until_you_order_it')" :back="route('admin.marketplace.purchase-orders.index')" />

        @if ($suppliers->isEmpty())
            <x-k.empty scene="van" :title="translate('add_a_supplier_first')" :text="translate('an_order_goes_to_somebody')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.marketplace.suppliers.index') }}">{{ translate('suppliers') }}</a></x-slot:action>
            </x-k.empty>
        @else
            <form class="k-order-paper" action="{{ route('admin.marketplace.purchase-orders.store') }}" method="post" data-k-order-paper>
                @csrf
                <div class="k-order-paper__head">
                    <x-k.field :label="translate('to_whom')" for="order-supplier" required :error="$errors->first('supplier_id')">
                        <select name="supplier_id" id="order-supplier" class="form-control" required>
                            <option value="">{{ translate('select_supplier') }}</option>
                            @foreach ($suppliers as $s)
                                <option value="{{ $s->id }}" @selected((string) old('supplier_id') === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('when_it_should_come')" for="order-day" name="order-day-name" :error="$errors->first('expected_at')">
                        <label class="k-day k-day--field"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="expected_at" id="order-day" value="{{ old('expected_at') }}" aria-label="{{ translate('expected_date') }}"></label>
                    </x-k.field>
                    <x-k.field :label="translate('in_which_money')" for="order-currency" :error="$errors->first('currency')">
                        <select name="currency" id="order-currency" class="form-control">
                            <option value="">{{ translate('not_said') }}</option>
                            @foreach ($currencies as $currency)<option value="{{ $currency->code }}" @selected(old('currency') === $currency->code)>{{ $currency->code }} · {{ $currency->name }}</option>@endforeach
                        </select>
                    </x-k.field>
                </div>

                <h2 class="k-title">{{ translate('what_you_need') }}</h2>
                <ol class="k-order-paper__lines" id="lines">
                    @foreach ($lines as $line)
                        @include('admin-views.marketplace.partials.supply._order-line', ['i' => $loop->index, 'one' => $goods[$line['product_id'] ?? null] ?? null])
                    @endforeach
                </ol>
                <template data-k-line>@include('admin-views.marketplace.partials.supply._order-line', ['i' => '__i__', 'line' => [], 'one' => null])</template>
                <button type="button" class="k-order-paper__more" id="add-line"><x-k.icon name="plus" :size="17" />{{ translate('add_line') }}</button>

                <x-k.field :label="translate('notes')" for="order-notes" :error="$errors->first('notes')">
                    <input type="text" name="notes" id="order-notes" class="form-control" maxlength="1000" value="{{ old('notes') }}">
                </x-k.field>

                <footer>
                    <p>{{ translate('lines') }}: <b class="k-num" data-k-lines>{{ count($lines) }}</b> <span>{{ translate('pieces') }}: <b class="k-num" data-k-all-pieces>1</b></span></p>
                    <a href="{{ route('admin.marketplace.purchase-orders.index') }}" class="k-btn k-btn--ghost">{{ translate('cancel') }}</a>
                    <button class="k-btn k-btn--primary">{{ translate('create_draft') }}</button>
                </footer>
            </form>
        @endif
    </div>
@endsection
