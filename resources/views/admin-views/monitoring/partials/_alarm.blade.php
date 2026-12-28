{{--
    One alarm: its bell, when it rings as a sentence, and what was read last against its limits. Pressed: since when, how often, whom it tells,
    and what can be done with it. Expects: $rule (a row of AlertsPanel), $number, $canChange, $range.
--}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use App\Services\Monitoring\InWords;

    $metric = $rule['metric'];
    $isRinging = in_array($rule['state'], ['critical', 'warning'], true);
    $amount = fn ($value): ?string => AlarmsInWords::amount(metric: $metric, value: $value);
    $moment = fn (?string $at): ?string => $at === null ? null : dateForItsReaders(date: $at, format: 'j M, H:i');
    // The ruler ends a little behind the farthest of the reading and the limits; a reading far beyond it runs out of the ruler.
    $limits = array_filter(['is-warning' => $rule['warning_threshold'], 'is-critical' => $rule['critical_threshold']], fn ($limit) => $limit !== null);
    $end = max(array_map('floatval', $limits) ?: [1]) * 1.35;
    $end = str_ends_with($metric, '_pct') ? 100 : ($end > 0 ? $end : 1);
    $at = fn ($value): float => round(min(1, max(0, (float) $value / $end)) * 100, 1);
@endphp
<li class="k-alarm {{ $isRinging ? 'is-ringing' : '' }}" id="k-alarm-{{ $number }}" data-bell="{{ $rule['state'] }}">
    <details @if ($isRinging) open @endif>
        <summary>
            <svg class="k-alarm__bell" viewBox="0 0 40 44" aria-hidden="true"><use href="#k-bell" /></svg>
            <span class="k-alarm__said">
                <b dir="auto">{{ AlarmsInWords::name(name: $rule['name']) }}</b>
                <small>{{ AlarmsInWords::sentence(rule: $rule) }}</small>
            </span>
            <span class="k-alarm__read">
                @if ($rule['evaluated'] && $rule['last_value'] !== null)
                    <span class="k-alarm__ruler" aria-hidden="true"><i style="--k-share: {{ $at($rule['last_value']) }}%" @if ((float) $rule['last_value'] > $end) data-beyond @endif></i>@foreach ($limits as $kind => $limit)<u class="{{ $kind }}" style="--k-at: {{ $at($limit) }}%"></u>@endforeach</span>
                    <span><b>{{ $amount($rule['last_value']) }}</b></span>
                @elseif ($rule['metric_seen'] === false)
                    <small>{{ translate('its_measuring_does_not_arrive') }}</small>
                @else
                    <small>{{ translate('no_reading') }}</small>
                @endif
            </span>
            <span class="k-alarm__state">{{ match ($rule['state']) {
                'critical' => translate('it_rings_loudly'),
                'warning' => translate('it_rings_softly'),
                'pending' => translate('it_is_about_to_ring'),
                'ok' => translate('it_is_quiet'),
                'disabled' => translate('it_was_silenced'),
                'not_yet_created' => translate('it_does_not_hang_yet'),
                'unreadable' => translate('it_could_not_be_read'),
                default => translate('it_was_never_tried'),
            } }}</span>
            <x-k.icon name="chevron-down" :size="16" />
        </summary>
        <div class="k-alarm__more">
            @if ($rule['description'])<p class="k-alarm__about" dir="auto">{{ AlarmsInWords::about(description: $rule['description']) }}</p>@endif
            @if ($rule['state'] === 'disabled' && in_array($rule['stored_state'], ['warning', 'critical'], true))
                <p class="k-alarm__word">{{ translate('it_was_silenced_while_it_rang_so_nobody_knows_whether_it_is_over') }}</p>
            @endif
            <dl>
                @if ($isRinging && $rule['breached_since'])<div><dt>{{ translate('beyond_its_limit_since') }}</dt><dd>{{ $moment($rule['breached_since']) }}</dd></div>@endif
                @if ($rule['state'] === 'pending')<div><dt>{{ translate('beyond_its_limit_since') }}</dt><dd>{{ $rule['breached_for_seconds'] === null ? $moment($rule['breached_since']) : InWords::lasting(seconds: $rule['breached_for_seconds']) }}</dd></div>@endif
                @if ($isRinging && $rule['fired_at'])<div><dt>{{ translate('it_rang_at') }}</dt><dd>{{ $moment($rule['fired_at']) }}</dd></div>@endif
                @if (!$isRinging && $rule['recovered_at'])<div><dt>{{ translate('it_last_went_quiet') }}</dt><dd>{{ $moment($rule['recovered_at']) }}</dd></div>@endif
                @if ($rule['fire_count'] > 0)<div><dt>{{ translate('rang_so_far') }}</dt><dd>{{ InWords::counted(of: 'time', count: $rule['fire_count']) }}</dd></div>@endif
                @if ($rule['critical_threshold'] !== null && $rule['warning_threshold'] !== null)<div><dt>{{ translate('it_rings_softly_when_it') }}</dt><dd>{{ AlarmsInWords::beyond(metric: $metric, operator: $rule['operator'], limit: $rule['warning_threshold']) }}</dd></div>@endif
                @if ($rule['recovery_threshold'] !== null)<div><dt>{{ translate('it_goes_quiet_at') }}</dt><dd>{{ $amount($rule['recovery_threshold']) }}</dd></div>@endif
                <div><dt>{{ translate('it_tells_it_again_after') }}</dt><dd>{{ InWords::lasting(seconds: $rule['cooldown_seconds']) }}</dd></div>
                @if ($rule['exists'])<div><dt>{{ translate('whom_it_tells') }}</dt><dd>@if ($rule['notify_email'])@if ($rule['notify_channels'])<bdi>{{ $rule['notify_channels'] }}</bdi>@else{{ translate('the_address_of_the_shop') }}@endif @else{{ translate('nobody_it_only_stands_here') }}@endif</dd></div>@endif
                @if ($rule['checked_at'])<div><dt>{{ translate('last_looked_at') }}</dt><dd>{{ $moment($rule['checked_at']) }}</dd></div>@endif
            </dl>
            <div class="k-alarm__do">
                <a class="k-btn k-btn--{{ $isRinging ? 'primary' : 'secondary' }} k-btn--sm" href="{{ route('admin.monitoring.section', ['section' => $rule['section'], 'range' => $range]) }}">{{ translate('see_where_it_comes_from') }}</a>
                @if ($rule['incident_id'])<a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.monitoring.section', ['section' => 'incidents', 'range' => $range]) }}">{{ strtr(translate('incident_:number'), [':number' => $rule['incident_id']]) }}</a>@endif
                @if ($canChange && $rule['exists'])
                    <form action="{{ route('admin.monitoring.actions.alert-rule', ['action' => $rule['enabled'] ? 'silence' : 'enable']) }}" method="post">
                        @csrf
                        <input type="hidden" name="key" value="{{ $rule['key'] }}">
                        <button class="k-btn k-btn--ghost k-btn--sm"><x-k.icon :name="$rule['enabled'] ? 'bell-off' : 'bell'" :size="15" />{{ translate($rule['enabled'] ? 'silence_it' : 'let_it_ring_again') }}</button>
                    </form>
                    <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="modal" data-bs-target="#k-rule" data-k-rule="{{ json_encode(['key' => $rule['key'], 'name' => $rule['name'], 'metric' => $metric, 'label' => $rule['label'], 'operator' => $rule['operator'], 'warning_threshold' => $rule['warning_threshold'], 'critical_threshold' => $rule['critical_threshold'], 'recovery_threshold' => $rule['recovery_threshold'], 'for_seconds' => $rule['for_seconds'], 'cooldown_seconds' => $rule['cooldown_seconds'], 'notify_channels' => $rule['notify_channels'], 'description' => $rule['description'], 'enabled' => $rule['enabled'], 'notify_email' => $rule['notify_email']], JSON_UNESCAPED_UNICODE) }}"><x-k.icon name="edit" :size="15" />{{ translate('change_when_it_rings') }}</button>
                    <details class="k-mr-sure">
                        <summary class="k-btn k-btn--ghost k-btn--sm"><x-k.icon name="trash" :size="15" />{{ translate('take_the_bell_down') }}</summary>
                        <form action="{{ route('admin.monitoring.actions.alert-rule', ['action' => 'delete']) }}" method="post">
                            @csrf
                            <input type="hidden" name="key" value="{{ $rule['key'] }}">
                            <p>{{ translate('nobody_watches_this_any_more_afterwards') }}</p>
                            <button class="k-btn k-btn--danger k-btn--sm">{{ translate('Yes_Delete') }}</button>
                        </form>
                    </details>
                @endif
            </div>
            <x-mon.server-says :source="collect([$rule['key'], $metric . ($rule['label'] === '' ? '' : '@' . $rule['label'])])->unique()->implode(' ')" />
        </div>
    </details>
</li>
