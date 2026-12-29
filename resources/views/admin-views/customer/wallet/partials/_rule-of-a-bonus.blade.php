{{-- A bonus is asked for as the sentence it is: whoever puts in so much gets so much on top. Shared by a new one and by one that is changed (`bonus`); `currency` is the sign of
     the money of its market, `typed` writes an amount the way it is typed there. --}}
@php
    $isFixed = ($bonus->bonus_type ?? 'percentage') === 'fixed';
    $sentence = translate('whoever_adds_this_or_more_gets_this_on_top');
    // a comma of its own does not stand behind a blank
    $atTheMost = str_ends_with($sentence, ':bonus') ? preg_replace('/^[،,\s]+/u', '', translate('and_this_at_the_most')) : translate('and_this_at_the_most');
    $blanks = static fn (string $sentence): array => preg_split('/(:\w+)/', $sentence, flags: PREG_SPLIT_DELIM_CAPTURE);
@endphp
<div class="k-rule" data-k-bench>
    <div class="k-rule__asked">
        <div class="k-field">
            <label class="k-field__label" for="bonus-type" id="bonus-type-name">{{ translate('bonus_type') }}</label>
            <div class="select-wrapper">
                <select name="bonus_type" id="bonus-type" class="form-select" data-required-msg="{{ translate('bonus_type_field_is_required') }}" required>
                    <option value="percentage" @selected(!$isFixed)>{{ translate('percentage') . '(%)' }}</option>
                    <option value="fixed" @selected($isFixed)>{{ translate('fixed_amount') }}</option>
                </select>
            </div>
            <x-k.choose for="bonus-type" look="words">
                <x-k.choice value="percentage">{{ translate('percentage') }}</x-k.choice>
                <x-k.choice value="fixed">{{ translate('fixed_amount') }}</x-k.choice>
            </x-k.choose>
        </div>
        @includeWhen(isset($market), 'admin-views.partials._market-of-a-settings-row', ['table' => 'add_fund_bonus_categories'] + ($market ?? []))
    </div>

    <p class="k-rule__sentence">
        @foreach ($blanks($sentence) as $part)
            @if ($part === ':amount')
                <span class="k-rule__blank">
                    <label class="visually-hidden" for="min_add_money_amount">{{ translate('minimum_add_amount') }}</label>
                    <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="min_add_money_amount" min="0" id="min_add_money_amount" placeholder="100" inputmode="decimal"
                           value="{{ $bonus === null ? '' : $typed($bonus->min_add_money_amount) }}" data-required-msg="{{ translate('min_add_money_amount_field_is_required') }}" required>
                    <span class="settings-row-currency">{{ $currency }}</span>
                </span>
            @elseif ($part === ':bonus')
                <span class="k-rule__blank is-sand">
                    <label class="visually-hidden" for="bonus_amount">{{ translate('bonus_amount') }}</label>
                    <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="bonus_amount" min="0" id="bonus_amount" placeholder="5" inputmode="decimal"
                           value="{{ $bonus === null ? '' : ($isFixed ? $typed($bonus->bonus_amount) : $bonus->bonus_amount) }}" data-required-msg="{{ translate('bonus_amount_field_is_required') }}" required>
                    <span id="bonus-title-percent"><span data-k-when="bonus_type=percentage">%</span><span class="settings-row-currency" data-k-when="bonus_type=fixed" @if (!$isFixed) hidden @endif>{{ $currency }}</span></span>
                </span>
            @else
                {{ $part }}
            @endif
        @endforeach
        <span id="max-bonus-amount-area" @class(['begins-with-a-comma' => preg_match('/^[،,]/u', trim($atTheMost)) === 1]) data-k-when="bonus_type=percentage" @if ($isFixed) hidden @endif>
            @foreach ($blanks($atTheMost) as $part)
                @if ($part === ':cap')
                    <span class="k-rule__blank is-sand">
                        <label class="visually-hidden" for="max_bonus_amount">{{ translate('maximum_bonus') }}</label>
                        <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="max_bonus_amount" min="0" id="max_bonus_amount" placeholder="50" inputmode="decimal"
                               value="{{ $bonus === null ? '' : $typed($bonus->max_bonus_amount) }}" data-k-needed>
                        <span class="settings-row-currency">{{ $currency }}</span>
                    </span>
                @else
                    {{ $part }}
                @endif
            @endforeach
        </span>
    </p>

    @component('admin-views.customer.wallet.partials._rise', ['starts' => $bonus === null ? .1 : App\Services\Customer\RiseOfABonus::of(bonus: $bonus)->starts, 'stacks' => $bonus === null ? 15 : 30])
        <span class="k-rise__from" aria-hidden="true"><bdi data-k-mirror="min_add_money_amount"></bdi></span>
        <span class="k-rise__cap" aria-hidden="true"><bdi data-k-mirror="max_bonus_amount" data-k-when="bonus_type=percentage"></bdi><bdi data-k-mirror="bonus_amount" data-k-when="bonus_type=fixed" hidden></bdi></span>
    @endcomponent
    <p class="k-rule__doubt" role="status" data-k-doubts data-nothing="{{ translate('with_this_nothing_is_given') }}" data-much="{{ translate('the_bonus_is_more_than_what_is_put_in') }}" hidden></p>

    <div class="k-rule__days">
        <x-k.field :label="translate('Start_Date')" for="start-date-time" required>
            <input type="date" name="start_date_time" id="start-date-time" class="k-input" value="{{ $bonus?->start_date_time?->format('Y-m-d') }}" data-required-msg="{{ translate('start_date_field_is_required') }}" required>
        </x-k.field>
        <x-k.field :label="translate('End_Date')" for="end-date-time" required>
            <input type="date" name="end_date_time" id="end-date-time" class="k-input" value="{{ $bonus?->end_date_time?->format('Y-m-d') }}" data-required-msg="{{ translate('end_date_field_is_required') }}" required>
        </x-k.field>
        <x-k.field :label="translate('bonus_title')" for="bonus_title" required>
            <input type="text" name="title" class="k-input" id="bonus_title" dir="auto" value="{{ $bonus?->title }}" placeholder="{{ translate('ex') . ': ' . translate('EID_Dhamaka') }}" data-required-msg="{{ translate('bonus_title_field_is_required') }}" required>
        </x-k.field>
        <x-k.field :label="translate('short_description')" for="short_desc">
            <input type="text" name="description" class="k-input" id="short_desc" dir="auto" value="{{ $bonus?->description }}">
        </x-k.field>
    </div>
</div>
