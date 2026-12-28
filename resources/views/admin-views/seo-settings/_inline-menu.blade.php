<x-k.way>
    @if (Route::has('admin.seo-settings.health'))
        <x-k.way-to :href="route('admin.seo-settings.health')" :open="Request::is('admin/seo-settings/health*')">{{ translate('how_the_shop_is_found') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.seo-settings.translations.index')" :open="Request::is('admin/seo-settings/translations*')">{{ translate('words_of_one_page_for_the_search') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.templates.index')" :open="Request::is('admin/seo-settings/templates*')">{{ translate('patterns_for_the_words_of_the_search') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.robots-meta-content.index')" :open="Request::is('admin/seo-settings/robots-meta-content*')">{{ translate('the_pages_of_the_shop_in_the_search') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.redirects.index')" :open="Request::is('admin/seo-settings/redirects*')">{{ translate('moved_addresses') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.error-logs.index')" :open="Request::is('admin/seo-settings/error-logs/index')">{{ translate('addresses_not_found') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.sitemap')" :open="Request::is('admin/seo-settings/sitemap')">{{ translate('Sitemap') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.robot-txt')" :open="Request::is('admin/seo-settings/robot-txt')">{{ translate('rules_for_the_robots') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.web-master-tool')" :open="Request::is('admin/seo-settings/web-master-tool')">{{ translate('who_owns_the_site') }}</x-k.way-to>
</x-k.way>
