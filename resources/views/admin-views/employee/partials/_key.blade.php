{{-- The key a password is: a tooth is cut for each of its rules that is kept, and it shines when the password was written twice alike. team.js cuts it. --}}
<div class="k-cutkey" data-k-cutkey>
    <svg viewBox="0 0 212 56" aria-hidden="true">
        <path class="k-cutkey__body" d="M26 6a20 20 0 1 0 17.300 30H204a5 5 0 0 0 0-10H44.900A20 20 0 0 0 26 6zm0 11a9 9 0 1 1 0 18 9 9 0 0 1 0-18z"/>
        @foreach ([92 => 12, 114 => 18, 136 => 9, 158 => 19, 180 => 14] as $left => $deep)<path class="k-cutkey__tooth" d="M{{ $left }} 34h14v{{ $deep - 3 }}a3 3 0 0 1-3 3h-8a3 3 0 0 1-3-3z"/>@endforeach
    </svg>
    <ul>
        <li data-k-is=".{8}">{{ translate('eight_characters_or_more') }}</li>
        <li data-k-is="(?=.*[a-z])(?=.*[A-Z])">{{ translate('a_capital_and_a_small_letter') }}</li>
        <li data-k-is="\d">{{ translate('a_digit_in_it') }}</li>
        <li data-k-is="\W">{{ translate('a_sign_such_as_the_at_sign') }}</li>
        <li data-k-is="^\S+$">{{ translate('no_spaces_in_it') }}</li>
    </ul>
    <p class="k-cutkey__said" role="status"><span data-k-differ hidden>{{ translate('the_two_passwords_are_not_the_same') }}</span><span data-k-fits hidden>{{ translate('this_key_fits') }}</span></p>
</div>
