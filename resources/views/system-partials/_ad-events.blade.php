{{-- What the houses of the shop are told besides the page: stands in the template of _consent, so it runs only where their own scripts do. --}}
@use('App\Services\Advertising\AdEvents')
@use('App\Services\Advertising\AdKeys')
@use('App\Services\Storefront\StorefrontCatalog')
@use('Illuminate\Support\Js')
<script>
    window.adEvents = {{ Js::from([
        'waiting' => app(AdEvents::class)->take(),
        'serverTells' => app(AdKeys::class)->toldByTheServerAlone(market: StorefrontCatalog::storefront()),
        'tagManager' => collect($web_config['analytic_scripts'] ?? [])->contains(static fn ($tag): bool => $tag['type'] === 'google_tag_manager' && filled($tag['script_id'])),
    ]) }};
</script>
<script src="{{ dynamicAsset(path: 'public/assets/front-end/js/ad-events.js') }}"></script>
