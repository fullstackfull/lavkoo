{{-- What waits to be paid, a stack of cheques for every money. Expects `stacks` of WhoWaitsForMoney. --}}
<ul class="k-stacks">
    @foreach ($stacks as $stack)
        <li class="k-stacks__one" style="--k-sheets:{{ min(6, $stack['count']) }}">
            <i class="k-stacks__sheets" aria-hidden="true">@for ($sheet = 0; $sheet < min(6, $stack['count']); $sheet++)<b style="--k-at:{{ $sheet }}"></b>@endfor</i>
            <div class="k-stacks__top">
                @if ($stack['amount'] === null)
                    <p class="k-stacks__none">{{ translate('in_several_currencies_so_no_sum') }}</p>
                @else
                    @php $sum = $stack['money']->written(amount: $stack['amount']); @endphp
                    <p class="k-stacks__sum k-num" style="--k-letters:{{ mb_strlen($sum) }}">{{ $sum }}</p>
                @endif
                <p>{{ translate('requests_waiting') }}: <span class="k-num">{{ number_format($stack['count']) }}</span></p>
                @if ($stack['since'])<p>{{ translate('the_first_asked') }}: <time datetime="{{ $stack['since']->toIso8601String() }}">{{ $stack['since']->diffForHumans() }}</time></p>@endif
            </div>
        </li>
    @endforeach
</ul>
