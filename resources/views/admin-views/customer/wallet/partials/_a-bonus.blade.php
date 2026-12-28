{{-- One bonus of the list, read as the sentence it is. One that is switched on is drawn large, the others stand quietly behind it. --}}
@php
    use App\Services\Customer\RiseOfABonus;
    use App\Services\Storefront\StorefrontChoice;

    $rise = RiseOfABonus::of(bonus: $item);
    $printed = static fn (mixed $amount): string => $markets->inMoneyOf(market: $markets->of(row: $item), callback: static fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount)));
    $strong = static fn (string $figure): string => '<b class="k-num"><bdi>' . e($figure) . '</bdi></b>';
    $sentence = strtr(e(translate('whoever_adds_this_or_more_gets_this_on_top')), [
        ':amount' => $strong($printed($item->min_add_money_amount)),
        ':bonus' => $strong($item->bonus_type === 'percentage' ? (float) $item->bonus_amount . '%' : $printed($item->bonus_amount)),
    ]);
    $atTheMost = strtr(e(translate('and_this_at_the_most')), [':cap' => $strong($printed($item->max_bonus_amount))]);
@endphp
<li @class(['k-rules__one', 'is-on' => $item->is_active, 'is-over' => $isOver]) data-k-bonus="{{ $item->id }}">
    @component('admin-views.customer.wallet.partials._rise', ['starts' => $rise->starts, 'stacks' => $item->is_active ? 15 : 10])
        <span class="k-rise__from"><b class="k-num">{{ $printed($item->min_add_money_amount) }}</b></span>
        @if ($rise->stopsAt !== null)
            <span class="k-rise__stops"><b class="k-num" data-k-tip="{{ translate('from_here_on_the_bonus_grows_no_more') }}">{{ $printed($rise->stopsAt) }}</b></span>
        @endif
    @endcomponent
    <div class="k-rules__said">
        <h3><bdi>{{ $item->title }}</bdi> @if ($markets->isAsked(table: $item->getTable()))<x-k.badge :dot="false">{{ StorefrontChoice::nameOf(country: $markets->of(row: $item)) }}</x-k.badge>@endif</h3>
        <p class="k-rules__sentence">{!! $sentence !!}@if ($item->bonus_type != "fixed"){!! $atTheMost !!}@endif</p>
        @if ($rise->givesNothing)
            <p class="k-rule__doubt">{{ translate('with_this_nothing_is_given') }}</p>
        @endif
        @if ($item->description)
            <p class="k-rules__more"><bdi>{{ $item->description }}</bdi></p>
        @endif
    </div>
    <x-k.term :from="$item->start_date_time" :to="$item->end_date_time" :said="$isOver ? translate('expired') : null" />
    <div class="k-rules__do">
        <form action="{{route('admin.customer.wallet.bonus-setup-status')}}" method="post" id="bonus-setup-{{ $item->id }}-form" class="no-reload-form">
            @csrf
            <input type="hidden" name="id" value="{{ $item['id'] }}">
            <label class="switcher" for="bonus-setup-{{ $item->id }}" @if ($isOver) data-k-tip="{{ translate('end_date_time_is_expired_update_the_end_time') }}" @endif>
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="bonus-setup-{{ $item->id }}"
                       aria-label="{{ translate('status') }} {{ $item->title }}" @checked($item->is_active) @disabled($isOver)
                       @unless ($isOver)
                           data-modal-type="input-change-form"
                           data-modal-form="#bonus-setup-{{ $item->id }}-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/back-end/img/modal/bonus-turn-on.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/back-end/img/modal/bonus-turn-off.png') }}"
                           data-on-title="{{ translate('are_you_sure_to_turn_on_this_bonus_status') . '?' }}"
                           data-off-title="{{ translate('are_you_sure_to_turn_off_this_bonus_status') . '?' }}"
                           data-on-message="<p>{{ translate('when_you_turn_on_the_bonus,_customer_will_receive_this_bonus_&_enjoy_it') . '.' }}</p>"
                           data-off-message="<p>{{ translate('when_you_turn_off_the_bonus,_this_bonus_offer_will_be_hidden_for_all_customer') . '.' }}</p>"
                           data-on-confirm-text="{{ translate('turn_on') }}"
                           data-off-confirm-text="{{ translate('turn_off') }}"
                       @endunless>
                <span class="switcher_control"></span>
            </label>
        </form>
        <a class="k-round" href="{{ route('admin.customer.wallet.bonus-setup-edit', ['id' => $item->id]) }}" aria-label="{{ translate('edit') }} {{ $item->title }}" data-k-tip="{{ translate('edit') }}"><x-k.icon name="edit" :size="17" /></a>
        <button type="button" class="k-round delete-data" data-id="wallet-bonus-{{ $item['id'] }}" aria-label="{{ translate('delete') }} {{ $item->title }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="17" /></button>
        <form action="{{route('admin.customer.wallet.bonus-setup-delete',['id'=>$item['id']])}}" method="post" id="wallet-bonus-{{ $item['id'] }}">
            @csrf @method('delete')
        </form>
    </div>
</li>
