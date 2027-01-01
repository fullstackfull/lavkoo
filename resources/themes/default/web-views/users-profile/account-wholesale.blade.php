@php
    use App\Models\WholesaleRequest;
    use App\Services\Wholesale\WholesaleDoor;
    $__status = $stands['status'];
    $__mayAsk = in_array($__status, [WholesaleDoor::NOT_ASKED, WholesaleRequest::REFUSED], true);
@endphp
@extends('layouts.front-end.app')

@section('title', translate('prices_for_businesses'))

@section('content')
    <x-lk.room :title="translate('prices_for_businesses')" :text="translate('a_pharmacy_a_salon_or_a_small_shop_buys_here_at_prices_of_its_own')">
        @if ($__status === WholesaleDoor::IS_IN)
            <x-lk.notice kind="good" :title="translate('you_buy_at_wholesale_prices')">
                <p>{{ translate('you_see_your_price_at_every_product_that_has_one') }}@if ($stands['smallest_order']) {{ translate('smallest_order') }}: <bdi>{{ webCurrencyConverter(amount: $stands['smallest_order']) }}</bdi>@endif</p>
            </x-lk.notice>
        @elseif ($__status === WholesaleRequest::WAITING)
            <x-lk.notice :title="translate('your_request_is_with_us')"><p>{{ translate('we_look_at_your_business_and_answer_here') }}</p></x-lk.notice>
        @elseif ($__status === WholesaleRequest::REFUSED)
            <x-lk.notice kind="warning" :title="translate('we_could_not_say_yes_this_time')"><p dir="auto">{{ $stands['answer'] ?: translate('you_can_ask_again_with_other_details') }}</p></x-lk.notice>
        @endif

        @if ($__mayAsk)
            <x-lk.pane :title="translate('tell_us_about_your_business')" class="lk-business">
                <form method="post" action="{{ route('user-wholesale.ask') }}" data-lk-waits>
                    @csrf
                    <x-lk.field :label="translate('name_of_the_business')" for="business_name" icon="store" needed :error="$errors->first('business_name')"><input class="form-control" id="business_name" name="business_name" maxlength="191" value="{{ old('business_name', $stands['business_name']) }}" required></x-lk.field>
                    <x-lk.field :label="translate('register_or_tax_number')" for="business_number" icon="receipt" needed :error="$errors->first('business_number')"><input class="form-control" id="business_number" name="business_number" maxlength="64" dir="ltr" value="{{ old('business_number', $stands['business_number']) }}" required></x-lk.field>
                    <x-lk.field :label="translate('what_do_you_buy_and_how_much')" for="note" free :error="$errors->first('note')"><textarea class="form-control" id="note" name="note" rows="3" maxlength="{{ WholesaleDoor::LONGEST_NOTE }}">{{ old('note') }}</textarea></x-lk.field>
                    <x-lk.button kind="main" type="submit">{{ translate('ask_for_wholesale_prices') }}</x-lk.button>
                </form>
            </x-lk.pane>
        @elseif ($stands['business_name'])
            <x-lk.pane :title="translate('your_business')">
                <dl class="lk-business__facts">
                    <div><dt>{{ translate('name_of_the_business') }}</dt><dd dir="auto">{{ $stands['business_name'] }}</dd></div>
                    @if ($stands['business_number'])<div><dt>{{ translate('register_or_tax_number') }}</dt><dd><bdi>{{ $stands['business_number'] }}</bdi></dd></div>@endif
                </dl>
            </x-lk.pane>
        @endif
    </x-lk.room>
@endsection
