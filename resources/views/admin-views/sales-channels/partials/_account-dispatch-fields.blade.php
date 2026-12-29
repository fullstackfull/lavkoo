{{-- Who creates this account's shipments and how a dispatch starts. Expects $setting (the account fields' reader), $labels and $shipmentCreationOptions. --}}
<x-k.field :label="translate('shipment_creation_setting')" for="shipment-creation" :hint="translate('shipment_creation_setting_help')">
    <select class="form-select" id="shipment-creation" name="settings[shipment_creation]">
        @foreach ($shipmentCreationOptions as $option)
            <option value="{{ $option }}" @selected($setting('shipment_creation', 'unset') === $option)>{{ $labels->shipmentCreation($option) }}</option>
        @endforeach
    </select>
</x-k.field>
<x-k.field :label="translate('dispatch_mode_setting')" for="dispatch-mode" :hint="translate('dispatch_mode_setting_help')">
    <select class="form-select" id="dispatch-mode" name="settings[dispatch_mode]">
        @foreach (['manual', 'auto'] as $option)
            <option value="{{ $option }}" @selected($setting('dispatch_mode', 'manual') === $option)>{{ $labels->dispatchMode($option) }}</option>
        @endforeach
    </select>
</x-k.field>
