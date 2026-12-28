<x-k.way>
    <x-k.way-to :href="route('admin.seo-settings.web-master-tool')" :open="Request::is('admin/seo-settings/web-master-tool')">{{ translate('Webmaster_Tools') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.robot-txt')" :open="Request::is('admin/seo-settings/robot-txt')">{{ translate('Robots.txt') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.sitemap')" :open="Request::is('admin/seo-settings/sitemap')">{{ translate('Sitemap') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.robots-meta-content.index')" :open="Request::is('admin/seo-settings/robots-meta-content*')">{{ translate('Robots_Meta_Content') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.error-logs.index')" :open="Request::is('admin/seo-settings/error-logs/index')">{{ translate('404_Logs') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.redirects.index')" :open="Request::is('admin/seo-settings/redirects*')">{{ translate('Redirects') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.translations.index')" :open="Request::is('admin/seo-settings/translations*')">{{ translate('SEO_Content') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.seo-settings.templates.index')" :open="Request::is('admin/seo-settings/templates*')">{{ translate('SEO_Templates') }}</x-k.way-to>
    @if (Route::has('admin.seo-settings.health'))
        <x-k.way-to :href="route('admin.seo-settings.health')" :open="Request::is('admin/seo-settings/health*')">{{ translate('SEO_Health') }}</x-k.way-to>
    @endif
</x-k.way>
