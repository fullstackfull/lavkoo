{{-- For the one on the road: the code of a new password. --}}
<x-letter :title="translate('OTP for Reset Password')" :glimpse="translate('letter_code_is_for_you_alone')">
    <x-letter.opening scene="van" ground="street">{{ translate('OTP for Reset Password') }}</x-letter.opening>
    <x-letter.body>
        <x-letter.code>{{ $otp }}</x-letter.code>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
