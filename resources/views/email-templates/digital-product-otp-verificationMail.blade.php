{{-- The ticket that opens a download. --}}
<x-letter :title="translate('your_OTP_Verification_Code')" :glimpse="translate('letter_code_is_for_you_alone')">
    <x-letter.opening scene="ticket" ground="round">{{ translate('your_OTP_Verification_Code') }}</x-letter.opening>
    <x-letter.body>
        <x-letter.code>{{ $token }}</x-letter.code>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
