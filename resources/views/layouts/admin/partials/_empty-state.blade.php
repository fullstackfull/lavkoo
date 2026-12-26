@php($icons = ['default' => 'search', 'product' => 'catalog', 'product-empty' => 'catalog', 'store' => 'catalog', 'user' => 'customers', 'deliveryman' => 'customers', 'offline-payment' => 'settings', 'faqs' => 'info', 'reason' => 'info', 'social-media-links' => 'external', 'no-customer-found' => 'customers'])
<x-k.empty :icon="$icons[$image ?? 'default'] ?? 'search'" :title="translate($text)">
    @if($button ?? false)
        <x-slot:action>
            <a href="{{ $route }}" class="btn btn-primary">
                <i class="fi fi-sr-add"></i> {{ translate($buttonText) }}
            </a>
        </x-slot:action>
    @endif
</x-k.empty>
