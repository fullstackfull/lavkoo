@extends('layouts.admin.app')

@section('title', translate('money_between_us_and_the_rider') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    @php
        $wallet = $deliveryMan->wallet;
        $lines = $riderAccount ?? collect([[
            'is_platform_money' => true, 'currency_code' => null, 'cash_in_hand' => (float) $wallet?->cash_in_hand, 'current_balance' => (float) $wallet?->current_balance,
            'pending_withdraw' => (float) $wallet?->pending_withdraw, 'total_withdraw' => (float) $wallet?->total_withdraw, 'withdrawable_balance' => (float) $withdrawalableBalance,
            'total_earn' => (float) $wallet?->current_balance + (float) $wallet?->total_withdraw,
        ]]);
        $money = static fn (array $line, float $amount): string => riderMoney(currencyCode: $line['is_platform_money'] ? null : $line['currency_code'], amount: $amount);
        $holds = $lines->filter(static fn (array $line): bool => $line['cash_in_hand'] > 0);
    @endphp
    <x-k.area name="team" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('their_file')" :back="route('admin.delivery-man.list')" :backLabel="translate('delivery_men')">
            <x-slot:actions>
                @if ((int) $deliveryMan['seller_id'] === 0)<x-k.button variant="secondary" icon="edit" :href="route('admin.delivery-man.edit', [$deliveryMan['id']])">{{ translate('change_their_details') }}</x-k.button>@endif
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-riders-file">
            @include('admin-views.delivery-man.partials._pass')
            <div class="k-riders-file__page">
                @include('admin-views.delivery-man.pages-inline-menu')

                <div class="k-owed">
                    <section class="k-owed__ours">
                        <h2>{{ translate('the_shops_cash_with_them') }}</h2>
                        <div class="k-satchel" aria-hidden="true">
                            <svg viewBox="0 0 210 170"><path class="is-strap" d="M34 64C34 8 176 8 176 64"/>@if ($holds->isNotEmpty())<g class="is-notes"><path d="M52 30h84v50H52z"/><path d="M74 22h84v56H74z"/><circle cx="116" cy="46" r="11"/></g>@endif<path class="is-bag" d="M20 62h170v88a14 14 0 0 1-14 14H34a14 14 0 0 1-14-14z"/><path class="is-flap" d="M14 58h182l-6 44c-2 12-10 18-22 18H42c-12 0-20-6-22-18z"/><path class="is-lock" d="M92 110h26v20a6 6 0 0 1-6 6H98a6 6 0 0 1-6-6z"/></svg>
                        </div>
                        <p class="visually-hidden">{{ translate('cash_in_hand') }}</p>
                        @forelse ($holds as $line)
                            <strong class="k-num">{{ $money($line, $line['cash_in_hand']) }}</strong>
                        @empty
                            <strong class="is-none k-num">{{ $money($lines->first(), 0) }}</strong>
                        @endforelse
                        @if ($holds->isNotEmpty())
                            <x-k.button variant="primary" data-bs-toggle="modal" data-bs-target="#take-cash">{{ translate('collect_Cash') }}</x-k.button>
                        @endif
                        <a href="{{ route('admin.delivery-man.collect-cash', ['id' => $deliveryMan->id]) }}">{{ translate('what_was_handed_over_so_far') }}</a>
                    </section>

                    <section class="k-owed__theirs">
                        <h2>{{ translate('their_earnings_with_us') }}</h2>
                        @foreach ($lines as $line)
                            @php
                                $heldBack = max(0, $line['current_balance'] - $line['pending_withdraw'] - $line['withdrawable_balance']);
                                $layers = [
                                    ['free', translate('withdrawable_balance'), $line['withdrawable_balance']],
                                    ['asked', translate('pending_withdraw'), $line['pending_withdraw']],
                                    ['kept', translate('waits_until_the_cash_is_handed_over'), $heldBack],
                                    ['paid', translate('total_withdrawn'), $line['total_withdraw']],
                                ];
                            @endphp
                            <div class="k-jar">
                                <div class="k-jar__glass" aria-hidden="true">@foreach (array_reverse($layers) as [$kind, , $sum])@if ($sum > 0)<i class="is-{{ $kind }}" style="--k-sum:{{ round($sum / max($line['total_earn'], 0.0001) * 100, 2) }}"></i>@endif @endforeach</div>
                                <dl>
                                    <div class="is-all"><dt>{{ translate('earned_in_all') }}</dt><dd class="k-num">{{ $money($line, $line['total_earn']) }}</dd></div>
                                    @foreach ($layers as [$kind, $label, $sum])
                                        @if ($kind !== 'kept' || $sum > 0)<div class="is-{{ $kind }}"><dt>{{ $label }}</dt><dd class="k-num">{{ $money($line, $sum) }}</dd></div>@endif
                                    @endforeach
                                    <div class="is-balance"><dt>{{ translate('Current_Balance') }}</dt><dd class="k-num">{{ $money($line, $line['current_balance']) }}</dd></div>
                                </dl>
                            </div>
                        @endforeach
                    </section>
                </div>

                <section class="k-paid-to">
                    <div>
                        <h2>{{ translate('where_they_are_paid') }}</h2>
                        <p>{{ $deliveryMan->account_no ? translate('they_wrote_this_account_in_their_app_themselves') : translate('they_have_not_written_an_account_in_their_app_yet') }}</p>
                        <a href="{{ route('admin.delivery-man.withdraw-list') }}">{{ translate('requests_to_be_paid') }}</a>
                    </div>
                    <div @class(['k-bankcard', 'k-night' => $deliveryMan->account_no, 'is-blank' => !$deliveryMan->account_no])>
                        <b dir="auto">{{ $deliveryMan->bank_name ?? translate('no_bank_yet') }}</b>
                        <span class="k-bankcard__number" dir="ltr" aria-label="{{ translate('account_no') }}">{{ $deliveryMan->account_no ?? '•••• •••• ••••' }}</span>
                        <dl>
                            <div><dt>{{ translate('holder_name') }}</dt><dd dir="auto">{{ $deliveryMan->holder_name ?? '-' }}</dd></div>
                            <div><dt>{{ translate('branch') }}</dt><dd dir="auto">{{ $deliveryMan->branch ?? '-' }}</dd></div>
                        </dl>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <x-k.dialog id="take-cash" size="narrow" :title="translate('the_rider_hands_over_the_cash')" :lead="translate('count_it_first_then_write_the_sum')">
        <div class="modal-body">@include('admin-views.delivery-man.partials._take-cash')</div>
    </x-k.dialog>
@endsection
