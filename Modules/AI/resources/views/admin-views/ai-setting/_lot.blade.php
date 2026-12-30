{{-- How often one account may use one kind of writing: a glass that fills with what the busiest account has used, and the number that is its rim. --}}
@php
    $most = (int) ($used['most'] ?? 0);
    $level = $limit > 0 ? min(100, round($most / $limit * 100)) : 0;
@endphp
<section @class(['k-lot', 'is-shut' => $limit === 0]) aria-labelledby="k-lot-{{ $field }}">
    <div class="k-lot__glass" style="--level: {{ $level }}%" aria-hidden="true"><i></i><x-k.icon :name="$icon" :size="34" /></div>
    <div class="k-lot__said">
        <h3 id="k-lot-{{ $field }}">{{ $name }}</h3>
        <label for="{{ $field }}">{{ $label }}</label>
        <div class="k-lot__number">
            {{ $slot }}
            <span>{{ $times }}</span>
        </div>
        <p>{{ $hint }}</p>
        @if ($limit === 0)<p class="is-bad">{{ translate('it_is_closed_for_everybody') }}</p>@endif
        @if ($used)
            <dl>
                <div><dt>{{ translate('used_this_month_by_the_account_that_writes_most') }}</dt><dd class="k-num">{{ $most }}</dd></div>
                <div><dt>{{ translate('used_so_far_by_all_accounts') }}</dt><dd class="k-num">{{ (int) $used['all'] }}</dd></div>
            </dl>
        @endif
    </div>
</section>
