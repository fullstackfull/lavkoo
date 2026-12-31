{{-- One rule as a sentence: what it takes, of what, between which bounds and until when. $isTaken: the sale that was tried fell to it. $isProved: a change of it asks for a password or a second person, and the fields wait until they are wanted. --}}
<li class="k-rung {{ $isTaken ? 'is-taken' : '' }}">
    <span class="k-rung__place k-num" title="{{ translate('priority') }}"><small class="visually-hidden">{{ translate('priority') }}: </small>{{ $rule->priority }}</span>
    <div class="k-rung__said">
        <p class="k-rung__rate">
            @if ($rule->rate_type === 'fixed')
                <b class="k-num">{{ amountWithoutCode(amount: $rule->fixed_amount) }}</b> <span>{{ translate('on_every_sale') }}</span>
            @elseif ($rule->rate_type === 'percentage_plus_fixed')
                <b class="k-num">{{ percentInFigures(figure: $rule->percentage) }} + {{ amountWithoutCode(amount: $rule->fixed_amount) }}</b> <span>{{ translate('of_every_sale') }}</span>
            @else
                <b class="k-num">{{ percentInFigures(figure: $rule->percentage) }}</b> <span>{{ translate('of_every_sale') }}</span>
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
        @if ($isProved)
            <details class="mt-2">
                <summary class="k-btn k-btn--secondary k-btn--sm">{{ translate('edit') }}</summary>
                @include('admin-views.marketplace.partials._what-is-done-with-a-rule')
            </details>
        @endif
    </div>
    @if (!$isProved)
        @include('admin-views.marketplace.partials._what-is-done-with-a-rule')
    @endif
</li>
