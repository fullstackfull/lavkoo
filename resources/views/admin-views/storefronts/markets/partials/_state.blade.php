@use('App\Services\Storefront\StorefrontLifecycle')
@if ($market['is_retired'])
    <x-k.badge tone="danger">{{ translate('retired') }}</x-k.badge>
@else
    <x-k.badge :tone="match ($market['state']) {
        StorefrontLifecycle::ACTIVE => 'success',
        StorefrontLifecycle::PAUSED => 'warning',
        StorefrontLifecycle::READY => 'info',
        default => 'neutral',
    }">{{ match ($market['state']) {
        StorefrontLifecycle::ACTIVE => translate('storefront_state_active'),
        StorefrontLifecycle::PAUSED => translate('storefront_state_paused'),
        StorefrontLifecycle::READY => translate('storefront_state_ready'),
        default => translate('storefront_state_draft'),
    } }}</x-k.badge>
@endif
