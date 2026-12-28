{{-- Two rings that are not joined yet: the code joins the address to its account. --}}
<x-letter :title="translate('Verify_your_email')" :glimpse="translate('letter_code_is_for_you_alone')">
    <x-letter.opening scene="rings_apart" ground="round">{{ translate('Verify_your_email') }}</x-letter.opening>
    <x-letter.body>
        <x-letter.code>{{ $token }}</x-letter.code>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
