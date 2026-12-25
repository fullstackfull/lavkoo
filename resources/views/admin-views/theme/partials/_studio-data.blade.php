@use('App\Services\Theme\Studio\ThemeStudioWords')
<script type="application/json" id="ts-data">{!! json_encode([
    'look' => $look,
    'schema' => $lookSchema,
    'history' => $history,
    'has_shared' => (bool) ($look['shared'] ?? false),
    'words' => ThemeStudioWords::all(),
    'urls' => [
        'look' => route('admin.theme.studio.look'),
        'undo' => route('admin.theme.studio.undo'),
        'redo' => route('admin.theme.studio.redo'),
        'copy' => route('admin.theme.studio.sections.copy'),
    ],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
