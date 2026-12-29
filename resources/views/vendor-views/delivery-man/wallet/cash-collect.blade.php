@extends('layouts.vendor.app')

@section('title', translate('take_the_cash_from') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    @php
        $lines = \App\Services\Delivery\RidersOfAShop::linesOf(account: $riderAccount ?? null, rider: $deliveryMan, withdrawable: 0);
        $money = static fn (array $line): string => riderMoney(currencyCode: $line['is_platform_money'] ? null : $line['currency_code'], amount: $line['cash_in_hand']);
        $holds = $lines->contains(static fn (array $line): bool => $line['cash_in_hand'] > 0);
    @endphp
    <x-k.area name="team" script />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        @include('vendor-views.delivery-man.partials._file')

        <div class="k-cashbook">
            <section class="k-cashbook__count">
                <header>
                    @include('admin-views.delivery-man.partials._satchel', ['isFull' => $holds])
                    <div>
                        <h2>{{ translate('total_Cash_In_Hand') }}</h2>
                        <p id="chosen_price_div">@foreach ($lines as $line)<strong class="k-num" @if ($lines->count() === 1) data-k-held @endif>{{ $money($line) }}</strong>@endforeach</p>
                    </div>
                </header>
                <form action="{{ route('vendor.delivery-man.wallet.cash-collect', ['id' => $deliveryMan->id]) }}" method="post" class="k-cash-in" data-k-take
                      data-k-left="{{ translate('stays_with_them') }}" data-k-nothing="{{ translate('nothing_stays_with_them') }}" data-k-more="{{ translate('this_is_more_than_they_have_on_them') }}">
                    @csrf
                    @if (isset($riderAccount) && $riderAccount->count() > 1)
                        <fieldset class="k-cash-in__moneys">
                            <legend>{{ translate('which_money_is_handed_over') }}</legend>
                            @foreach ($riderAccount as $held)
                                <label>
                                    <input type="radio" name="currency_code" value="{{ $held['currency_code'] }}" required data-held="{{ $money($held) }}">
                                    <span class="k-num">{{ $held['currency_code'] }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @elseif (isset($riderAccount))
                        <input type="hidden" name="currency_code" value="{{ $riderAccount->first()['currency_code'] ?? '' }}">
                    @endif
                    <x-k.field :label="translate('the_sum_you_counted')" for="cash-taken" required>
                        <div class="k-cash-in__sum">
                            <span class="k-cash-in__unit k-num" data-k-unit>{{ $lines->count() === 1 ? preg_replace('/[\d.,\s\x{a0}-]+/u', '', $money($lines->first())) : '' }}</span>
                            <input type="number" name="amount" id="cash-taken" class="form-control" min="{{ isset($riderAccount) ? '.001' : '.01' }}" step="any" inputmode="decimal" autocomplete="off" required>
                            <button type="button" class="k-quick" data-k-all hidden>{{ translate('all_they_have') }}</button>
                        </div>
                    </x-k.field>
                    <p class="k-cash-in__left" role="status" data-k-said></p>
                    @if($errors->any())
                        <div class="k-cashbook__wrong" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
                    @endif
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('i_have_the_cash') }}</button>
                </form>
            </section>

            <section class="k-cashbook__book">
                <h2>{{ translate('collected_cash') }}</h2>
                @if (count($transactions) > 0)
                    <ol id="set-rows">
                        @foreach($transactions as $transaction)
                            <li>
                                <b class="k-num">{{ riderMoney(currencyCode: $transaction['currency_code'], amount: $transaction['credit']) }}</b>
                                <time datetime="{{ $transaction['created_at'] }}">{{ dateForItsReaders($transaction['created_at'], 'j F Y, g:i A') }}</time>
                            </li>
                        @endforeach
                    </ol>
                    @if ($transactions->hasPages())<div class="k-pager"><span></span><div>{!! $transactions->appends(request()->except('page'))->links() !!}</div></div>@endif
                @else
                    <p>{{ translate('they_never_handed_you_cash_yet') }}</p>
                @endif
            </section>
        </div>
    </div>
@endsection
