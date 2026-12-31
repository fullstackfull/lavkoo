{{-- A password on the doors of a member. Pass $name, $label and $kind, which is current-password or new-password. --}}
<div class="k-entry__field">
    <div class="k-entry__label"><label for="{{ $name }}">{{ $label }}</label></div>
    <div class="k-entry__input">
        <input type="password" class="js-toggle-password form-control" name="{{ $name }}" id="{{ $name }}" maxlength="255" autocomplete="{{ $kind }}" required
               data-hs-toggle-password-options='{
                   "target": "#{{ $name }}-eye",
                   "defaultClass": "is-covered",
                   "showClass": "is-shown",
                   "classChangeTarget": "#{{ $name }}-lids"
               }'>
        <div id="{{ $name }}-eye" class="k-entry__eye">
            <a href="javascript:void(0)" role="button" aria-label="{{ translate('show_password') }}"><span id="{{ $name }}-lids" class="k-entry__lids"><x-k.icon name="eye" :size="20" /><x-k.icon name="eye-off" :size="20" /></span></a>
        </div>
    </div>
</div>
