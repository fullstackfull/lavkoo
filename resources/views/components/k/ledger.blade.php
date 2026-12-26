@props([
    'title',
    'leadLabel',
    'leadAmount',
    'rows',      // [['label' =>, 'amount' =>], …], already written with their currency
])
<section {{ $attributes->merge(['class' => 'k-ledger']) }}>
    <div class="k-ledger__lead">
        <h2 class="k-ledger__title">{{ $title }}</h2>
        <div>
            <div class="k-ledger__amount k-num">{{ $leadAmount }}</div>
            <div class="k-ledger__label">{{ $leadLabel }}</div>
        </div>
        @isset($action)<div class="k-ledger__action">{{ $action }}</div>@endisset
    </div>
    <dl class="k-ledger__rows">
        @foreach ($rows as $row)
            <div>
                <dt>{{ $row['label'] }}</dt>
                <dd class="k-num">{{ $row['amount'] }}</dd>
            </div>
        @endforeach
    </dl>
</section>
