{{--
    The rules of the monitoring: a ruler for every measurement with the mark it warns from and the mark it calls danger, how long everything is
    kept, and what the electricity costs. What the server decides itself stands in the folds, to be read and not to be changed.
    A field shows what is in force; an emptied field goes back to what the shop shipped with.
--}}
@php
    use App\Models\Currency;
    use App\Services\Monitoring\Ingest\AppFaultRecorder;
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\RulesInWords;

    $groups = collect($panel['groups'] ?? [])->keyBy('key');
    $rows = $groups->flatMap(fn (array $group) => $group['rows']);
    $limits = collect($groups['thresholds']['rows'] ?? [])->where('editable', true);
    $pairs = $limits->filter(fn (array $row) => RulesInWords::pairOf(path: $row['key']) !== null)->groupBy(fn (array $row) => RulesInWords::pairOf(path: $row['key'])['measured'])->map(fn ($pair) => $pair->keyBy(fn (array $row) => RulesInWords::pairOf(path: $row['key'])['limit']))->filter(fn ($pair) => $pair->has(['warning', 'critical']));
    $paired = $pairs->flatten(1)->pluck('key')->all();
    $kept = collect($groups['retention']['rows'] ?? [])->where('editable', true);
    $power = $rows->whereIn('key', ['energy.estimated_mode', 'energy.price_per_kwh', 'energy.currency', 'energy.estimate_idle_watts', 'energy.estimate_max_watts'])->keyBy('key');
    $appFaults = $rows->firstWhere('key', AppFaultRecorder::SWITCH);
    $others = $rows->where('editable', true)->whereNotIn('key', [...$paired, ...$kept->pluck('key'), ...$power->keys(), AppFaultRecorder::SWITCH]);
    $unit = fn (?string $unit): ?string => match ($unit) { 'days' => translate('days'), 'hours' => translate('hours'), 'minutes' => translate('minutes'), 'seconds' => translate('seconds'), 'ms' => translate('milliseconds'), 'W' => translate('watts'), default => $unit };
    $counts = fn (?string $unit): ?string => ['days' => 'day', 'hours' => 'hour', 'minutes' => 'minute', 'seconds' => 'second'][$unit] ?? null;
    $plain = fn (mixed $value): string => is_numeric($value) ? (string) (float) $value : (string) $value;
    $top = fn (array $critical): float => $critical['unit'] === '%' && $critical['value'] > 40 ? 100 : max(1, (float) $critical['value'] * 1.4);
    $changed = fn (array $row): ?string => match ($row['source']) {
        'database' => strtr(translate($row['shipped'] === null ? 'changed_here_:date' : 'changed_here_:date_it_shipped_with_:shipped'), [':date' => $row['changed_at'] ? dateForItsReaders(date: $row['changed_at'], format: 'j M') : '', ':shipped' => trim((is_bool($row['shipped']) ? translate($row['shipped'] ? 'yes' : 'no') : $plain($row['shipped'])) . ' ' . mb_strtolower((string) $unit($row['unit'])))]),
        'env' => translate('it_comes_from_the_file_of_the_server_until_it_is_changed_here'),
        default => null,
    };
    $reads = fn (array $row): string => match (true) {
        $row['secret'] => translate($row['configured'] ? 'it_is_kept_and_not_shown' : 'not_set'), $row['state'] !== 'ok' => translate('not_set'), is_bool($row['value']) => translate($row['value'] ? 'yes' : 'no'),
        is_array($row['value']) => $row['value'] === [] ? translate('none') : implode(translate('list_comma'), $row['value']), $row['unit'] === 'seconds' => InWords::lasting(seconds: (int) $row['value']), $row['unit'] === 'ms' => InWords::took(milliseconds: (float) $row['value']),
        $row['key'] === 'tracing.sample_rate' => InWords::share(percent: $row['value'] * 100), default => $plain($row['value']),
    };
    $self = $panel['self'] ?? null;
    $weight = $self['storage'] ?? null;
    $overrides = $panel['overrides'];
    $longest = max(2, (int) $kept->max('value'));
    $codes = Currency::where('status', 1)->pluck('code')->push($power['energy.currency']['value'] ?? null)->filter()->unique();
@endphp
<x-k.area name="machine-watch" script />

@if ($panel['failures'] !== [] || $overrides['state'] !== 'ok')
    <ul class="k-warns">
        @foreach ($panel['failures'] as $failure)<li data-loud="warning"><b>{{ translate('a_part_of_these_rules_could_not_be_read') }}</b><x-mon.server-says :note="$failure['message']" :source="$failure['part']" /></li>@endforeach
        @if ($overrides['state'] !== 'ok')<li data-loud="warning"><b>{{ translate('what_was_changed_here_could_not_be_read') }}</b><span>{{ translate('the_rules_below_are_the_ones_the_shop_shipped_with') }}</span><x-mon.server-says :note="$overrides['message']" remedy="php artisan migrate" /></li>@endif
    </ul>
@endif

<form action="{{ route('admin.monitoring.actions.settings') }}" method="post" class="k-rules">
    @csrf
    <section aria-labelledby="k-rules-title">
        <header>
            <h2 id="k-rules-title">{{ translate('from_where_on_is_it_trouble') }}</h2>
            <p>{{ translate('every_ruler_is_a_measurement_green_is_well_sand_warns_rose_is_danger') }}</p>
        </header>
        <ol class="k-rulers">
            @foreach ($pairs as $measured => $pair)
                @php $scale = $top($pair['critical']); @endphp
                <li data-k-ruler="{{ $scale }}" style="--k-warns: {{ round($pair['warning']['value'] / $scale * 100, 1) }}%; --k-fails: {{ round(min(100, $pair['critical']['value'] / $scale * 100), 1) }}%">
                    <b>{{ translate('limit_' . $measured) }}</b>
                    <i aria-hidden="true"></i>
                    <div>
                        @foreach (['warning' => 'warns_from', 'critical' => 'in_danger_from'] as $limit => $said)
                            @php $row = $pair[$limit]; @endphp
                            <x-k.field :label="translate($said)" for="k-rule-{{ $measured }}-{{ $limit }}" :hint="$changed($row)">
                                <span class="k-unit"><input type="number" step="any" class="k-input" id="k-rule-{{ $measured }}-{{ $limit }}" name="settings[{{ $row['key'] }}]" value="{{ $plain($row['value']) }}" min="{{ $row['bounds']['min'] }}" max="{{ $row['bounds']['max'] }}" placeholder="{{ $plain($row['shipped']) }}" data-k-name="{{ RulesInWords::of(path: $row['key']) }}" data-k-mark="{{ $limit }}">@if ($word = $counts($row['unit']))<x-k.counted :of="$word" :field="'settings[' . $row['key'] . ']'" :count="$row['value']" class="k-unit__of" />@else<span class="k-unit__of">{{ $unit($row['unit']) }}</span>@endif</span>
                            </x-k.field>
                        @endforeach
                    </div>
                    <p hidden role="status">{{ translate('the_warning_has_to_come_before_the_danger') }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    @if ($others->isNotEmpty())
        <section aria-labelledby="k-rules-others">
            <h2 class="k-title" id="k-rules-others">{{ translate('and_it_warns_when') }}</h2>
            <div class="k-rules__lines k-rules__lines--abreast">
                @foreach ($others as $row)
                    <x-k.field :label="RulesInWords::of(path: $row['key'])" for="k-rule-{{ $loop->index }}" :hint="$changed($row)">
                        <span class="k-unit"><input type="number" step="any" class="k-input" id="k-rule-{{ $loop->index }}" name="settings[{{ $row['key'] }}]" value="{{ $plain($row['value']) }}" min="{{ $row['bounds']['min'] }}" max="{{ $row['bounds']['max'] }}" placeholder="{{ $plain($row['shipped']) }}">@if ($word = $counts($row['unit']))<x-k.counted :of="$word" :field="'settings[' . $row['key'] . ']'" :count="$row['value']" class="k-unit__of" />@else<span class="k-unit__of">{{ $unit($row['unit']) }}</span>@endif</span>
                    </x-k.field>
                @endforeach
            </div>
        </section>
    @endif

    <section aria-labelledby="k-rules-kept">
        <h2 class="k-title" id="k-rules-kept">{{ translate('how_long_it_remembers') }}</h2>
        <p class="k-mr-lead">{{ ($weight['state'] ?? null) === 'ok' ? strtr(translate('all_that_is_kept_weighs_:weight_the_longer_it_remembers_the_heavier_it_grows'), [':weight' => InWords::weighs(bytes: (int) ($weight['total_mb'] * 1048576))]) : translate('the_longer_it_remembers_the_heavier_it_grows') }}</p>
        <ol class="k-memory">
            @foreach ($kept as $row)
                <li style="--k-filled: {{ round(max(3, log(max(1, $row['value']) + 1) / log($longest + 1) * 100), 1) }}%">
                    <x-k.field :label="RulesInWords::of(path: $row['key'])" for="k-kept-{{ $loop->index }}" :hint="$changed($row)">
                        <span class="k-unit"><input type="number" step="1" class="k-input" id="k-kept-{{ $loop->index }}" name="settings[{{ $row['key'] }}]" value="{{ $plain($row['value']) }}" min="{{ $row['bounds']['min'] }}" max="{{ $row['bounds']['max'] }}" placeholder="{{ $plain($row['shipped']) }}">@if ($word = $counts($row['unit']))<x-k.counted :of="$word" :field="'settings[' . $row['key'] . ']'" :count="$row['value']" class="k-unit__of" />@else<span class="k-unit__of">{{ $unit($row['unit']) }}</span>@endif</span>
                    </x-k.field>
                </li>
            @endforeach
        </ol>
    </section>

    @if ($appFaults !== null)
        <section aria-labelledby="k-rules-app">
            <h2 class="k-title" id="k-rules-app">{{ translate('the_app_of_the_customers') }}</h2>
            <div class="k-rules__lines">
                <x-k.field class="is-whole" :hint="$changed($appFaults) ?? translate('only_the_place_in_the_code_is_sent_never_words_names_or_the_phone_and_only_for_a_customer_who_agreed_to_being_measured')">
                    <input type="hidden" name="settings[{{ AppFaultRecorder::SWITCH }}]" value="0">
                    <label class="k-rules__switch"><input type="checkbox" role="switch" class="k-switch" name="settings[{{ AppFaultRecorder::SWITCH }}]" value="1" data-k-name="{{ RulesInWords::of(path: AppFaultRecorder::SWITCH) }}" @checked(filter_var($appFaults['value'], FILTER_VALIDATE_BOOLEAN))><span>{{ RulesInWords::of(path: AppFaultRecorder::SWITCH) }}</span></label>
                </x-k.field>
            </div>
        </section>
    @endif

    @if ($power->isNotEmpty())
        <section aria-labelledby="k-rules-power">
            <h2 class="k-title" id="k-rules-power">{{ translate('the_electricity_of_the_machine') }}</h2>
            <div class="k-rules__lines">
                <x-k.field class="is-whole" :hint="$changed($power['energy.estimated_mode']) ?? translate('a_guess_is_always_marked_as_a_guess')">
                    <input type="hidden" name="settings[energy.estimated_mode]" value="0">
                    <label class="k-rules__switch"><input type="checkbox" role="switch" class="k-switch" name="settings[energy.estimated_mode]" value="1" data-k-name="{{ RulesInWords::of(path: 'energy.estimated_mode') }}" @checked(filter_var($power['energy.estimated_mode']['value'], FILTER_VALIDATE_BOOLEAN))><span>{{ RulesInWords::of(path: 'energy.estimated_mode') }}</span></label>
                </x-k.field>
                @foreach (['energy.price_per_kwh', 'energy.estimate_idle_watts', 'energy.estimate_max_watts'] as $key)
                    @php $row = $power[$key]; @endphp
                    <x-k.field :label="RulesInWords::of(path: $key)" for="k-power-{{ $loop->index }}" :hint="$changed($row)">
                        <span class="k-unit"><input type="number" step="any" class="k-input" id="k-power-{{ $loop->index }}" name="settings[{{ $key }}]" value="{{ $row['value'] === null ? '' : $plain($row['value']) }}" min="{{ $row['bounds']['min'] }}" max="{{ $row['bounds']['max'] }}" placeholder="{{ $row['shipped'] === null ? '' : $plain($row['shipped']) }}">@if ($word = $counts($row['unit']))<x-k.counted :of="$word" :field="'settings[' . $row['key'] . ']'" :count="$row['value']" class="k-unit__of" />@else<span class="k-unit__of">{{ $unit($row['unit']) }}</span>@endif</span>
                    </x-k.field>
                    @if ($loop->first)
                        <x-k.field :label="RulesInWords::of(path: 'energy.currency')" for="k-power-currency" :hint="$changed($power['energy.currency'])">
                            <select class="k-select" id="k-power-currency" name="settings[energy.currency]"><option value="">{{ translate('not_set') }}</option>@foreach ($codes as $code)<option value="{{ $code }}" @selected($code === $power['energy.currency']['value'])>{{ $code }}</option>@endforeach</select>
                        </x-k.field>
                    @endif
                @endforeach
            </div>
        </section>
    @endif

    <x-k.save><button type="reset" class="btn btn-ghost-primary">{{ translate('undo') }}</button><button type="submit" class="btn btn-primary">{{ translate('save_settings') }}</button></x-k.save>
</form>

<div class="k-mr-folds">
    @foreach (['general' => 'how_it_measures', 'tracing' => 'what_is_followed_step_by_step', 'privacy' => 'what_is_never_written_down', 'integrations' => 'where_else_it_looks'] as $key => $title)
        @php $fixed = collect($groups[$key]['rows'] ?? []); @endphp
        @if ($fixed->isNotEmpty())
            <x-mon.fold :title="translate($title)" :said="translate('set_on_the_server')">
                <dl class="k-rules__fixed">
                    @foreach ($fixed as $row)<div><dt>{{ RulesInWords::of(path: $row['key']) }}</dt><dd><bdi>{{ $reads($row) }}</bdi><x-mon.server-says :note="ucfirst(str_replace('_', ' ', $row['what'])) . '. ' . $row['note']" :remedy="$row['remedy']" :source="'monitoring.' . $row['key'] . ', ' . $row['source_detail']" /></dd></div>@endforeach
                </dl>
            </x-mon.fold>
        @endif
    @endforeach
    <x-mon.fold :title="translate('what_the_monitoring_itself_weighs')" :said="($weight['state'] ?? null) === 'ok' ? InWords::weighs(bytes: (int) ($weight['total_mb'] * 1048576)) : null">
        @if (($weight['state'] ?? null) === 'ok' && $weight['tables'] !== [])
            @php $heaviest = max(0.01, (float) collect($weight['tables'])->max('mb')); @endphp
            <x-mon.table :columns="[translate('shelf_of_the_database'), translate('weight'), translate('lines_about')]" :rows="collect($weight['tables'])->map(fn (array $table) => [$table['table'], ['text' => InWords::weighs(bytes: (int) ($table['mb'] * 1048576)), 'share' => $table['mb'] / $heaviest * 100], InWords::figure(value: $table['rows'])])->all()" />
            <p class="k-mr-lead">{{ translate($weight['separate_database'] ? 'it_lives_in_a_database_of_its_own' : 'it_lives_in_the_database_of_the_shop') }}</p>
        @else
            <x-mon.missing :state="$weight['state'] ?? 'failed'" :title="translate('its_weight_could_not_be_read')" :note="$weight['note'] ?? null" :remedy="$weight['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    @if ($overrides['state'] === 'ok')
        <x-mon.fold :title="translate('what_is_written_down_here')" :said="$overrides['total']">
            <p class="k-mr-lead">{{ strtr(translate('rules_changed_in_this_shop_:count'), [':count' => InWords::figure(value: $overrides['applied'])]) }}</p>
            @if ($overrides['unmapped'] !== [])
                <x-mon.table :columns="[translate('notes_of_the_system_itself'), translate('value'), translate('changed')]" :rows="collect($overrides['unmapped'])->map(fn (array $row) => [$row['key'], $row['secret'] ? translate($row['configured'] ? 'it_is_kept_and_not_shown' : 'not_set') : (string) $row['value'], $row['changed_at'] ? dateForItsReaders(date: $row['changed_at'], format: 'j M, H:i') : '—'])->all()" />
            @endif
            @if ($overrides['truncated'] ?? false)<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
            <x-mon.server-says :note="$panel['environment']['note']" source="config/monitoring.php, monitoring_settings" />
        </x-mon.fold>
    @endif
</div>
