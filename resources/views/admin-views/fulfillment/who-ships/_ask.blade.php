{{-- One condition of a rule. It is sent only while it is asked for. Expects $fact, $said (null where it is not asked) and $names. --}}
@php
    use App\Enums\Fulfillment\RuleFact;
    use App\Services\Fulfillment\Centre\ChoicesOfAFact;
    use App\Services\Fulfillment\Centre\RuleAsWritten;

    $name = 'conditions[' . $fact->value . ']';
    $isAClock = $fact === RuleFact::TimeOfDay;
    $unit = match ($fact) { RuleFact::Weight => 'gram', RuleFact::LongestSide => 'millimetre', default => null };
@endphp
<fieldset class="k-clause" data-k-ask="{{ $fact->value }}" @disabled($said === null) @if ($said === null) hidden @endif>
    <legend>{{ translate($fact->labelKey()) }}</legend>
    <input type="hidden" name="{{ $name }}[asked]" value="1">
    @if ($notYet = ChoicesOfAFact::whatIsNotKnownYet($fact))<p class="k-clause__not-yet">{{ translate($notYet) }}</p>@endif
    @if ($fact->isAFigure())
        <div class="k-clause__figures">
            @foreach (['min' => 'no_less_than', 'max' => 'no_more_than'] as $end => $word)
                <label><span>{{ translate($isAClock ? ['min' => 'from', 'max' => 'until'][$end] : $word) }}</span><input class="form-control" dir="ltr" name="{{ $name }}[{{ $end }}]" @if ($isAClock) type="time" @else type="number" min="0" step="{{ $fact->isMoney() ? '0.001' : '1' }}" @endif value="{{ $isAClock ? RuleAsWritten::clockOf(isset($said[$end]) ? (float) $said[$end] : null) : ($said[$end] ?? '') }}"></label>
            @endforeach
            @if ($fact->isMoney())<label><span>{{ translate('currency') }}</span><input class="form-control" dir="ltr" name="{{ $name }}[currency]" maxlength="3" value="{{ $said['currency'] ?? '' }}"></label>@endif
            @if ($unit)<span class="k-clause__unit">{{ translate($unit) }}</span>@endif
        </div>
    @else
        @include('admin-views.fulfillment.who-ships._tokens', ['name' => $name . '[in]', 'values' => $said['in'] ?? [], 'says' => translate('one_of_these')])
        @include('admin-views.fulfillment.who-ships._tokens', ['name' => $name . '[not_in]', 'values' => $said['not_in'] ?? [], 'says' => translate('except_these')])
    @endif
    <button class="k-round" type="button" data-k-unask aria-label="{{ translate('take_away') }}: {{ translate($fact->labelKey()) }}"><x-k.icon name="close" :size="17" /></button>
</fieldset>
