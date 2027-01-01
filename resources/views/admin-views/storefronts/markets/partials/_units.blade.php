{{-- The unit of a currency that was given a new one and kept its code: of the prices, and of everybody who is told an amount. --}}
@use('App\Enums\Markets\UnitOfTheCurrency')
<x-k.part :title="translate('new_or_old_unit_of_the_currency')" :lead="translate('the_currency_kept_its_code_when_it_got_a_new_unit_so_everybody_has_to_count_in_the_same_one')">
    <x-k.badge :tone="$units['agree'] ? 'success' : 'warning'" data-units-agree="{{ $units['agree'] ? 'yes' : 'no' }}">{{ $units['agree'] ? translate('everybody_counts_in_the_same_unit') : translate('nothing_is_sold_here_until_everybody_counts_in_the_same_unit') }}</x-k.badge>
    <form method="POST" action="{{ route('admin.storefronts.markets.units', $code) }}" data-move="units">@csrf
        <fieldset @disabled(!$mayDescribe)>
            <div class="k-askings">
                @foreach (['unit_of_the_prices' => ['name' => translate('prices_shipping_costs_and_limits'), 'unit' => $units['prices']]] + collect($units['partners'])->mapWithKeys(fn (array $partner, string $key): array => ["counted_in[{$key}]" => $partner])->all() as $field => $row)
                    <x-k.field :label="$row['name']" :for="'unit-' . $loop->index">
                        <select class="form-select" id="unit-{{ $loop->index }}" name="{{ $field }}">
                            <option value="">{{ translate('not_known_yet') }}</option>
                            @foreach (UnitOfTheCurrency::cases() as $unit)
                                <option value="{{ $unit->value }}" @selected($row['unit'] === $unit)>{{ $unit->label() }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                @endforeach
            </div>
            @if ($mayDescribe)
                <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
            @endif
        </fieldset>
    </form>
</x-k.part>
