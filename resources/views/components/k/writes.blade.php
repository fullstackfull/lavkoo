@props(['id', 'asks', 'lang' => 'en', 'item' => null])
{{-- The writing help beside the field or the chapter it writes into. Its class is what its script listens for, `asks` the address that script asks. --}}
@if (getActiveAIProviderConfigCache())
    <button type="button" id="{{ $id }}" data-route="{{ $asks }}" data-lang="{{ $lang }}" @if ($item !== null) data-item='@json($item)' @endif {{ $attributes->class('k-writes') }}>
        <x-k.icon name="sparkles" :size="16" />
        <span class="ai-text-animation d-none" role="status">{{ translate('Just_a_second') }}</span>
        <span class="btn-text">{{ translate('write_it_for_me') }}</span>
    </button>
@endif
