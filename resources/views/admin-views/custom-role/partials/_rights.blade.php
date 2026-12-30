{{-- What a role may do: the fourteen doors, and what is asked for beside them. Expects `held`: the keys the role has now. --}}
@php
    use App\Services\Staff\DoorsOfTheRoles;

    $doors = DoorsOfTheRoles::doors();
@endphp
<x-k.part :title="translate('which_doors_does_it_open')" :lead="translate('behind_a_door_everything_can_be_seen_and_changed')">
    <x-slot:beside>
        <label class="k-passages__all" for="select-all-module"><input type="checkbox" id="select-all-module" data-k-name="{{ translate('all_doors_and_rights') }}" class="form-check-input checkbox--input"> {{ translate('all_doors_and_rights') }}</label>
    </x-slot:beside>
    <div class="k-passages">
        @foreach ($employeeRolePermission as $employeeRoleKey => $employeeRole)
            <label class="k-passage" for="{{ $employeeRoleKey }}-permission">
                <input type="checkbox" name="modules[]" value="{{ $employeeRoleKey }}" class="form-check-input checkbox--input module-permission" id="{{ $employeeRoleKey }}-permission" data-k-name="{{ $doors[$employeeRoleKey]['name'] ?? translate($employeeRole) }}" @checked(in_array($employeeRoleKey, $held, true))>
                <span class="k-archway" aria-hidden="true"><x-k.icon :name="$doors[$employeeRoleKey]['icon'] ?? 'grid'" :size="20" /><i></i></span>
                <span class="k-passage__said"><b>{{ $doors[$employeeRoleKey]['name'] ?? translate($employeeRole) }}</b><small>{{ $doors[$employeeRoleKey]['what'] ?? '' }}</small></span>
            </label>
        @endforeach
    </div>
</x-k.part>

<x-k.part :title="translate('what_is_asked_for_by_name')" :lead="translate('these_are_given_one_by_one_because_they_weigh_more')">
    <div class="k-byname">
        @foreach (DoorsOfTheRoles::behindTheDoors() as $key => $room)
            <fieldset class="k-byname__room" data-k-room="{{ $room['door'] }}" @if (!DoorsOfTheRoles::isAskedAbout(room: $key)) hidden @endif>
                <legend><x-k.icon :name="$room['icon']" :size="18" />{{ $room['name'] }}</legend>
                <p class="k-byname__door">
                    @if ($room['door'])
                        <span data-k-shut>{{ translate('works_only_with_the_door') }}: {{ $doors[$room['door']]['name'] }}</span>
                    @endif
                </p>
                @if (count($room['rights']) > 1)
                    <div class="k-segments k-byname__ways" data-k-segments role="group" aria-label="{{ $room['name'] }}">
                        <button type="button" data-k-grant="all">{{ translate('everything') }}</button>
                        @if ($room['look'])<button type="button" data-k-grant="{{ $room['look'] }}">{{ translate('only_to_look') }}</button>@endif
                        <button type="button" data-k-grant="">{{ translate('nothing') }}</button>
                    </div>
                @endif
                <div class="k-byname__rights">
                    @foreach ($room['rights'] as $right => $rightName)
                        <label class="k-right" for="{{ $right }}-permission">
                            <input type="checkbox" name="modules[]" value="{{ $right }}" class="form-check-input checkbox--input module-permission" id="{{ $right }}-permission" data-k-name="{{ $rightName }}" @checked(in_array($right, $held, true))>
                            <span>{{ $rightName }}@if (in_array($right, $room['given'], true))<small data-k-given hidden>{{ translate('comes_with_the_door') }}</small>@endif</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
    </div>
</x-k.part>
