{{-- What a person may change on their own page. Pass $chosen. What the settings of the shop forbid to everybody stays forbidden, whatever is chosen here. --}}
<div class="k-people__also">
    @foreach (\App\Services\Profiles\Members\MemberPrincipal::ABILITIES as $ability)
        <label class="k-check"><input type="checkbox" name="abilities[]" value="{{ $ability }}" @checked(in_array($ability, $chosen, true))> {{ \App\Services\Profiles\ProfileSettingWords::ability($ability) }}</label>
    @endforeach
</div>
