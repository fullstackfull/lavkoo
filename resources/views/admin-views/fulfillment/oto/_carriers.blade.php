{{-- Who may carry, and what. Expects $account, $rules, $carriersSeen, $pickupPlaces, $categories, $kinds, $taken. --}}
@php use App\Models\OtoChoiceRule; use App\Models\OtoGoodsKind; @endphp
<datalist id="oto-carriers">@foreach ($carriersSeen as $carrier)<option value="{{ $carrier }}">@endforeach</datalist>
<section>
    <h2 class="k-title">{{ translate('oto_rules') }}</h2>
    <p>{{ translate('oto_rules_help') }}</p>
    @if ($rules->isEmpty())
        <x-k.empty icon="truck" :title="translate('oto_no_rule_yet')" :text="translate('oto_no_rule_yet_help')" />
    @else
        <div class="k-table-wrap"><table class="k-table k-table--folds">
            <thead><tr><th>{{ translate('name') }}</th><th>{{ translate('oto_rule_is_for') }}</th><th>{{ translate('oto_carriers') }}</th><th>{{ translate('oto_rank') }}</th><th></th></tr></thead>
            <tbody>@foreach ($rules as $rule)
                <tr>
                    <td class="k-cell--grows"><bdi>{{ $rule->title }}</bdi></td>
                    <td>{{ collect(['shop' => $rule->shop_id, 'market' => $rule->market, 'from' => $rule->pickup_location_code, 'to' => $rule->destination_country])->filter()->map(static fn ($value, $name): string => translate('oto_rule_' . $name) . ': ' . $value)->implode(', ') ?: translate('oto_rule_for_all') }}</td>
                    <td><bdi>{{ implode(', ', $rule->carriers) }}</bdi>@if ($rule->direct_carriers)<br><small>{{ translate('oto_direct_carriers') }}: <bdi>{{ implode(', ', $rule->direct_carriers) }}</bdi></small>@endif</td>
                    <td>{{ translate('oto_rank_' . $rule->rank_by) }}</td>
                    <td><form method="POST" action="{{ route('admin.fulfillment-providers.oto.rules.remove', [$account->id, $rule->id]) }}">@csrf<button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ asked(translate('are_you_sure')) }}">{{ translate('remove') }}</button></form></td>
                </tr>
            @endforeach</tbody></table></div>
    @endif
</section>

<form method="POST" action="{{ route('admin.fulfillment-providers.oto.rules.add', $account->id) }}" class="k-pane k-sheet">@csrf
    <x-k.part :title="translate('oto_add_a_rule')">
        <x-k.line :label="translate('name')" for="rule-title" required><input class="form-control" id="rule-title" name="title" maxlength="120" required value="{{ old('title') }}"></x-k.line>
        <x-k.line :label="translate('oto_carriers')" for="rule-carriers" :hint="translate('oto_carriers_help')" required><input class="form-control" dir="ltr" id="rule-carriers" name="carriers" list="oto-carriers" required value="{{ old('carriers') }}" placeholder="{{ translate('oto_several_with_a_comma') }}"> @if ($carriersSeen !== [])<small>{{ translate('oto_carriers_seen') }}: <bdi>{{ implode(', ', $carriersSeen) }}</bdi></small>@endif</x-k.line>
        <x-k.line :label="translate('oto_direct_carriers')" for="rule-direct" :hint="translate('oto_direct_carriers_help')"><input class="form-control" dir="ltr" id="rule-direct" name="direct_carriers" value="{{ old('direct_carriers') }}"></x-k.line>
        <x-k.line :label="translate('oto_rank')" for="rule-rank"><select class="form-control" id="rule-rank" name="rank_by">@foreach (OtoChoiceRule::RANKS as $rank)<option value="{{ $rank }}" @selected(old('rank_by') === $rank)>{{ translate('oto_rank_' . $rank) }}</option>@endforeach</select></x-k.line>
        <x-k.line :label="translate('oto_rule_from')" for="rule-from"><select class="form-control" id="rule-from" name="pickup_location_code"><option value="">{{ translate('all') }}</option>@foreach ($pickupPlaces as $place)<option value="{{ $place->code }}" @selected(old('pickup_location_code') === $place->code)>{{ $place->title }}</option>@endforeach</select></x-k.line>
        <x-k.line :label="translate('oto_rule_to')" for="rule-to" :hint="translate('oto_two_letters_or_empty')"><input class="form-control" dir="ltr" id="rule-to" name="destination_country" maxlength="2" value="{{ old('destination_country') }}"></x-k.line>
        <x-k.line :label="translate('oto_rule_market')" for="rule-market" :hint="translate('oto_two_letters_or_empty')"><input class="form-control" dir="ltr" id="rule-market" name="market" maxlength="2" value="{{ old('market') }}"></x-k.line>
        <x-k.line :label="translate('oto_rule_shop')" for="rule-shop" :hint="translate('oto_rule_shop_help')"><input class="form-control" type="number" min="1" id="rule-shop" name="shop_id" value="{{ old('shop_id') }}"></x-k.line>
    </x-k.part>
    <x-k.save :making="true"><button class="btn btn-primary" type="submit">{{ translate('oto_add_a_rule') }}</button></x-k.save>
</form>

<form method="POST" action="{{ route('admin.fulfillment-providers.oto.goods.save', $account->id) }}" class="k-pane k-sheet">@csrf
    @foreach (OtoGoodsKind::KINDS as $kind)
        <x-k.part :title="translate('oto_goods_' . $kind)" :lead="$loop->first ? translate('oto_goods_help') : null">
            <x-k.line :label="translate('oto_goods_categories')" kind="whole"><div class="k-dock__ticks">@foreach ($categories as $category)<label><input class="form-check-input" type="checkbox" name="categories[{{ $kind }}][]" value="{{ $category->id }}" @checked(in_array($category->id, $kinds[$kind] ?? [], false))><bdi>{{ $category->name }}</bdi></label>@endforeach</div></x-k.line>
            <x-k.line :label="translate('oto_goods_carriers')" :for="'goods-' . $kind" :hint="translate('oto_goods_carriers_help')"><input class="form-control" dir="ltr" id="goods-{{ $kind }}" name="carriers[{{ $kind }}]" value="{{ implode(', ', $taken[$kind] ?? []) }}"></x-k.line>
        </x-k.part>
    @endforeach
    <x-k.save><button class="btn btn-primary" type="submit">{{ translate('save_settings') }}</button></x-k.save>
</form>
