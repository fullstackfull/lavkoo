<x-k.way>
    <x-k.way-to :href="route('admin.blog.view')" :open="Request::is('admin/blog/view*')">{{ translate('Blog_Page') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.blog.app-download-setup')" :open="Request::is('admin/blog/app-download-setup*')">{{ translate('App_Download_Setup') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.blog.priority-setup.index')" :open="Request::is('admin/blog/priority-setup*')">{{ translate('Priority_Setup') }}</x-k.way-to>
</x-k.way>
