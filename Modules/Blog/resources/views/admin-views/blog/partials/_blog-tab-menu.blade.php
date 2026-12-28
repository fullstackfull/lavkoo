<x-k.way>
    <x-k.way-to :href="route('admin.blog.view')" :open="Request::is('admin/blog/view*')">{{ translate('the_articles') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.blog.app-download-setup')" :open="Request::is('admin/blog/app-download-setup*')">{{ translate('the_app_beside_the_articles') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.blog.priority-setup.index')" :open="Request::is('admin/blog/priority-setup*')">{{ translate('order_of_the_blog') }}</x-k.way-to>
</x-k.way>
