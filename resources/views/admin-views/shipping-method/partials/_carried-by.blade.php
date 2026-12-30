{{-- Which courier company the shop is connected with carries this method. Asked where there is one. Expects $method or nothing. --}}
@use('App\Services\DeliverySyria\MethodOfTheCourier')
@inject('courier', 'App\Services\DeliverySyria\MethodOfTheCourier')
@php($method ??= null)
@if ($courier->isAskedFor(method: $method))
    @php($carriedBy = old(MethodOfTheCourier::FIELD, $method !== null && MethodOfTheCourier::is(method: $method) ? MethodOfTheCourier::CHOICE : ''))
    <x-k.field :label="translate('who_carries_it')" for="carried-by" :hint="translate('an_order_sent_this_way_is_given_to_the_courier_by_itself')" :error="$errors->first(MethodOfTheCourier::FIELD)">
        <select class="form-select" name="{{ MethodOfTheCourier::FIELD }}" id="carried-by">
            <option value="">{{ translate('no_connected_courier') }}</option>
            <option value="{{ MethodOfTheCourier::CHOICE }}" @selected($carriedBy === MethodOfTheCourier::CHOICE)>{{ translate('delivery_syria') }}</option>
        </select>
    </x-k.field>
@endif
