@use('App\Services\Audience\Audiences')
@use('App\Services\Coupon\CouponsOfAGroup')
@if (CouponsOfAGroup::areOffered())
    @php
        $theGroup = (string) ($coupon['audience'] ?? '');
        $groups = app(Audiences::class)->segmentChoices();
        $groups += $theGroup === '' ? [] : [$theGroup => app(Audiences::class)->nameOf(audience: $theGroup)];
    @endphp
    <x-k.field :label="translate('for_which_group_of_customers')" for="coupon-audience" :hint="translate('only_customers_who_stand_in_the_group_as_they_order_see_it_and_can_use_it')">
        <select class="form-control" name="audience" id="coupon-audience">
            <option value="">{{ translate('every_customer') }}</option>
            @foreach ($groups as $word => $name)
                <option value="{{ $word }}" @selected($word === $theGroup)>{{ $name }}</option>
            @endforeach
        </select>
    </x-k.field>
@endif
