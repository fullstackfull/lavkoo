{{-- The shop is closed for a while: an hourglass, and what to do meanwhile. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="translate('Maintenance_Mode_start')" :glimpse="translate('we_are_currently_undergoing_maintenance')">
    <x-letter.opening scene="hourglass" ground="dusk">{{ translate('letter_we_are_back_soon') }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}><strong>{{ translate('hi') }} <bdi>{{ $data['user_name'] }}</bdi></strong></p>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('we_are_currently_undergoing_maintenance') }}. {{ translate('please_check_back_later.') }}</p>
        <x-letter.note>
            <p {{ LetterLook::of(part: 'quiet') }}>{{ translate('please_contact_us_for_any_queries,_we_are_always_happy_to_help') }}.</p>
        </x-letter.note>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
