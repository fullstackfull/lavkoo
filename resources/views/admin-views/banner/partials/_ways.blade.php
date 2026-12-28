{{-- The three pages about the pictures of the shop. $open: list, guide or theme. --}}
<x-k.way>
    <x-k.way-to :href="route('admin.banner.list')" :open="$open === 'list'">{{ translate('banners') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.banner.placement-guide')" :open="$open === 'guide'">{{ translate('placement_guide') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.banner.theme-layout')" :open="$open === 'theme'">{{ translate('theme_banners_as_displayed') }}</x-k.way-to>
</x-k.way>
