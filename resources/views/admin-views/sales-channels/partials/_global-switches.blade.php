{{-- The line from this house to every channel, with the two switches of the server in it, read-only: they are set on the server, not here. What stands behind
     an open switch is dark. Expects $globalEnabled and $externalWritesEnabled; optional $managedDispatchEnabled, and $costsEnabled with $costsScheduleEnabled. --}}
<section class="k-mains" aria-label="{{ translate('server_switches') }}">
    <ol class="k-cable">
        <li class="k-cable__from"><span aria-hidden="true"><x-k.icon name="arch" :size="30" /></span><b>{{ translate('our_shop') }}</b></li>
        <li @class(['k-cable__switch', 'is-on' => $globalEnabled, 'is-live' => $globalEnabled])>
            <i aria-hidden="true"></i>
            <b>{{ translate('channel_integrations') }} <button type="button" class="k-help" data-k-tip="SALES_CHANNELS_ENABLED" aria-label="{{ translate('channel_integrations') }}: SALES_CHANNELS_ENABLED">?</button></b>
            <em>{{ $globalEnabled ? translate('switched_on') : translate('switched_off') }}</em>
            <small>{{ $globalEnabled ? translate('channel_integrations_on_help') : translate('channel_integrations_off_help') }}</small>
        </li>
        <li @class(['k-cable__switch', 'is-on' => $externalWritesEnabled, 'is-live' => $globalEnabled && $externalWritesEnabled])>
            <i aria-hidden="true"></i>
            <b>{{ translate('external_writes') }} <button type="button" class="k-help" data-k-tip="SALES_CHANNELS_EXTERNAL_WRITES_ENABLED" aria-label="{{ translate('external_writes') }}: SALES_CHANNELS_EXTERNAL_WRITES_ENABLED">?</button></b>
            <em>{{ $externalWritesEnabled ? translate('switched_on') : translate('switched_off') }}</em>
            <small>{{ $externalWritesEnabled ? translate('external_writes_on_help') : translate('external_writes_off_help') }}</small>
        </li>
        <li @class(['k-cable__to', 'is-live' => $globalEnabled && $externalWritesEnabled])><span aria-hidden="true"><x-k.icon name="store" :size="26" /></span><b>{{ translate('Sales_Channels') }}</b></li>
    </ol>
    <details class="k-mains__more">
        <summary>{{ translate('other_switches_of_the_server') }}</summary>
        <p>{{ translate('server_switches_help') }}</p>
        <ul>
            @isset($managedDispatchEnabled)
                <li><x-k.badge :tone="$managedDispatchEnabled ? 'warning' : 'neutral'">{{ $managedDispatchEnabled ? translate('switched_on') : translate('not_available') }}</x-k.badge>
                    <p><b>{{ translate('create_provider_shipments_for_channel_orders') }} <button type="button" class="k-help" data-k-tip="sales_channels.managed_dispatch_enabled" aria-label="{{ translate('create_provider_shipments_for_channel_orders') }}: sales_channels.managed_dispatch_enabled">?</button></b><span>{{ translate('managed_dispatch_not_available_help') }}</span></p></li>
            @endisset
            @isset($costsEnabled)
                <li><x-k.badge :tone="$costsEnabled ? 'success' : 'warning'">{{ $costsEnabled ? translate('switched_on') : translate('switched_off') }}</x-k.badge>
                    <p><b>{{ translate('operational_costs_calculation') }} <button type="button" class="k-help" data-k-tip="OPERATIONAL_COSTS_ENABLED" aria-label="{{ translate('operational_costs_calculation') }}: OPERATIONAL_COSTS_ENABLED">?</button></b><span>{{ $costsEnabled ? translate('operational_costs_calculation_on_help') : translate('operational_costs_calculation_off_help') }}</span></p></li>
                <li><x-k.badge :tone="$costsScheduleEnabled && $costsEnabled ? 'success' : 'neutral'">{{ $costsScheduleEnabled ? translate('switched_on') : translate('switched_off') }}</x-k.badge>
                    <p><b>{{ translate('operational_costs_schedule') }} <button type="button" class="k-help" data-k-tip="OPERATIONAL_COSTS_SCHEDULE_ENABLED" aria-label="{{ translate('operational_costs_schedule') }}: OPERATIONAL_COSTS_SCHEDULE_ENABLED">?</button></b><span>{{ match (true) {
                        ! $costsEnabled => translate('operational_costs_schedule_needs_the_module_help'),
                        $costsScheduleEnabled => translate('operational_costs_schedule_on_help'),
                        default => translate('operational_costs_schedule_off_help'),
                    } }}</span></p></li>
            @endisset
        </ul>
    </details>
</section>
