{{-- The plans of one way that is paid in parts ($plans, as PlansInWords writes them). None is chosen for the customer; payment.js marks the one they looked at beside the price. --}}
<fieldset class="lk-plans" data-lk-seen-before="{{ translate('you_looked_at_this_plan_beside_the_price') }}">
    <legend>{{ translate('choose_the_plan_you_pay_by') }}</legend>
    <p class="lk-plans__another" data-lk-plan-is-another hidden>{{ translate('the_plan_you_looked_at_is_not_offered_for_this_sum_choose_one_of_these') }}</p>
    @foreach ($plans as $plan)
        <x-lk.choice :title="$plan['line']" data-lk-promise="{{ $plan['promise'] }}">
            <x-slot:input><input type="radio" name="{{ \App\Services\Payments\Doors\StartAtTheDoor::PLAN }}" value="{{ $plan['chosen_by'] }}" required></x-slot:input>
            <span class="lk-choice__text">{{ translate('pay_plan_total') }} <bdi>{{ $plan['total']['text'] }}</bdi>. {{ $plan['fees_line'] }}</span>
            @if ($plan['decides_words'])<span class="lk-choice__text">{{ $plan['decides_words'] }}</span>@endif
            @if ($plan['valid_until_words'])<span class="lk-choice__text">{{ translate('until_day') }} {{ $plan['valid_until_words'] }}</span>@endif
            @if ($plan['terms_url'])<a href="{{ $plan['terms_url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ translate('pay_plan_read_the_terms') }}</a>@endif
        </x-lk.choice>
    @endforeach
</fieldset>
