{{-- The plans the provider confirmed in writing, for where it does not say them itself. One person writes, another approves, and it counts from its day to its day. --}}
<section class="k-pane k-pay-pad k-pay-paper">
    <header><h2>{{ translate('pay_plan_plans_confirmed_on_paper') }}</h2></header>
    <p>{{ translate($speaksForItself ? 'pay_plan_this_company_says_its_plan_itself_and_a_paper_is_used_only_where_it_says_none' : 'pay_plan_this_company_says_no_plan_itself_so_without_an_approved_paper_nothing_is_shown') }}</p>
    @foreach ($papers as $paper)
        <div class="k-pay-paper__said">
            <p>
                <b>{{ sideBySide([countOf(of: 'payment', count: $paper->payments), \App\Services\Payments\PayPlans\PlansInWords::periodInWords(gap: ['unit' => $paper->gap_unit, 'count' => $paper->gap_count]), $paper->currency]) }}</b>
                <small>{{ translate('from_day') }} {{ dateForItsReaders($paper->valid_from, 'j M Y') }} {{ translate('until_day') }} {{ dateForItsReaders($paper->valid_until, 'j M Y') }}</small>
                <small>{{ translate('pay_plan_fees') }}: {{ $paper->fees === null ? translate('pay_plan_the_provider_does_not_say') : amountWithCode(amount: $paper->fees, currencyCode: $paper->currency) }}</small>
                <small>{{ translate('pay_plan_where_it_is_written') }}: <bdi>{{ $paper->source }}</bdi></small>
            </p>
            @if ($paper->approved_at)<x-k.badge tone="success">{{ translate('pay_plan_approved') }}</x-k.badge>@else<x-k.badge tone="warning">{{ translate('waits_for_another_person') }}</x-k.badge>@endif
            @if ($mayApprove)
                @if ($paper->approved_at === null)
                    @if ($paper->written_by === auth('admin')->id())<small>{{ translate('another_person_approves_what_you_wrote') }}</small>
                    @else
                        <form action="{{ route('admin.payments.gateways.plans.papers.approve', ['gateway' => $gateway->key, 'paper' => $paper->id]) }}" method="post" autocomplete="off">@csrf<x-k.step-up id="approve-{{ $paper->id }}" class="k-pay-sure" /><x-k.button type="submit" size="sm" variant="primary">{{ translate('approve_this_paper') }}</x-k.button></form>
                    @endif
                @endif
                <form action="{{ route('admin.payments.gateways.plans.papers.revoke', ['gateway' => $gateway->key, 'paper' => $paper->id]) }}" method="post">@csrf<x-k.button type="submit" size="sm" variant="ghost">{{ translate('take_this_paper_back') }}</x-k.button></form>
            @endif
        </div>
    @endforeach
    @if ($mayApprove)
        <details class="k-account__keys" @if (old('source') !== null) open @endif>
            <summary>{{ translate('write_a_paper_down') }}</summary>
            <form action="{{ route('admin.payments.gateways.plans.papers.store', ['gateway' => $gateway->key]) }}" method="post" autocomplete="off">
                @csrf
                <input type="hidden" name="market" value="{{ $market->key }}">
                <div class="k-pay-fields">
                    <x-k.field :label="translate('pay_plan_name_of_the_plan')" for="paper-product" required><input class="form-control" id="paper-product" name="product" maxlength="64" value="{{ old('product') }}" required></x-k.field>
                    <x-k.field :label="translate('pay_plan_number_of_payments')" for="paper-payments" required><input class="form-control k-num" type="number" min="2" max="60" id="paper-payments" name="payments" value="{{ old('payments') }}" required></x-k.field>
                    <x-k.field :label="translate('pay_plan_first_payment_in_percent')" for="paper-first" :hint="translate('pay_plan_empty_when_all_are_equal')"><input class="form-control k-num" id="paper-first" name="first_share" inputmode="decimal" dir="ltr" value="{{ old('first_share') }}"></x-k.field>
                    <x-k.field :label="translate('pay_plan_who_carries_the_last_coin')" for="paper-remainder" :hint="translate('pay_plan_without_it_an_amount_that_does_not_divide_evenly_shows_no_plan')"><select class="form-select" id="paper-remainder" name="remainder"><option value="">{{ translate('pay_plan_the_provider_does_not_say') }}</option><option value="first" @selected(old('remainder') === 'first')>{{ translate('pay_plan_the_first_payment') }}</option><option value="last" @selected(old('remainder') === 'last')>{{ translate('pay_plan_the_last_payment') }}</option></select></x-k.field>
                    <x-k.field :label="translate('pay_plan_every')" for="paper-gap" required><input class="form-control k-num" type="number" min="1" max="365" id="paper-gap" name="gap_count" value="{{ old('gap_count', 1) }}" required></x-k.field>
                    <x-k.field :label="translate('pay_plan_day_week_or_month')" for="paper-unit" required><select class="form-select" id="paper-unit" name="gap_unit">@foreach (['month' => translate('month'), 'week' => translate('week'), 'day' => translate('Day')] as $unit => $word)<option value="{{ $unit }}" @selected(old('gap_unit') === $unit)>{{ $word }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('pay_plan_fees') . ' (' . $market->currency . ')'" for="paper-fees" :hint="translate('pay_plan_0_only_when_the_paper_says_there_are_none')"><input class="form-control k-num" id="paper-fees" name="fees" inputmode="decimal" dir="ltr" value="{{ old('fees') }}"></x-k.field>
                    <x-k.field :label="translate('pay_plan_from_an_amount_of') . ' (' . $market->currency . ')'" for="paper-min"><input class="form-control k-num" id="paper-min" name="minimum" inputmode="decimal" dir="ltr" value="{{ old('minimum') }}"></x-k.field>
                    <x-k.field :label="translate('pay_plan_up_to_an_amount_of') . ' (' . $market->currency . ')'" for="paper-max"><input class="form-control k-num" id="paper-max" name="maximum" inputmode="decimal" dir="ltr" value="{{ old('maximum') }}"></x-k.field>
                    <x-k.field :label="translate('from_day')" for="paper-from" required><input class="form-control" type="date" id="paper-from" name="valid_from" value="{{ old('valid_from', now()->toDateString()) }}" required></x-k.field>
                    <x-k.field :label="translate('until_day')" for="paper-until" required><input class="form-control" type="date" id="paper-until" name="valid_until" value="{{ old('valid_until') }}" required></x-k.field>
                    <x-k.field :label="translate('pay_plan_where_it_is_written')" for="paper-source" required><input class="form-control" id="paper-source" name="source" maxlength="500" value="{{ old('source') }}" required></x-k.field>
                    <x-k.field :label="translate('pay_plan_link_of_the_terms')" for="paper-terms"><input class="form-control" type="url" id="paper-terms" name="terms_url" maxlength="500" dir="ltr" placeholder="https://" value="{{ old('terms_url') }}"></x-k.field>
                </div>
                <x-k.button type="submit" variant="primary">{{ translate('pay_plan_keep_the_paper') }}</x-k.button>
            </form>
        </details>
    @endif
</section>
