@use('App\Services\Payments\PayPlans\Data\PlanSettings')
@use('App\Services\Payments\PayPlans\Desk\WordsOfThePlans')
<form action="{{ route('admin.payments.gateways.plans.save', ['gateway' => $gateway->key]) }}" method="post" class="k-pane k-sheet" data-k-save-bar>
    @csrf
    <input type="hidden" name="market" value="{{ $market->key }}">
    <x-k.part :title="translate('pay_plan_where_it_stands')" :lead="translate('pay_plan_hiding_it_leaves_paying_with_this_company_as_it_is')">
        <x-slot:beside><x-k.button size="sm" :href="$gateway->way === null ? route('admin.payments.gateways.show', ['gateway' => $gateway->key]) : route('admin.payments.gateways.index')">{{ translate('pay_plan_switch_paying_on_or_off') }}</x-k.button></x-slot:beside>
        <div class="k-pay-fields">
            @foreach (PlanSettings::PLACES as $place)
                @php($isOn = (bool) old($place, $says[$place]))
                <x-k.field :label="WordsOfThePlans::field($place)" for="plan-{{ $place }}"><select class="form-select" id="plan-{{ $place }}" name="{{ $place }}"><option value="0">{{ translate('hidden') }}</option><option value="1" @selected($isOn)>{{ translate('shown') }}</option></select></x-k.field>
            @endforeach
        </div>
    </x-k.part>
    <x-k.part :title="translate('pay_plan_when_it_stands')" :lead="translate('pay_plan_these_conditions_narrow_what_the_contract_allows_and_never_widen_it')">
        <div class="k-pay-fields">
            @foreach (['min', 'max'] as $limit)
                <x-k.field :label="WordsOfThePlans::field($limit) . ' (' . $market->currency . ')'" for="plan-{{ $limit }}"><input class="form-control k-num" id="plan-{{ $limit }}" name="{{ $limit }}" inputmode="decimal" dir="ltr" value="{{ old($limit, $says[$limit]) }}"></x-k.field>
            @endforeach
            @foreach (['from', 'until'] as $day)
                <x-k.field :label="WordsOfThePlans::field($day)" for="plan-{{ $day }}"><input class="form-control" type="date" id="plan-{{ $day }}" name="{{ $day }}" value="{{ old($day, $says[$day]) }}"></x-k.field>
            @endforeach
            <x-k.field :label="WordsOfThePlans::field('offers')" for="plan-offers"><select class="form-select" id="plan-offers" name="offers">@foreach (PlanSettings::OFFERS as $one)<option value="{{ $one }}" @selected(old('offers', $says['offers']) === $one)>{{ WordsOfThePlans::offers($one) }}</option>@endforeach</select></x-k.field>
        </div>
        @foreach (['only', 'never'] as $side)
            <div class="k-pay-fields">
                <x-k.field :label="WordsOfThePlans::field($side . '.categories')" for="plan-{{ $side }}-categories"><select class="custom-select multiple-select2" id="plan-{{ $side }}-categories" name="{{ $side }}[categories][]" multiple>@foreach ($categories as $id => $category)<option value="{{ $id }}" @selected(in_array($id, array_map(intval(...), old($side . '.categories', $says[$side]['categories'])), true))>{{ $category }}</option>@endforeach</select></x-k.field>
                @foreach (['products', 'sellers'] as $list)
                    <x-k.field :label="WordsOfThePlans::field($side . '.' . $list)" for="plan-{{ $side }}-{{ $list }}" :hint="$named[$side][$list] === [] ? translate($list === 'sellers' ? 'pay_plan_their_numbers_with_a_comma_between_and_0_for_the_shop_itself' : 'pay_plan_their_numbers_with_a_comma_between') : sideBySide($named[$side][$list])"><input class="form-control" id="plan-{{ $side }}-{{ $list }}" name="{{ $side }}[{{ $list }}]" dir="ltr" value="{{ old($side . '.' . $list, implode(', ', $says[$side][$list])) }}"></x-k.field>
                @endforeach
            </div>
        @endforeach
    </x-k.part>
    @include('admin-views.payments.plans._keep')
</form>
