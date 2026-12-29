{{-- The App Builder's own way: every entry goes to a screen that exists and does the job today: the composer, the pages this channel has, the catalogue of what can go on them, the
     colours, and the publishing and version history that live with the design of the shop. --}}
<x-k.area name="studio" script />
<x-k.page-header :title="$title" :subtitle="$subtitle ?? translate('app_builder') . ': ' . translate($channel)">
</x-k.page-header>
<x-k.way :label="translate('app_builder')">
    <x-k.way-to href="{{ route('admin.app-builder.pages', ['channel' => $channel]) }}" :open="$current === 'pages'">{{ translate('pages') }}</x-k.way-to>
    <x-k.way-to href="{{ route('admin.app-builder.sections', ['channel' => $channel]) }}" :open="$current === 'sections'">{{ translate('sections') }}</x-k.way-to>
    <x-k.way-to href="{{ route('admin.app-builder.media', ['channel' => $channel]) }}" :open="$current === 'media'">{{ translate('media') }}</x-k.way-to>
    <x-k.way-to href="{{ route('admin.app-builder.templates', ['channel' => $channel]) }}" :open="$current === 'templates'">{{ translate('ready_made_themes') }}</x-k.way-to>
    <x-k.way-to href="{{ route('admin.app-builder.health', ['channel' => $channel]) }}" :open="$current === 'health'">{{ translate('experience_health') }}</x-k.way-to>
    <x-k.way-to href="{{ route('admin.app-builder.index', ['channel' => $channel]) }}">{{ translate('compose') }}</x-k.way-to>
    <x-k.way-to href="{{ route('admin.theme.settings.index') }}">{{ translate('global_styles') }}</x-k.way-to>
    <x-k.way-to href="{{ route('admin.theme.index') }}">{{ translate('publishing_and_versions') }}</x-k.way-to>
</x-k.way>
