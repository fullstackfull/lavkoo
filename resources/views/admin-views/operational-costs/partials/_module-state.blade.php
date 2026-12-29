{{-- The state of the cost module's own switches, in one line at the top of every cost screen: with the master switch off nothing is calculated by itself; with only the schedule off the scheduled runs are absent. --}}
@use('App\Services\OperationalCosts\Support\OperationalCostsSwitch')
@if (! OperationalCostsSwitch::enabled())
    <details class="k-cost-switch is-off" role="note" data-cost-module-state="off">
        <summary><x-k.icon name="power" :size="16" /><span>{{ translate('operational_costs_are_switched_off_banner') }}</span><x-k.icon name="chevron-down" :size="15" /></summary>
        <p>{{ translate('operational_costs_are_switched_off_help') }} <span>{{ translate('in_the_file_of_the_server') }}: <code>OPERATIONAL_COSTS_ENABLED</code></span></p>
    </details>
@elseif (! OperationalCostsSwitch::scheduled())
    <details class="k-cost-switch" role="note" data-cost-module-state="schedule-off">
        <summary><x-k.icon name="clock" :size="16" /><span>{{ translate('operational_costs_schedule_is_switched_off_banner') }}</span><x-k.icon name="chevron-down" :size="15" /></summary>
        <p>{{ translate('operational_costs_schedule_is_switched_off_help') }} <span>{{ translate('in_the_file_of_the_server') }}: <code>OPERATIONAL_COSTS_SCHEDULE_ENABLED</code></span></p>
    </details>
@endif
