@php
    use Illuminate\Support\Carbon;

    $isTimed = $businessSetting['maintenance_mode'] && $maintenanceStartDate && $maintenanceEndDate && ($selectedMaintenanceDuration['maintenance_duration'] ?? '') != 'until_change';
    $passed = $isTimed ? max(0, min(1, ($maintenanceStartDate->diffInSeconds(Carbon::now(), false)) / max(1, $maintenanceStartDate->diffInSeconds($maintenanceEndDate)))) : 0;
@endphp
<section class="k-pane k-night k-door {{ $businessSetting['maintenance_mode'] ? 'is-closed' : '' }}">
    <i class="k-door__light" aria-hidden="true"></i>
    <x-k.scene name="door_open" :height="118" :driven-by="$businessSetting['maintenance_mode'] ? 0 : null" class="k-door__scene" />
    <div class="k-door__said">
        @if ($businessSetting['maintenance_mode'])
            <h2 class="k-door__title">{{ translate('the_shop_is_closed_for_maintenance') }}</h2>
            @if ($isTimed)
                <div class="k-door__time" style="--k-passed: {{ round($passed * 100, 1) }}">
                    <time datetime="{{ $maintenanceStartDate->toIso8601String() }}">{{ dateForItsReaders($maintenanceStartDate, 'j M، g:i A') }}</time>
                    <i class="k-door__bar" aria-hidden="true"></i>
                    <time datetime="{{ $maintenanceEndDate->toIso8601String() }}">{{ dateForItsReaders($maintenanceEndDate, 'j M، g:i A') }}</time>
                </div>
            @else
                <p class="k-door__more">{{ translate('until_you_open_it_again') }}</p>
            @endif
        @else
            <h2 class="k-door__title">{{ translate('the_shop_is_open_for_customers') }}</h2>
            <p class="k-door__more">{{ translate('turn_on_the_maintenance_mode_will_temporarily_deactivate_your_selected_systems_as_of_your_chosen_date_and_time.') }}</p>
        @endif

        @if ($businessSetting['maintenance_mode'] && count($maintenanceSystemSetup) > 0)
            @php
                $businessMode = getWebConfig(name: 'business_mode');
                $systemsOfThisShop = ['user_app', 'user_website', 'deliveryman_app', ...($businessMode == 'multi' ? ['vendor_app', 'vendor_panel'] : [])];
                $closedSystems = array_filter($systemsOfThisShop, fn (string $system): bool => !empty($maintenanceSystemSetup[$system]));
            @endphp
            <ul class="k-door__systems" aria-label="{{ translate('maintenance_mode_is_activated_for_the_selected_systems') }}">
                @if (count($closedSystems) === count($systemsOfThisShop))
                    <li>{{ translate('All_Systems') }}</li>
                @else
                    @foreach ($closedSystems as $system)
                        <li>{{ translate($system) }}</li>
                    @endforeach
                @endif
            </ul>
        @endif
    </div>
    <div class="k-door__key">
        @if ($businessSetting['maintenance_mode'])
            <a class="k-round k-round--lamp maintenance-mode-show" href="#" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}"><x-k.icon name="edit" /></a>
        @endif
        <label class="k-door__switch" for="maintenanceModeSwitch">
            <span>{{ translate('Maintenance_Mode') }}</span>
            <span class="switcher">
                @if(!$businessSetting['maintenance_mode'])
                    <input type="checkbox" id="maintenanceModeSwitch" data-status="off" class="switcher_input maintenance-mode-show"
                           data-warning="{{ asked(translate('do_you_want_to_turn_off_the_maintenance_mode')) }}"
                           data-route="{{ route('admin.business-settings.maintenance-mode') }}">
                @else
                    <input type="checkbox" id="maintenanceModeSwitch" data-status="on" class="switcher_input"
                           data-warning="{{ asked(translate('do_you_want_to_turn_off_the_maintenance_mode')) }}"
                           data-route="{{ route('admin.business-settings.maintenance-mode') }}" checked>
                @endif
                <span class="switcher_control"></span>
            </span>
        </label>
    </div>
</section>
