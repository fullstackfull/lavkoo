{{-- When each check of the money last ran and what came of it. Expects $checks, $followsUp and $seesEveryCountry. --}}
<section aria-labelledby="money-checks-title" class="mt-5">
    <header class="k-pane__head mb-2">
        <h2 class="k-title" id="money-checks-title">{{ translate('what_is_checked_by_itself') }}</h2>
    </header>
    <div class="k-table-wrap">
        <table class="k-table k-table--folds">
            <thead><tr><th>{{ translate('check') }}</th><th>{{ translate('last_run') }}</th><th>{{ translate('status') }}</th></tr></thead>
            <tbody>
                @foreach ($checks as $check)
                    <tr>
                        <td class="k-cell--grows">
                            <b>{{ $check['name'] }}</b>
                            @if ($seesEveryCountry && ($check['open']['count'] ?? 0) > 0)
                                <details><summary>{{ translate('differences_that_are_still_open') }} <span class="k-num">({{ number_format($check['open']['count']) }})</span></summary>
                                    <ul>
                                        @foreach ($check['open']['kinds'] as $kind => $ids)
                                            <li><bdi dir="ltr">{{ $kind }}</bdi>: <bdi class="k-num" dir="ltr">{{ implode(', ', array_slice($ids, 0, 100)) }}{{ count($ids) > 100 ? ', …' : '' }}</bdi></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                            @if ($seesEveryCountry && $check['said'])
                                <details><summary>{{ translate('show_details') }}</summary><pre dir="ltr" class="k-num" tabindex="0">{{ $check['said'] }}</pre></details>
                            @endif
                        </td>
                        <td>@if ($check['at'])<time datetime="{{ $check['at']->toIso8601String() }}">{{ dateForItsReaders($check['at'], 'j M Y g:i A') }}</time>@else{{ translate('not_seen_yet') }}@endif</td>
                        <td>
                            @switch ($check['status'])
                                @case('success')
                                    @if (($check['open']['count'] ?? 0) > 0)<x-k.badge tone="warning">{{ translate('nothing_new_since_the_last_run') }}</x-k.badge>@else<x-k.badge tone="success">{{ translate('in_order') }}</x-k.badge>@endif
                                    @break
                                @case('failed')<x-k.badge tone="danger">{{ translate('needs_a_look') }}</x-k.badge>@break
                                @case(null)<x-k.badge>{{ translate('not_seen_yet') }}</x-k.badge>@break
                                @case('running')<x-k.badge>{{ translate('running') }}</x-k.badge>@break
                                @default<x-k.badge>{{ translate('skipped') }}</x-k.badge>
                            @endswitch
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($seesEveryCountry)
        <form class="k-watch mt-3" action="{{ route('admin.marketplace.reconciliation.payments.follow-up') }}" method="post">
            @csrf
            <label class="k-yesno">
                <input class="k-switch" type="checkbox" name="status" value="1" @checked($followsUp)>
                <span>
                    <b>{{ translate('ask_the_gateway_about_payments_nobody_came_back_from') }}</b>
                    <small>{{ translate('a_payment_that_was_taken_gets_its_order_also_when_the_customer_closed_the_page') }}</small>
                </span>
            </label>
            <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
        </form>
    @endif
</section>
