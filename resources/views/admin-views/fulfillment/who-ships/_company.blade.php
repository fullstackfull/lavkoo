{{-- One company of a rule, in its place. Expects $at, $one (null for an empty one) and $accounts. --}}
@php
    use App\Enums\Fulfillment\HowItIsBooked;

    $name = "companies[{$at}]";
    $chosen = isset($one['account']) ? $one['account'] . '|' . ($one['service'] ?? '') : '';
    $preparedBy = isset($one['prepared_by']) ? $one['prepared_by'] . '|' . ($one['prepared_by_service'] ?? '') : '';
@endphp
<li class="k-hauler" data-k-hauler>
    <label class="k-hauler__place"><span>{{ translate('place_in_order') }}</span><input class="form-control" type="number" min="1" max="99" name="{{ $name }}[place]" value="{{ $one['place'] ?? $at + 1 }}"></label>
    <div>
        <label class="k-hauler__who"><span>{{ translate('company_account_and_service') }}</span><select class="form-select" name="{{ $name }}[account]"><option value="">{{ translate('choose_one') }}</option>@foreach ($accounts as $value => $label)<option value="{{ $value }}" @selected($value === $chosen)>{{ $label }}</option>@endforeach</select></label>
        <label><span>{{ translate('who_starts_the_booking') }}</span><select class="form-select" name="{{ $name }}[booking]">@foreach (HowItIsBooked::cases() as $how)<option value="{{ $how->value }}" @selected(($one['booking'] ?? HowItIsBooked::AfterApproval->value) === $how->value)>{{ translate($how->labelKey()) }}</option>@endforeach</select></label>
        <label><span>{{ translate('who_prepares_the_goods') }}</span><select class="form-select" name="{{ $name }}[prepared_by]"><option value="">{{ translate('the_same_or_the_shop') }}</option>@foreach ($accounts as $value => $label)<option value="{{ $value }}" @selected($value === $preparedBy)>{{ $label }}</option>@endforeach</select></label>
        <label><span>{{ translate('most_parcels_a_day') }}</span><input class="form-control" type="number" min="0" name="{{ $name }}[most_a_day]" value="{{ $one['most_a_day'] ?? '' }}"></label>
        <label class="k-hauler__shown"><input class="form-check-input" type="checkbox" name="{{ $name }}[shown]" value="1" @checked($one['shown'] ?? false)><span>{{ translate('the_customer_sees_its_name') }}</span></label>
    </div>
</li>
