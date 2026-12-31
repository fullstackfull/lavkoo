{{-- One setting. Pass $key, $rule (ProfileSettingRegistry), $value (null where this step says nothing), $above (what holds then), $step and $allowed. --}}
@php
    use App\Services\Profiles\ProfileSettingWords;
    $__id = 'setting-' . str_replace('.', '-', $key);
    $__name = "settings[$key]";
    $__isStore = $step === 'store';
    $__asAbove = ProfileSettingWords::step($above['from']) . ': ' . ProfileSettingWords::answer($key, $above['value']);
    $__now = $value ?? $above['value'];
@endphp
@if ($key === 'look.card')
    <x-k.line :label="ProfileSettingWords::name($key)" kind="whole">
        <div class="k-people__designs" role="radiogroup" aria-label="{{ ProfileSettingWords::name($key) }}">
            @unless ($__isStore)<label class="k-people__design"><input type="radio" name="{{ $__name }}" value="" @checked($value === null)><i class="k-mini is-{{ $above['value'] }}" aria-hidden="true"><b></b><s></s><u></u></i><span>{{ $__asAbove }}</span></label>@endunless
            @foreach ($rule['choices'] as $choice)
                @if (in_array($choice, $allowed, true) || $choice === $value)
                    <label class="k-people__design"><input type="radio" name="{{ $__name }}" value="{{ $choice }}" @checked($__isStore ? $__now === $choice : $value === $choice)><i class="k-mini is-{{ $choice }}" aria-hidden="true"><b></b><s></s><u></u></i><span>{{ ProfileSettingWords::card($choice) }}</span></label>
                @endif
            @endforeach
        </div>
    </x-k.line>
@elseif ($rule['type'] === 'multi_choice')
    <x-k.line :label="ProfileSettingWords::name($key)" kind="whole">
        <div class="k-people__also">
            @foreach ($rule['choices'] as $choice)<label class="k-check"><input type="checkbox" name="{{ $__name }}[]" value="{{ $choice }}" @checked(in_array($choice, $__now, true))> {{ ProfileSettingWords::oneOf($key, $choice) }}</label>@endforeach
        </div>
    </x-k.line>
@elseif ($rule['type'] === 'toggle' && $__isStore)
    <x-k.line :label="ProfileSettingWords::name($key)" :for="$__id" kind="switch">
        <input type="hidden" name="{{ $__name }}" value="0">
        <label class="switcher"><input class="switcher_input" type="checkbox" id="{{ $__id }}" name="{{ $__name }}" value="1" @checked($__now)><span class="switcher_control"></span></label>
    </x-k.line>
@elseif ($rule['type'] === 'int')
    <x-k.line :label="ProfileSettingWords::name($key)" :for="$__id" kind="middle" :hint="$__isStore ? null : $__asAbove">
        <input class="form-control" type="number" id="{{ $__id }}" name="{{ $__name }}" min="{{ $rule['min'] }}" max="{{ $rule['max'] }}" value="{{ $__isStore ? $__now : $value }}" placeholder="{{ $above['value'] }}">
    </x-k.line>
@else
    <x-k.line :label="ProfileSettingWords::name($key)" :for="$__id" kind="middle">
        <select class="form-select" id="{{ $__id }}" name="{{ $__name }}">
            @unless ($__isStore)<option value="">{{ $__asAbove }}</option>@endunless
            @foreach ($rule['type'] === 'toggle' ? [true, false] : ($__isStore ? $rule['choices'] : app(\App\Services\Profiles\ProfileSettings::class)->choicesOf($key)) as $choice)
                <option value="{{ is_bool($choice) ? (int) $choice : $choice }}" @selected($__isStore ? $__now === $choice : ($value !== null && ($rule['type'] === 'toggle' ? (bool) $value === $choice : $value === $choice)))>{{ ProfileSettingWords::answer($key, $choice) }}</option>
            @endforeach
        </select>
    </x-k.line>
@endif
