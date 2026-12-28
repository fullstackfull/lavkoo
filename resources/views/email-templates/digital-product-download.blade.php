{{-- What was bought is ready to fetch. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$data['title']" :glimpse="translate('letter_your_file_is_ready')">
    <x-letter.opening scene="gift" ground="lamp">{{ $data['title'] }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}><strong>{{ translate('hi') }} <bdi>{{ $data['order']->customer['f_name'] }}</bdi></strong></p>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('letter_your_file_is_ready') }}</p>
        @include('admin-views.business-settings.email-template.partials-design.download-details', ['template' => ['order_information_status' => 1]])
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
