@use('App\Services\Storefront\StorefrontLifecycle')
@if ($market['is_retired'])
    <x-k.badge tone="danger">{{ translate('retired') }}</x-k.badge>
@else
    <x-k.badge :tone="match ($market['state']) {
        StorefrontLifecycle::ACTIVE => 'success',
        StorefrontLifecycle::PAUSED => 'warning',
        StorefrontLifecycle::READY => 'info',
        default => 'neutral',
    }">{{ translate('storefront_state_' . $market['state']) }}</x-k.badge>
@endif
