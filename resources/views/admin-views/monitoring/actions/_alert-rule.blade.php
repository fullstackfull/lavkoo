{{-- Hanging a bell or changing one: the sentence at the head of the window follows what is written under it. A key that exists already changes that rule. --}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use App\Services\Monitoring\Operations\MonitoringAlertRules;
@endphp
@if ($permissions->canEditSettings())
    <x-k.dialog id="k-rule" size="wide" :title="translate('when_should_it_ring')" data-k-new="{{ translate('hang_a_new_bell') }}" data-k-change="{{ translate('change_when_it_rings') }}">
        <form action="{{ route('admin.monitoring.actions.alert-rule', ['action' => 'save']) }}" method="post" data-k-bench>
            @csrf
            <div class="modal-body k-rule">
                <p class="k-rule__sentence"><svg viewBox="0 0 40 44" aria-hidden="true"><use href="#k-bell" /></svg><span>{{ translate('it_rings_when') }} <b data-k-rule-what></b> <b data-k-mirror="operator"></b> <b dir="ltr" class="k-num" data-k-mirror="critical_threshold" data-k-when="critical_threshold"></b><b dir="ltr" class="k-num" data-k-mirror="warning_threshold" data-k-when="!critical_threshold"></b> {{ lcfirst(translate('for_as_long_as')) }} <b class="k-num" data-k-mirror="for_seconds"></b> <x-k.counted of="second" field="for_seconds" :count="120" /></span></p>
                <div class="k-fields">
                    <x-k.field :label="translate('what_is_watched')" for="rule-metric" :hint="translate('the_name_of_the_measurement_choose_one_or_write_it')" required>
                        <input id="rule-metric" name="metric" class="form-control" maxlength="96" required dir="ltr" placeholder="http.error_rate" list="k-rule-metrics">
                        <datalist id="k-rule-metrics">@foreach (array_keys(AlarmsInWords::WATCHED) as $metric)<option value="{{ $metric }}">{{ lcfirst(AlarmsInWords::watched(metric: $metric)) }}</option>@endforeach</datalist>
                    </x-k.field>
                    <x-k.field :label="translate('only_for_one_part')" for="rule-label" :hint="translate('for_example_one_disk_empty_means_all_and_the_worst_counts')">
                        <input id="rule-label" name="label" class="form-control" maxlength="96" dir="ltr">
                    </x-k.field>
                    <x-k.field :label="translate('it_rings_when_the_reading')" for="rule-operator">
                        <select id="rule-operator" name="operator" class="form-control">
                            @foreach (MonitoringAlertRules::OPERATORS as $operator)
                                <option value="{{ $operator }}">{{ lcfirst(match ($operator) { '>' => translate('is_above'), '>=' => translate('is_this_or_more'), '<' => translate('is_below'), '<=' => translate('is_this_or_less'), default => translate('is_exactly') }) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('rings_loudly_at')" for="rule-critical" :hint="translate('at_least_one_of_the_two_limits_is_needed')">
                        <input id="rule-critical" name="critical_threshold" type="number" step="any" class="form-control">
                    </x-k.field>
                    <x-k.field :label="translate('rings_softly_at')" for="rule-warning">
                        <input id="rule-warning" name="warning_threshold" type="number" step="any" class="form-control">
                    </x-k.field>
                    <x-k.field :label="translate('goes_quiet_again_at')" for="rule-recovery" :hint="translate('empty_means_as_soon_as_it_is_back_within_the_limit')">
                        <input id="rule-recovery" name="recovery_threshold" type="number" step="any" class="form-control">
                    </x-k.field>
                    <x-k.field :label="translate('it_has_to_last')" for="rule-for">
                        <div class="k-unit"><input id="rule-for" name="for_seconds" type="number" min="0" max="86400" value="120" class="form-control"><x-k.counted class="k-unit__of" of="second" field="for_seconds" :count="120" /></div>
                    </x-k.field>
                    <x-k.field :label="translate('it_tells_it_again_after')" for="rule-cooldown">
                        <div class="k-unit"><input id="rule-cooldown" name="cooldown_seconds" type="number" min="0" max="86400" value="900" class="form-control"><x-k.counted class="k-unit__of" of="second" field="cooldown_seconds" :count="900" /></div>
                    </x-k.field>
                    <x-k.field :label="translate('the_letter_goes_to')" for="rule-channels" :hint="translate('empty_means_the_address_of_the_shop_several_are_parted_by_a_comma')">
                        <input id="rule-channels" name="notify_channels" class="form-control" maxlength="191" dir="ltr">
                    </x-k.field>
                    <x-k.field :label="translate('name')" for="rule-name" required>
                        <input id="rule-name" name="name" class="form-control" maxlength="191" dir="auto" required>
                    </x-k.field>
                    <x-k.field :label="translate('a_note_for_the_others')" for="rule-description">
                        <input id="rule-description" name="description" class="form-control" maxlength="191" dir="auto">
                    </x-k.field>
                    <x-k.field :label="translate('its_code')" for="rule-key" :hint="translate('letters_numbers_dots_and_dashes_the_code_of_a_bell_that_hangs_changes_that_bell')" required>
                        <input id="rule-key" name="key" class="form-control" maxlength="96" required dir="ltr" placeholder="cpu.usage" list="existing-rule-keys">
                        <datalist id="existing-rule-keys">@foreach ($rules['rows'] ?? [] as $rule)<option value="{{ $rule['key'] }}">{{ AlarmsInWords::name(name: $rule['name']) }}</option>@endforeach</datalist>
                    </x-k.field>
                </div>
                <div class="k-rule__switches">
                    <label class="k-rule__switch" for="rule-enabled"><span>{{ translate('it_may_ring') }}</span><span class="switcher"><input class="switcher_input" type="checkbox" id="rule-enabled" name="enabled" value="1" checked><span class="switcher_control"></span></span></label>
                    <label class="k-rule__switch" for="rule-email"><span>{{ translate('and_sends_a_letter') }}</span><span class="switcher"><input class="switcher_input" type="checkbox" id="rule-email" name="notify_email" value="1" checked><span class="switcher_control"></span></span></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button class="k-btn k-btn--primary">{{ translate('save_the_bell') }}</button>
            </div>
        </form>
    </x-k.dialog>
@endif
