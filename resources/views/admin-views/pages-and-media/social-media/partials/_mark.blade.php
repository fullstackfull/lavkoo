{{-- The marks of the networks, drawn as the foot of the shop shows them. --}}
@switch($name)
    @case('instagram')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><rect x="3.4" y="3.4" width="17.2" height="17.2" rx="5"/><circle cx="12" cy="12" r="4.1"/><circle cx="17" cy="7" r=".9" fill="currentColor" stroke="none"/></svg>
        @break
    @case('facebook')
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 9V7.2c0-.9.3-1.3 1.5-1.3H17V3h-2.6C11.6 3 10.4 4.5 10.4 6.9V9H8.3v3h2.1v9H14v-9h2.6l.4-3z"/></svg>
        @break
    @case('twitter')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M4.2 4h3.5l12.1 16h-3.5z"/><path d="M19.2 4l-6.1 6.9M4.8 20l6.2-7"/></svg>
        @break
    @case('linkedin')
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5.7" cy="5.6" r="2"/><path d="M4 9.2h3.4V20H4zM10.2 9.2h3.2v1.5c.5-1 1.7-1.8 3.4-1.8 3.4 0 4 2.2 4 5.1v6h-3.4v-5.4c0-1.3 0-2.9-1.8-2.9s-2.1 1.4-2.1 2.8V20h-3.3z"/></svg>
        @break
    @case('pinterest')
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 3C7.5 3 5 6 5 9.2c0 1.5.8 3.3 2 3.9.2.1.3 0 .4-.1l.3-1.1c0-.1 0-.2-.1-.3-.4-.5-.7-1.3-.7-2.1 0-2.1 1.6-4.1 4.2-4.1 2.3 0 3.9 1.6 3.9 3.8 0 2.5-1.3 4.3-2.9 4.3-.9 0-1.6-.7-1.4-1.6.3-1.1.8-2.2.8-3 0-.7-.4-1.3-1.2-1.3-.9 0-1.7 1-1.7 2.3 0 .8.3 1.4.3 1.4l-1.2 4.9c-.3 1.4 0 3.2 0 3.4 0 .1.2.1.2.1.1-.1 1.4-1.7 1.8-3.3l.7-2.7c.3.7 1.3 1.2 2.4 1.2 3.1 0 5.3-2.8 5.3-6.4C18 5.5 15.5 3 12 3z"/></svg>
        @break
    @default
        <span aria-hidden="true" dir="ltr">{{ $name === 'google-plus' ? 'G+' : mb_substr((string) $name, 0, 1) }}</span>
@endswitch
