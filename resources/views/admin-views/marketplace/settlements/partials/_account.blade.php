{{-- The four places the shop's money may lie in, kept genuinely apart, and one line for each currency: "available" is what the shop can actually be paid, "pending" is still inside the
     return window. A place is the filter of the book beneath it. --}}
@php
    $places = ['pending' => 'still_inside_the_return_window', 'available' => 'free_to_be_paid_to_the_shop', 'reserved' => 'held_for_a_payout_on_its_way', 'paid' => 'already_paid_out'];
    $chosen = request('status');
@endphp
<section class="k-purse">
    <div class="k-purse__row k-purse__row--heads">
        <span>{{ translate('total_balance') }}</span>
        @foreach ($places as $place => $meaning)
            <a class="is-{{ $place }}" href="{{ route('admin.marketplace.ledger', ['sellerId' => $sellerId] + array_filter(['entry_type' => request('entry_type'), 'status' => $chosen === $place ? null : $place])) }}" @if ($chosen === $place) aria-current="true" @endif>
                <b>{{ translate($place) }}</b><small>{{ translate($meaning) }}</small>
            </a>
        @endforeach
    </div>
    @foreach ($account ?: ['' => []] as $code => $figures)
        @php($whole = array_sum(array_map(static fn (string $place): float => max(0, $figures[$place] ?? 0), array_keys($places))))
        <div class="k-purse__row">
            <span class="visually-hidden">{{ translate('total_balance') }}</span>
            <strong class="k-num">{{ accountMoney((string) $code, $figures['balance'] ?? 0) }}</strong>
            @foreach ($places as $place => $meaning)
                <span class="visually-hidden">{{ translate($place) }}</span>
                <span class="k-num {{ (float) ($figures[$place] ?? 0) === 0.0 ? 'is-nothing' : '' }}" data-k-name="{{ translate($place) }}">{{ accountMoney((string) $code, $figures[$place] ?? 0) }}</span>
            @endforeach
            @if ($whole > 0)
                <i class="k-purse__bar" aria-hidden="true">
                    @foreach ($places as $place => $meaning)
                        @if (($figures[$place] ?? 0) > 0)<u class="is-{{ $place }}" style="--k-grow:{{ round($figures[$place] / $whole * 100, 2) }}"></u>@endif
                    @endforeach
                </i>
            @endif
        </div>
    @endforeach
</section>
