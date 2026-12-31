@extends('layouts.admin.app')

@section('title', translate('change_many_at_once'))

@section('content')
    @php
        use App\Models\ProductWork;
        use App\Services\Catalog\Works\WorkOnPrices;

        $isStock = $what === ProductWork::STOCK;
        $modes = $isStock
            ? ['up' => 'add_pieces', 'down' => 'take_pieces_off', 'set' => 'set_the_count']
            : ['up_percent' => 'raise_by_percent', 'down_percent' => 'lower_by_percent', 'up' => 'raise_by_an_amount', 'down' => 'lower_by_an_amount', 'set' => 'one_price_for_all'];
        $rounding = ['exact' => translate('as_it_comes'), '0.25' => '0.25', '0.5' => '0.50', '1' => '1', '5' => '5', '10' => '10', '.95' => translate('ends_with') . " \u{2066}.95\u{2069}", '.99' => translate('ends_with') . " \u{2066}.99\u{2069}"];
        $mode = old('mode', array_key_first($modes));
    @endphp
    <x-k.area name="shelf" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('change_many_at_once')" :back="route('admin.products.list', ['type' => 'in-house'])" :backLabel="translate('in_House_Product_List')"
                         :subtitle="strtr(translate('you_change_:count_products_of_your_shop'), [':count' => number_format($count)])" />

        <x-k.way :label="translate('what_do_you_change')">
            @foreach ([ProductWork::PRICE => 'the_prices', ProductWork::STOCK => 'the_stock'] as $one => $name)
                <x-k.way-to :href="route('admin.products.in-bulk.create', ['what' => $one] + $carried)" :open="$what === $one">{{ translate($name) }}</x-k.way-to>
            @endforeach
        </x-k.way>

        @if ($count > $most)
            <div class="k-word k-word--warning" role="alert"><x-k.icon name="alert" :size="17" /><p>{{ translate('that_is_too_many_products_at_once') }} <span class="k-num">{{ number_format($most) }}</span></p></div>
        @endif

        <form action="{{ route('admin.products.in-bulk.store') }}" method="post" class="k-pane k-sheet" data-k-in-bulk="{{ route('admin.products.in-bulk.preview') }}">
            @csrf
            <input type="hidden" name="what" value="{{ $what }}">
            @foreach ($carried as $name => $value)
                @foreach (Arr::wrap($value) as $one)<input type="hidden" name="{{ $name }}{{ is_array($value) ? '[]' : '' }}" value="{{ $one }}">@endforeach
            @endforeach

            <x-k.part :title="$isStock ? translate('how_the_stock_changes') : translate('how_the_prices_change')" :lead="$isStock ? translate('each_size_and_colour_is_changed_by_the_same_count') : translate('the_price_of_each_size_and_colour_changes_with_it')">
                <x-k.line :label="translate('kind_of_change')">
                    <div class="k-segments k-segments--fields" role="radiogroup" data-k-segments aria-label="{{ translate('kind_of_change') }}">
                        @foreach ($modes as $one => $name)
                            <label><input class="visually-hidden" type="radio" name="mode" value="{{ $one }}" @checked($mode === $one)>{{ translate($name) }}</label>
                        @endforeach
                    </div>
                </x-k.line>
                <x-k.line :label="$isStock ? translate('pieces') : translate('by_how_much')" for="in-bulk-value" kind="middle" required>
                    <span class="k-unit">
                        <input class="form-control k-num" type="number" id="in-bulk-value" name="value" min="0" step="{{ $isStock ? 1 : 'any' }}" inputmode="decimal" value="{{ old('value') }}" required>
                        @unless ($isStock)<span class="k-unit__of" data-k-unit data-k-money="{{ getCurrencySymbol(type: 'default') }}">%</span>@endunless
                    </span>
                    @error('value')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                </x-k.line>
                @unless ($isStock)
                    <x-k.line :label="translate('round_the_new_price')">
                        <div class="k-segments k-segments--fields" role="radiogroup" data-k-segments aria-label="{{ translate('round_the_new_price') }}">
                            @foreach (WorkOnPrices::ROUNDING as $one)
                                <label><input class="visually-hidden" type="radio" name="rounding" value="{{ $one }}" @checked(old('rounding', 'exact') === $one)>{{ $rounding[$one] }}</label>
                            @endforeach
                        </div>
                    </x-k.line>
                @endunless
            </x-k.part>

            <x-k.part :title="translate('what_it_will_be')" :lead="translate('nothing_is_changed_until_you_press_the_button_below')">
                <div data-k-in-bulk-preview aria-live="polite"><p class="k-note">{{ translate('type_a_figure_to_see_it_here') }}</p></div>
            </x-k.part>

            <x-k.save :making="true">
                <x-k.button type="submit" variant="primary" :disabled="$count === 0 || $count > $most">{{ translate('change_them_now') }}</x-k.button>
            </x-k.save>
        </form>

        @if ($latest->isNotEmpty())
            <x-k.pane :title="translate('changed_lately')">
                @include('admin-views.product.in-bulk._works', ['works' => $latest])
            </x-k.pane>
        @endif
    </div>
@endsection
