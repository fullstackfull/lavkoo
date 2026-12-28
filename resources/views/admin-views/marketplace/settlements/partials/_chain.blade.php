{{-- The way of a shop's money as one chain: what is free and in no statement yet, and then every step a statement goes through. Each ring is the filter of the list. --}}
@php
    $links = ['calculated' => 'they_are_reckoned_and_wait_for_a_look', 'under_review' => 'somebody_looks_at_them', 'approved' => 'they_may_be_paid', 'paid' => 'the_money_has_left'];
    $aside = ['draft', 'cancelled'];
@endphp
<section class="k-pane k-night k-stage k-chain">
    <form class="k-chain__free" action="{{ route('admin.marketplace.settlements.calculate') }}" method="post">
        @csrf
        <h2 class="k-title">{{ translate('net_waiting_to_be_settled') }}</h2>
        <div class="k-chain__money">
            @foreach ($waiting['net'] as $currency => $net)
                <b class="k-num" data-k-waits>{{ $settlementCurrency->format(amount: $net, currency: (string) $currency) }}</b>
            @endforeach
        </div>
        {{-- The one number that tells the operator whether Calculate will do anything. --}}
        <p class="k-chain__who">{{ translate('vendors_with_money_waiting') }}: <b class="k-num" data-k-waits>{{ $waiting['vendors'] }}</b></p>
        <button type="submit" class="k-btn k-btn--primary" data-k-sure="{{ translate('calculate_settlements_for_all_vendors_with_money_waiting') }}" {{ $waiting['vendors'] === 0 ? 'disabled' : '' }}>
            <span>{{ translate('calculate_settlements') }}</span>
        </button>
    </form>
    <nav class="k-chain__links" aria-label="{{ translate('status') }}">
        <ol>
            @foreach ($links as $key => $meaning)
                <li class="is-{{ str_replace('_', '-', $key) }} {{ ($counts[$key] ?? 0) === 0 ? 'is-none' : '' }}">
                    <a href="{{ route('admin.marketplace.settlements.index', $status === $key ? [] : ['status' => $key]) }}" @if ($status === $key) aria-current="true" @endif>
                        <span class="k-chain__ring"><b class="k-num">{{ number_format($counts[$key] ?? 0) }}</b></span>
                        <span class="k-chain__name">{{ translate($key) }}</span>
                        <small>{{ translate($meaning) }}</small>
                    </a>
                </li>
            @endforeach
        </ol>
        <div class="k-chain__aside">
            <a href="{{ route('admin.marketplace.settlements.index') }}" @if (!$status) aria-current="true" @endif>{{ translate('all') }} <span class="k-num">{{ number_format(array_sum($counts)) }}</span></a>
            @foreach ($aside as $key)
                <a href="{{ route('admin.marketplace.settlements.index', ['status' => $key]) }}" @if ($status === $key) aria-current="true" @endif>{{ translate($key) }} <span class="k-num">{{ number_format($counts[$key] ?? 0) }}</span></a>
            @endforeach
        </div>
    </nav>
</section>
