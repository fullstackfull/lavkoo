{{-- What somebody waited for, back on its shelf. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$draft->title" :glimpse="$draft->text">
    <x-letter.opening scene="shelf">{{ $draft->title }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ $draft->text }}</p>
        <x-letter.paper>
            @include('email-templates.partials._product-in-a-letter')
        </x-letter.paper>
        <x-letter.press :href="$draft->link">{{ translate('view_product') }}</x-letter.press>
    </x-letter.body>
    <x-letter.closing>
        <p {{ LetterLook::of(part: 'foot-said') }}>{{ translate('you_asked_us_to_tell_you_and_this_is_the_only_letter_about_it') }}</p>
    </x-letter.closing>
</x-letter>
