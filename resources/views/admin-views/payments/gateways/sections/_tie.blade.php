{{-- The head of one assignment: whose account, where, in which money, and what is wrong with it. --}}
<legend><x-k.flag :market="$tie['market']" :size="24" /><span>{{ $markets[$tie['market']]->name }} <bdi class="k-num">{{ $tie['currency'] }}</bdi></span><small><bdi>{{ $accounts[$tie['account']]->label }}</bdi></small></legend>
@isset($refusals[$key])<p class="k-pay-row__wrong">{{ \App\Services\Payments\Panel\WordsOfPaying::reason($refusals[$key]->reason->value) }}@if ($refusals[$key]->detail) <bdi>{{ $refusals[$key]->detail }}</bdi>@endif</p>@endisset
