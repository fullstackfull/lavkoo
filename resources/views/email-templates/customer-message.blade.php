{{-- The answer of a person of the shop to a person: their words, and nothing that shouts beside them. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$subject ?? getWebConfig(name: 'company_name')" :glimpse="Str::limit($body, 120)">
    <x-letter.opening scene="chat">{{ $subject ?? getWebConfig(name: 'company_name') }}</x-letter.opening>
    <x-letter.body>
        <p dir="auto" {{ LetterLook::of(part: 'text') }}>{!! nl2br(e($body)) !!}</p>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
