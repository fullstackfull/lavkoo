{{-- One request as the slip of a transfer: how much, to whom and into which account, and on its stub what can be done with it now. --}}
@php
    use App\Services\Marketplace\PayoutDestinations;

    $account = $accountsPaidInto[$payout->id] ?? [];
@endphp
<li class="k-slip is-{{ str_replace('_', '-', $payout->status) }}">
    <div class="k-slip__sum">
        <strong class="k-num">{{ accountMoney($payout->currency, $payout->amount) }}</strong>
        @if ($payout->payout_currency && $payout->payout_amount)
            <span><b class="k-num">{{ amountWithCode($payout->payout_amount, $payout->payout_currency) }}</b> <small>{{ translate('exchange_rate') }}: <span class="k-num">{{ rtrim(rtrim(number_format($payout->exchange_rate, 6), '0'), '.') }}</span></small></span>
        @endif
        <small><bdi>{{ $payout->reference }}</bdi> @if ($payout->created_at)<time>{{ dateForItsReaders($payout->created_at, 'j M Y, H:i') }}</time>@endif</small>
    </div>
    <div class="k-slip__to">
        @include('admin-views.marketplace.partials._shop', ['shop' => $shops[$payout->seller_id] ?? null, 'id' => $payout->seller_id, 'href' => route('admin.marketplace.ledger', $payout->seller_id)])
        <dl>
            <div><dt>{{ translate('method') }}</dt><dd>{{ translate($payout->method) }}</dd></div>
            {{-- The end of a name, or a figure hidden from end to end, tells no account from another. --}}
            @foreach (array_filter(\Illuminate\Support\Arr::except($account, ['Method name']), static fn (string $value): bool => trim($value, '•') !== '') as $label => $value)
                <div><dt>{{ PayoutDestinations::nameOf(field: $label) }}</dt><dd><bdi dir="ltr">{{ $value }}</bdi></dd></div>
            @endforeach
        </dl>
        @if ($payout->review_note)<p class="k-slip__note" dir="auto">{{ $payout->review_note }}</p>@endif
    </div>
    <div class="k-slip__stub">
        <p class="k-slip__state"><i aria-hidden="true"></i>{{ translate($payout->status) }}@if ($payout->payment_reference)<bdi>{{ $payout->payment_reference }}</bdi>@endif</p>
        @if (in_array($payout->status, ['requested', 'under_review']))
            <form action="{{ route('admin.marketplace.payouts.approve', $payout->id) }}" method="post">
                @csrf
                <button type="submit" class="k-btn k-btn--primary">{{ translate('approve') }}</button>
            </form>
            <button type="button" class="k-btn k-btn--ghost k-slip__no" data-bs-toggle="modal" data-bs-target="#reject-{{ $payout->id }}">{{ translate('reject') }}</button>
        @elseif ($payout->status === 'approved')
            <button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#pay-{{ $payout->id }}">{{ translate('mark_paid') }}</button>
            <button type="button" class="k-btn k-btn--ghost k-slip__no" data-bs-toggle="modal" data-bs-target="#reject-{{ $payout->id }}">{{ translate('reject') }}</button>
            <button type="button" class="k-btn k-btn--ghost" data-bs-toggle="modal" data-bs-target="#fail-{{ $payout->id }}">{{ translate('mark_failed') }}</button>
        @elseif ($payout->status === 'paid' || $payout->status === 'processing')
            {{-- A bank bounce arrives days after the payment was recorded. --}}
            <button type="button" class="k-btn k-btn--ghost" data-bs-toggle="modal" data-bs-target="#fail-{{ $payout->id }}">{{ translate('mark_failed') }}</button>
        @elseif ($payout->status === 'failed')
            <form action="{{ route('admin.marketplace.payouts.reissue', $payout->id) }}" method="post">
                @csrf
                <button type="submit" class="k-btn k-btn--secondary" data-k-sure="{{ translate('open_a_new_payout_request_for_the_same_amount') }}">{{ translate('send_again') }}</button>
            </form>
        @endif
    </div>
</li>
