{{-- One rule as a sentence: what it takes, of what, between which bounds and until when. $isTaken: the sale that was tried fell to it. $isProved: a change of it asks for a password or a second person, and the fields wait until they are wanted. --}}
<li class="k-rung {{ $isTaken ? 'is-taken' : '' }}">
    <span class="k-rung__place k-num" title="{{ translate('priority') }}"><small class="visually-hidden">{{ translate('priority') }}: </small>{{ $rule->priority }}</span>
    <div class="k-rung__said">
        <p class="k-rung__rate">
            @if ($rule->rate_type === 'fixed')
                <b class="k-num">{{ amountWithoutCode(amount: $rule->fixed_amount) }}</b> <span>{{ translate('on_every_sale') }}</span>
            @elseif ($rule->rate_type === 'percentage_plus_fixed')
                <b class="k-num">{{ $rule->percentage }}% + {{ amountWithoutCode(amount: $rule->fixed_amount) }}</b> <span>{{ translate('of_every_sale') }}</span>
            @else
                <b class="k-num">{{ $rule->percentage }}%</b> <span>{{ translate('of_every_sale') }}</span>
            @endif
            @if ($rule->scope_type === 'global')
                <span>{{ translate('in_every_shop') }}</span>
            @else
                <span>{{ translate($rule->scope_type) }}</span> <strong><bdi>{{ $names[$rule->id] ?? '' }}</bdi></strong> <small class="k-num">#{{ $rule->scope_id }}</small>
            @endif
        </p>
        <p class="k-rung__more">
            @if ($rule->label)<span><bdi>{{ $rule->label }}</bdi></span>@endif
            @if ((float) $rule->min_amount > 0)<span>{{ translate('never_less_than') }} <b class="k-num">{{ amountWithoutCode(amount: $rule->min_amount) }}</b></span>@endif
            @if ((float) $rule->max_amount > 0)<span>{{ translate('never_more_than') }} <b class="k-num">{{ amountWithoutCode(amount: $rule->max_amount) }}</b></span>@endif
            @if ($rule->starts_at?->isFuture())<span>{{ translate('it_begins_on') }} {{ dateForItsReaders($rule->starts_at, 'j M Y') }}</span>@endif
            @if ($rule->ends_at)<span>{{ $rule->ends_at->isPast() ? translate('it_ended_on') : translate('it_counts_until') }} {{ dateForItsReaders($rule->ends_at, 'j M Y') }}</span>@endif
        </p>
        @if ($isTaken)
            <p class="k-rung__taken"><x-k.icon name="check" :size="16" />{{ translate('this_rule_took_it') }}</p>
        @endif
    </div>
    @if ($isProved)<details><summary class="k-btn k-btn--secondary k-btn--sm">{{ translate('edit') }}</summary>@endif
    <div class="k-rung__tools">
        <form action="{{ route('admin.marketplace.commission-rules.toggle', $rule->id) }}" method="post">
            @csrf
            <input type="hidden" name="is_active" value="{{ $rule->is_active ? 0 : 1 }}">
            <x-k.step-up :id="'rule-switch-' . $rule->id" action="commission_rate" />
            <button class="k-btn k-btn--secondary k-btn--sm">{{ $rule->is_active ? translate('disable') : translate('enable') }}</button>
        </form>
        <form action="{{ route('admin.marketplace.commission-rules.destroy', $rule->id) }}" method="post">
            @csrf @method('DELETE')
            <x-k.step-up :id="'rule-delete-' . $rule->id" action="commission_rate" />
            <button class="k-btn k-btn--ghost k-btn--sm" data-k-sure="{{ translate('press_again_to_delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
        </form>
    </div>
    @if ($isProved)</details>@endif
</li>
