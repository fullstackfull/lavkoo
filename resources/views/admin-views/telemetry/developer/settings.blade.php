{{-- What the console may do, and whether answers are learned. --}}
@php($fields = $data['fields'] ?? [])
<section class="k-pane k-page">
    <p>{{ translate('what_is_sent_is_a_real_request_to_this_shop') }}<br>{{ translate('money_signing_in_and_removing_are_never_sent_whatever_is_chosen_here') }}</p>
    <form action="{{ route('admin.settings.policies.update', ['group' => 'developer']) }}" method="post">
        @csrf
        @foreach ($fields as $key => $field)
            @php($isASwitch = $field['type'] === 'toggle')
            <x-k.line :label="translate($field['label'])" :for="$key" :kind="$isASwitch ? 'switch' : 'middle'" :hint="empty($field['help']) ? null : translate($field['help'])">
                @if ($isASwitch)
                    <input type="hidden" name="{{ $key }}" value="0">
                    <label class="switcher"><input type="checkbox" class="switcher_input" id="{{ $key }}" name="{{ $key }}" value="1" @checked(old($key, $data['portal'][$key]))><span class="switcher_control"></span></label>
                @endif
                @includeUnless($isASwitch, 'admin-views.settings.partials._policy-field', ['key' => $key, 'field' => $field, 'value' => $data['portal'][$key]])
                @error($key)<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
            </x-k.line>
        @endforeach
        <x-k.step-up id="policies-developer" class="k-step-up" />
        <x-k.save><button class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
    </form>
</section>
<section class="k-pane k-page">
    <h2>{{ translate('pictures_of_the_api') }}</h2>
    <p>{{ ($data['snapshots'] ?? false) ? translate('two_pictures_are_compared_and_what_differs_stands_among_the_changes') : translate('no_picture_has_been_taken_yet') }}</p>
    <form action="{{ route('admin.developer.snapshot') }}" method="post">
        @csrf
        <button class="k-btn k-btn--ghost">{{ translate('take_a_picture_now') }}</button>
    </form>
</section>
