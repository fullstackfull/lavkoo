{{-- How a year, a month or a week went, one line a party. Only the shape: these answers add what was sold in every currency, so no amount is written; the home page has the amounts, one currency at a time. --}}
<x-k.pane :title="$title" :note="['yearEarn' => translate('this_Year'), 'MonthEarn' => translate('this_Month'), 'WeekEarn' => translate('this_Week')][$dateType] ?? null" class="k-period-lines">
    <ul>
        @foreach ($lines as $party => $values)
            <li>
                <b>{{ $party }}</b>
                <span class="k-spark" data-k-spark="{{ json_encode(array_map('floatval', $values)) }}" data-k-kind="line" data-k-colour="--p-em" aria-hidden="true"></span>
                <small>{{ translateIfKnown((string) ($label[0] ?? '')) }}</small><small>{{ translateIfKnown((string) ($label[count($label) - 1] ?? '')) }}</small>
            </li>
        @endforeach
    </ul>
</x-k.pane>
