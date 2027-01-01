@php
    use App\Services\Payments\Settlements\Enums\DifferenceReason;
    use App\Services\Payments\Settlements\Enums\DifferenceState;

    $isOpen = $row->in_force !== null;
    $written = static fn (?string $amount): string => $amount === null ? '—' : amountWithCode($amount, $row->currency);
@endphp
<li class="k-settle__difference">
    <header>
        <b>{{ $row->kind->inWords() }}</b>
        <x-k.badge :tone="$row->state->tone()">{{ $row->state->inWords() }}</x-k.badge>
        <span class="k-note">{{ translate('since') }} <time datetime="{{ $row->since->toDateString() }}">{{ dateForItsReaders($row->since, 'j M Y') }}</time></span>@if ($isOpen)<span class="k-note">{{ translate('days') }}: <b class="k-num">{{ (int) $row->since->diffInDays(today()) }}</b></span>@endif
    </header>
    <dl class="k-settle__figures">
        <div><dt>{{ translate('expected') }}</dt><dd class="k-num" dir="ltr">{{ $written($row->expected) }}</dd></div>
        <div><dt>{{ translate('real') }}</dt><dd class="k-num" dir="ltr">{{ $written($row->real) }}</dd></div>
        <div class="is-apart"><dt>{{ translate('difference') }}</dt><dd class="k-num" dir="ltr">{{ $written($row->difference) }}</dd></div>
    </dl>
    <p class="k-settle__why">
        @if (($hasItem ?? true) && $row->item)<a href="{{ route('admin.payment-settlements.show', $row->item_id) }}">{{ $row->item->order_id ? translate('order') . ' ' . $row->item->order_id : translate('the_payment') }}</a>@endif
        @if ($row->account)<span><bdi>{{ $row->account->label }}</bdi></span>@endif
        @if ($row->statement_key)<span>{{ translate('statement_of_the_gateway') }}: <a href="{{ route('admin.payment-settlements.index', ['search' => $row->statement_key]) }}"><bdi class="k-num" dir="ltr">{{ $row->statement_key }}</bdi></a></span>@endif
        @if ($row->responsible)<span>{{ translate('looked_after_by') }}: <bdi>{{ $row->responsible->name }}</bdi></span>@endif
    </p>
    @if (!$row->reason && $row->note)<p class="k-settle__said"><bdi>{{ $row->note }}</bdi></p>@endif
    @if ($row->reason)
        <p class="k-settle__said"><b>{{ $row->reason->inWords() }}</b> <bdi>{{ $row->note }}</bdi>
            @if ($row->proposer)<small>{{ translate('explained_by') }} <bdi>{{ $row->proposer->name }}</bdi></small>@endif @if ($row->approver)<small>{{ translate('agreed_to_by') }} <bdi>{{ $row->approver->name }}</bdi></small>@endif
        </p>
    @endif
    @if ($isOpen && $mayDecide && $row->state->needsAPerson() && $row->responsible_id !== auth('admin')->id())
        <form method="POST" action="{{ route('admin.payment-settlements.differences.follow', $row->id) }}">@csrf<button class="k-btn k-btn--ghost" type="submit">{{ translate('i_follow_this') }}</button></form>
    @endif
    @if ($isOpen && $mayDecide)
        @if ($row->state === DifferenceState::Explained && $row->proposed_by !== auth('admin')->id())
            <div class="k-settle__answers">
                <form method="POST" action="{{ route('admin.payment-settlements.differences.agree', $row->id) }}">@csrf<button class="k-btn k-btn--primary" type="submit">{{ translate('agree_to_it') }}</button></form>
                <form method="POST" action="{{ route('admin.payment-settlements.differences.doubt', $row->id) }}">@csrf<button class="k-btn k-btn--secondary" type="submit">{{ translate('it_is_not_so') }}</button></form>
            </div>
        @elseif ($row->state === DifferenceState::Explained)
            <p class="k-note">{{ translate('another_person_has_to_agree_to_it') }}</p>
        @elseif ($row->state->needsAPerson())
            <details class="k-settle__explain">
                <summary>{{ translate('say_why') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                <form class="k-fields" method="POST" action="{{ route('admin.payment-settlements.differences.explain', $row->id) }}">
                    @csrf
                    <x-k.field :label="translate('reason')" for="k-why-{{ $row->id }}" required>
                        <select class="form-select" id="k-why-{{ $row->id }}" name="reason" required>
                            <option value="">{{ translate('choose') }}</option>
                            @foreach (DifferenceReason::cases() as $reason)<option value="{{ $reason->value }}">{{ $reason->inWords() }}</option>@endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('note')" for="k-why-note-{{ $row->id }}" :hint="translate('the_evidence_and_where_it_lies')" required>
                        <input class="form-control" type="text" id="k-why-note-{{ $row->id }}" name="note" maxlength="500" required>
                    </x-k.field>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </form>
            </details>
        @endif
    @endif
</li>
