{{-- A new agreement, or another version of $change. The fields a choice does not need are out of sight; what is asked is decided on the server. --}}
@php
    use App\Models\Profile\ProfileCommissionRule as Agreement;
    use App\Services\Profiles\Commission\CommissionWords;
    $__was = static fn (string $field, mixed $else = null): mixed => old($field, $change?->{$field} ?? $else);
    $__amounts = 'each order mixed';
@endphp
<details class="k-people__new" id="agreement" @if ($change || $errors->any()) open @endif>
    <summary><x-k.icon name="plus" :size="17" /> {{ $change ? translate('change_this_agreement') : translate('a_new_agreement') }}</summary>
    <form method="post" action="{{ $change ? route('admin.creator-commissions.rules.change', $change) : route('admin.creator-commissions.rules.propose') }}" class="k-pane k-sheet" data-k-depends>
        @csrf
        @unless ($change)
            <x-k.part :title="translate('who_and_for_what')">
                <x-k.line :label="translate('it_holds_for')" for="scope" kind="middle"><select class="form-select" id="scope" name="scope" data-k-asks="scope">@foreach (array_reverse(Agreement::SCOPES) as $scope)<option value="{{ $scope }}" @selected(old('scope', 'shop') === $scope)>{{ CommissionWords::scope($scope) }}</option>@endforeach</select></x-k.line>
                <div data-k-for="scope" data-k-of="profile product brand category"><x-k.line :label="translate('person')" for="profile_id" kind="middle" :hint="translate('leave_it_empty_for_everybody')"><select class="form-select" id="profile_id" name="profile_id"><option value="">{{ translate('everybody') }}</option>@foreach ($everybody as $id => $name)<option value="{{ $id }}" @selected((int) old('profile_id') === $id)>{{ $name }}</option>@endforeach</select></x-k.line></div>
                <div data-k-for="scope" data-k-of="product"><x-k.line :label="translate('number_of_the_product')" for="product_id" kind="middle"><input class="form-control" type="number" min="1" id="product_id" name="product_id" value="{{ old('product_id') }}"></x-k.line></div>
                <div data-k-for="scope" data-k-of="list"><x-k.line :label="translate('one_list_of_theirs')" for="list_id" kind="middle"><select class="form-select" id="list_id" name="list_id">@foreach ($lists as $owner => $of)<optgroup label="{{ $everybody[$owner] ?? $owner }}">@foreach ($of as $list)<option value="{{ $list->id }}" @selected((int) old('list_id') === $list->id)>{{ $list->heading() }}</option>@endforeach</optgroup>@endforeach</select></x-k.line></div>
                @foreach (['brand' => $brands, 'category' => $categories, 'type' => $types] as $scope => $choices)
                    <div data-k-for="scope" data-k-of="{{ $scope }}"><x-k.line :label="CommissionWords::scope($scope)" :for="$scope . '_id'" kind="middle"><select class="form-select" id="{{ $scope }}_id" name="{{ $scope }}_id">@foreach ($choices as $id => $name)<option value="{{ $id }}" @selected((int) old($scope . '_id') === $id)>{{ $name }}</option>@endforeach</select></x-k.line></div>
                @endforeach
            </x-k.part>
        @endunless
        <x-k.part :title="translate('how_much_they_earn')" :lead="$change ? translate('the_old_agreement_holds_until_a_second_person_approves_this_one') : null">
            <x-k.line :label="translate('they_earn')" for="kind" kind="middle"><select class="form-select" id="kind" name="kind" data-k-asks="kind">@foreach (Agreement::KINDS as $kind)<option value="{{ $kind }}" @selected($__was('kind', Agreement::PERCENT) === $kind)>{{ CommissionWords::kind($kind) }}</option>@endforeach</select></x-k.line>
            <div data-k-for="kind" data-k-of="percent mixed"><x-k.line :label="translate('part_in_percent')" for="percent" kind="middle"><input class="form-control" type="number" step="0.0001" min="0" max="100" id="percent" name="percent" value="{{ $__was('percent') ?: '' }}"></x-k.line></div>
            <div data-k-for="kind" data-k-of="{{ $__amounts }}"><x-k.line :label="translate('amount')" for="fixed_amount" kind="middle"><input class="form-control" type="number" step="0.0001" min="0" id="fixed_amount" name="fixed_amount" value="{{ $__was('fixed_amount') ?: '' }}"></x-k.line></div>
            <div data-k-for="kind" data-k-of="steps"><x-k.line :label="translate('from_which_sales_in_a_month_which_part')" kind="middle"><div class="k-notes">@foreach (range(0, 3) as $place)<span><input class="form-control" type="number" step="any" min="0" name="steps[{{ $place }}][from]" value="{{ $__was('steps')[$place]['from'] ?? ($place === 0 ? 0 : '') }}" aria-label="{{ translate('from_sales_of') }}"><input class="form-control" type="number" step="any" min="0" max="100" name="steps[{{ $place }}][percent]" value="{{ $__was('steps')[$place]['percent'] ?? '' }}" placeholder="%" aria-label="{{ translate('part_in_percent') }}"></span>@endforeach</div></x-k.line></div>
            <div data-k-for="kind" data-k-of="percent mixed steps each order">
                <x-k.line :label="translate('taken_of')" for="base" kind="middle" :hint="translate('the_delivery_is_never_in_it')"><select class="form-select" id="base" name="base">@foreach (Agreement::BASES as $base)<option value="{{ $base }}" @selected($__was('base', Agreement::PAID_GOODS) === $base)>{{ CommissionWords::base($base) }}</option>@endforeach</select></x-k.line>
                <x-k.line :label="translate('least_and_most_for_a_line')" kind="middle" :hint="translate('leave_both_empty_for_no_limit')"><div class="k-notes"><span><input class="form-control" type="number" step="any" min="0" name="min_amount" value="{{ $__was('min_amount') ?: '' }}" aria-label="{{ translate('at_least') }}" placeholder="{{ translate('at_least') }}"><input class="form-control" type="number" step="any" min="0" name="max_amount" value="{{ $__was('max_amount') ?: '' }}" aria-label="{{ translate('at_most') }}" placeholder="{{ translate('at_most') }}"></span></div></x-k.line>
                <x-k.line :label="translate('currency_of_these_amounts')" for="currency" kind="middle" :hint="translate('an_order_in_another_currency_earns_nothing_by_an_amount')"><select class="form-select" id="currency" name="currency"><option value="">{{ translate('no_amount_in_it') }}</option>@foreach ($currencies as $code)<option value="{{ $code }}" @selected($__was('currency') === $code)>{{ $code }}</option>@endforeach</select></x-k.line>
            </div>
        </x-k.part>
        <x-k.part :title="translate('when_and_where')">
            @if ($countries)<x-k.line :label="translate('country')" for="storefront_country" kind="middle"><select class="form-select" id="storefront_country" name="storefront_country"><option value="">{{ translate('every_country') }}</option>@foreach ($countries as $country)<option value="{{ $country }}" @selected($__was('storefront_country') === $country)>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $country) }}</option>@endforeach</select></x-k.line>@endif
            <x-k.line :label="translate('from_day')" for="starts_at" kind="middle" :hint="translate('leave_it_empty_to_begin_with_the_approval')"><input class="form-control" type="date" id="starts_at" name="starts_at" value="{{ old('starts_at', $change?->starts_at?->format('Y-m-d')) }}"></x-k.line>
            <x-k.line :label="translate('until_day')" for="ends_at" kind="middle"><input class="form-control" type="date" id="ends_at" name="ends_at" value="{{ old('ends_at', $change?->ends_at?->format('Y-m-d')) }}"></x-k.line>
            <x-k.line :label="translate('why')" for="note" kind="middle" :hint="translate('for_whoever_approves_it')"><input class="form-control" id="note" name="note" maxlength="300" value="{{ old('note') }}"></x-k.line>
        </x-k.part>
        <div class="k-people__do">
            @if ($change)<a class="k-btn k-btn--ghost" href="{{ route('admin.creator-commissions.rules.index') }}">{{ translate('leave_it_as_it_is') }}</a>@endif
            <button class="k-btn k-btn--primary"><x-k.icon name="send" :size="16" /> {{ translate('ask_a_second_person') }}</button>
        </div>
    </form>
</details>
