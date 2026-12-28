@props([
    'name',
    'size' => 18,
    'directional' => false,
    'label' => null,
])
{{--
    Kohl icon.

    One inline SVG sprite replaces 154 PNG files and three icon fonts. Inline
    rather than <use href> so it works inside the theme-builder preview iframe
    and in emailed/exported HTML, and so it inherits currentColor everywhere.

    Icons that carry direction (chevrons, arrows) get .k-icon--directional and
    are flipped once by the base layer under [dir="rtl"], never per usage.
--}}
@php
    $paths = [
        // navigation
        'home'        => '<path d="M3 11.4 12 4l9 7.4V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'catalog'     => '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>',
        'orders'      => '<path d="M6 8h12l-1 11.2a1 1 0 0 1-1 .8H8a1 1 0 0 1-1-.8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'customers'   => '<circle cx="9" cy="9" r="3"/><path d="M3 20c0-3 2.5-5 6-5s6 2 6 5"/><circle cx="17" cy="10" r="2.5"/><path d="M15 20c.4-2.2 2-3.5 4-3.5s3.6 1.3 4 3.5"/>',
        'marketing'   => '<path d="M3 13V9l13-5v16L3 15Z"/><path d="M16 9v6"/><path d="M7 15v2a2 2 0 0 0 4 0v-1"/>',
        'store'       => '<path d="M4 9h16l-1 11H5z"/><path d="M4 9 5.5 4h13L20 9"/><path d="M9 13h6"/>',
        'reports'     => '<path d="M5 20V11M11 20V5M17 20v-6"/><path d="M3 20h18"/>',
        'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-2.7 1.1V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 7.5 19.4l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.6 1.6 0 0 0 3 14a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 4.6 7.5l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.6 1.6 0 0 0 10 3V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 2.7 1.1l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0 1.1 2.7H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1.3Z"/>',
        // actions
        'search'      => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/>',
        'plus'        => '<path d="M12 5v14M5 12h14"/>',
        'filter'      => '<path d="M4 6h16M7 12h10M10 18h4"/>',
        'download'    => '<path d="M12 4v11"/><path d="m8 11 4 4 4-4"/><path d="M5 20h14"/>',
        'trash'       => '<path d="M4 7h16"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/><path d="M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1L18 7"/>',
        'edit'        => '<path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17z"/><path d="M14.5 6.5 17.5 9.5"/>',
        'copy'        => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a1 1 0 0 1 1-1h9"/>',
        'refresh'     => '<path d="M20 12a8 8 0 1 1-2.6-5.9"/><path d="M20 4v5h-5"/>',
        'check'       => '<path d="m5 13 4 4 10-10"/>',
        'close'       => '<path d="M6 6l12 12M18 6 6 18"/>',
        'eye'         => '<path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.6"/>',
        'eye-off'     => '<path d="M4 4l16 16"/><path d="M9.9 5.3A9.7 9.7 0 0 1 12 5c6.4 0 10 6 10 6a17 17 0 0 1-3.3 3.9"/><path d="M6.3 7.8A16.7 16.7 0 0 0 2 11s3.6 6 10 6a9.9 9.9 0 0 0 3.5-.6"/>',
        'phone'       => '<path d="M6.6 4h2.7l1.5 4-2 1.6a12 12 0 0 0 5.6 5.6l1.6-2 4 1.5v2.7A2.6 2.6 0 0 1 17.4 20 13.4 13.4 0 0 1 4 6.6 2.6 2.6 0 0 1 6.6 4Z"/>',
        'print'       => '<path d="M7.5 9V4.5h9V9"/><path d="M7.5 16.5H5.5A1.5 1.5 0 0 1 4 15v-4.5A1.5 1.5 0 0 1 5.5 9h13a1.5 1.5 0 0 1 1.5 1.5V15a1.5 1.5 0 0 1-1.5 1.5h-2"/><path d="M7.5 14h9v5.5h-9z"/>',
        // direction
        'chevron-end'   => '<path d="m9 5 7 7-7 7"/>',
        'chevron-start' => '<path d="m15 5-7 7 7 7"/>',
        'chevron-down'  => '<path d="m5 9 7 7 7-7"/>',
        'chevron-up'    => '<path d="m5 15 7-7 7 7"/>',
        'arrow-end'     => '<path d="M4 12h15"/><path d="m13 6 6 6-6 6"/>',
        'arrow-out'     => '<path d="M7 17 17 7"/><path d="M8.5 7H17v8.5"/>',
        'external'      => '<path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        // status & meta
        'alert'       => '<path d="M12 4 2.6 20h18.8z"/><path d="M12 10v4"/><path d="M12 17.2v.1"/>',
        'info'        => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8v.1"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.2 2"/>',
        'image'       => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="m4 18 5-4.5 4 3.2 3-2.4 4 3.7"/>',
        'grid'        => '<rect x="4" y="4" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="2"/>',
        'pin'         => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0C18.5 15.4 12 21 12 21Z"/><circle cx="12" cy="10" r="2.4"/>',
        'bottle'      => '<path d="M9.8 3h4.4v3.4H9.8z"/><path d="M9.8 6.4C8.4 7 7.5 8.3 7.5 10v9a2 2 0 0 0 2 2h5a2 2 0 0 0 2-2v-9c0-1.7-.9-3-2.3-3.6"/><path d="M7.5 16.4h9"/>',
        'mail'        => '<rect x="3.5" y="5.5" width="17" height="13" rx="3"/><path d="m4.5 7.5 7.5 6 7.5-6"/>',
        'grip'        => '<path d="M5 8h14M5 12h14M5 16h14"/>',
        'sparkles'    => '<path d="M12 4.5 13.6 9l4.4 1.6L13.6 12l-1.6 4.5L10.4 12 6 10.6 10.4 9z"/><path d="M18 4v3M19.5 5.5h-3"/>',
        'trend-up'    => '<path d="m4 15 5-5 3.5 3.5L20 7"/><path d="M15 7h5v5"/>',
        'calendar'    => '<rect x="4" y="5.5" width="16" height="14.5" rx="3"/><path d="M4 10.5h16M8.5 3.5v4M15.5 3.5v4"/>',
        'table'       => '<rect x="3.5" y="5" width="17" height="14" rx="3"/><path d="M3.5 10h17M10 10v9"/>',
        'chart'       => '<path d="M5 19v-6M10 19V8M15 19v-8.5M20 19V5"/>',
        'truck'       => '<path d="M3 6.5h11v10H3z"/><path d="M14 10h4l3 3.2v3.3h-7"/><circle cx="7.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'goal'        => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.2"/><path d="M12 12v.1"/>',
        'trend-down'  => '<path d="m4 9 5 5 3.5-3.5L20 17"/><path d="M15 17h5v-5"/>',
        // things and actions
        'user'         => '<circle cx="12" cy="8" r="4"/><path d="M4 20.5c0-3.7 3.5-6 8-6s8 2.3 8 6"/>',
        'user-plus'    => '<circle cx="10" cy="8" r="4"/><path d="M2.5 20.5c0-3.7 3.3-6 7.5-6 1.6 0 3.1.3 4.3 1"/><path d="M18 14v6.5M14.8 17.2h6.5"/>',
        'heart'        => '<path d="M12 20.2S3.5 15.5 3.5 9.3A4.6 4.6 0 0 1 12 6.9a4.6 4.6 0 0 1 8.5 2.4c0 6.2-8.5 10.9-8.5 10.9z"/>',
        'star'         => '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.1 5.9-.8z"/>',
        'tag'          => '<path d="M3.5 12.2V4.5a1 1 0 0 1 1-1h7.7a2 2 0 0 1 1.4.6l6.5 6.5a2 2 0 0 1 0 2.8l-6.7 6.7a2 2 0 0 1-2.8 0l-6.5-6.5a2 2 0 0 1-.6-1.4z"/><circle cx="8" cy="8" r="1.3"/>',
        'percent'      => '<path d="M18.5 5.5l-13 13"/><circle cx="7.5" cy="7.5" r="2.5"/><circle cx="16.5" cy="16.5" r="2.5"/>',
        'gift'         => '<path d="M4.5 11.5h15V20a1 1 0 0 1-1 1h-13a1 1 0 0 1-1-1z"/><path d="M3 7.5h18v4H3z"/><path d="M12 7.5V21"/><path d="M12 7.5S10.8 3 8.3 3a2.25 2.25 0 0 0 0 4.5zM12 7.5S13.2 3 15.7 3a2.25 2.25 0 0 1 0 4.5z"/>',
        'wallet'       => '<path d="M18 8V5H6.3A2.3 2.3 0 0 0 4 7.3V18a2 2 0 0 0 2 2h13a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1H6"/><path d="M20 12h-4a2 2 0 0 0 0 4h4"/>',
        'card'         => '<rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="M3 10h18M7 14.8h4"/>',
        'cash'         => '<rect x="3" y="6.5" width="18" height="11" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M6.5 9.8v.01M17.5 14.2v.01"/>',
        'coins'        => '<ellipse cx="9" cy="7" rx="5.5" ry="2.7"/><path d="M3.5 7v5c0 1.5 2.5 2.7 5.5 2.7"/><path d="M14.5 7v2.5"/><ellipse cx="15" cy="12.5" rx="5.5" ry="2.7"/><path d="M9.5 12.5v5c0 1.5 2.5 2.7 5.5 2.7s5.5-1.2 5.5-2.7v-5"/>',
        'bank'         => '<path d="M3.5 9.5 12 4l8.5 5.5z"/><path d="M6 9.5v7.5M10 9.5v7.5M14 9.5v7.5M18 9.5v7.5M4.5 17h15M3.5 20.5h17"/>',
        'receipt'      => '<path d="M18 20.5 16 19l-2 1.5-2-1.5-2 1.5L8 19l-2 1.5v-17h12z"/><path d="M9.5 8.5h5M9.5 12.5h5"/>',
        'key'          => '<circle cx="8" cy="15.5" r="4"/><path d="M10.9 12.6 20 3.5M15.8 7.7l2.8 2.8M18.3 5.2l2 2"/>',
        'lock'         => '<rect x="5" y="10.5" width="14" height="10" rx="2.5"/><path d="M8 10.5v-3a4 4 0 0 1 8 0v3"/>',
        'unlock'       => '<rect x="5" y="10.5" width="14" height="10" rx="2.5"/><path d="M8 10.5v-3a4 4 0 0 1 7.7-1.5"/>',
        'shield'       => '<path d="m12 3.5 7.5 2.7v5.3c0 4.6-3.1 7.7-7.5 9.3-4.4-1.6-7.5-4.7-7.5-9.3V6.2z"/>',
        'shield-check' => '<path d="m12 3.5 7.5 2.7v5.3c0 4.6-3.1 7.7-7.5 9.3-4.4-1.6-7.5-4.7-7.5-9.3V6.2z"/><path d="m8.7 12 2.4 2.4 4.3-4.6"/>',
        'globe'        => '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17"/><path d="M12 3.5c2.4 2.3 3.6 5.1 3.6 8.5s-1.2 6.2-3.6 8.5c-2.4-2.3-3.6-5.1-3.6-8.5S9.6 5.8 12 3.5z"/>',
        'flag'         => '<path d="M5.5 21V4.5"/><path d="M5.5 4.7c2-1 4.2-1 6.5 0s4.5 1 6.5 0v8.8c-2 1-4.2 1-6.5 0s-4.5-1-6.5 0"/>',
        'languages'    => '<path d="M3.5 6.5H13M8.3 4.5v2M11 6.5c-.8 3.5-3 6-6.5 7.5M6.2 9.5c1.1 1.9 2.7 3.3 4.6 4.2"/><path d="m12.5 20 4-9 4 9M13.9 17h5.2"/>',
        'link'         => '<path d="M10 14a4 4 0 0 0 5.7 0l3.1-3.1a4 4 0 0 0-5.7-5.7L12 6.3"/><path d="M14 10a4 4 0 0 0-5.7 0l-3.1 3.1a4 4 0 0 0 5.7 5.7l1.1-1.1"/>',
        'unlink'       => '<path d="m15.7 13.3 3.1-3.1a4 4 0 0 0-5.6-5.7l-1.5 1.5"/><path d="m8.3 10.7-3.1 3.1a4 4 0 0 0 5.6 5.7l1.5-1.5"/><path d="m4.5 4.5 15 15"/>',
        'play'         => '<path d="M8 5.5v13l10.5-6.5z"/>',
        'pause'        => '<path d="M8.5 5.5v13M15.5 5.5v13"/>',
        'undo'         => '<path d="m8.5 5-4 4 4 4"/><path d="M4.5 9h9.3a5.5 5.5 0 0 1 0 11H9"/>',
        'folder'       => '<path d="M3.5 18V6.5A1.5 1.5 0 0 1 5 5h4.3l2.2 2.5H19A1.5 1.5 0 0 1 20.5 9v9a1.5 1.5 0 0 1-1.5 1.5H5A1.5 1.5 0 0 1 3.5 18z"/>',
        'file'         => '<path d="M6.5 3.5h7L18 8v12a.5.5 0 0 1-.5.5h-11A.5.5 0 0 1 6 20V4a.5.5 0 0 1 .5-.5z"/><path d="M13.5 3.5V8H18"/>',
        'file-text'    => '<path d="M6.5 3.5h7L18 8v12a.5.5 0 0 1-.5.5h-11A.5.5 0 0 1 6 20V4a.5.5 0 0 1 .5-.5z"/><path d="M13.5 3.5V8H18M9 12.5h6M9 16.5h4"/>',
        'archive'      => '<rect x="3.5" y="4.5" width="17" height="4.5" rx="1.2"/><path d="M5 9v9.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V9M10 13h4"/>',
        'send'         => '<path d="M20.5 3.5 10 14"/><path d="m20.5 3.5-6.5 17-4-6.5-6.5-4z"/>',
        'bell'         => '<path d="M6.5 10a5.5 5.5 0 0 1 11 0c0 5.5 2.5 6.5 2.5 6.5H4S6.5 15.5 6.5 10z"/><path d="M10 19.7a2.2 2.2 0 0 0 4 0"/>',
        'bell-off'     => '<path d="M9 5.4A5.5 5.5 0 0 1 17.5 10c0 1.8.3 3.2.7 4.2M16.5 16.5H4S6.5 15.5 6.5 10c0-.7.1-1.3.3-1.9"/><path d="M10 19.7a2.2 2.2 0 0 0 4 0M4 3.5l16.5 16.5"/>',
        'message'      => '<path d="M4 5.5h16a1 1 0 0 1 1 1V16a1 1 0 0 1-1 1h-7.7L7.5 20.5V17H4a1 1 0 0 1-1-1V6.5a1 1 0 0 1 1-1z"/>',
        'camera'       => '<path d="M4 8h3.3l1.4-2.5h6.6L16.7 8H20a1 1 0 0 1 1 1v9.5a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/>',
        'video'        => '<rect x="3" y="6.5" width="12.5" height="11" rx="2"/><path d="m15.5 10.5 5.5-3v9l-5.5-3z"/>',
        'scan'         => '<path d="M4 8.5V5a1 1 0 0 1 1-1h3.5M15.5 4H19a1 1 0 0 1 1 1v3.5M20 15.5V19a1 1 0 0 1-1 1h-3.5M8.5 20H5a1 1 0 0 1-1-1v-3.5M4.5 12h15"/>',
        'barcode'      => '<path d="M4 5.5v13M7 5.5v13M11 5.5v13M14 5.5v13M16.5 5.5v13M20 5.5v13"/>',
        'palette'      => '<path d="M12 3.5a8.5 8.5 0 1 0 0 17c1.5 0 2.1-1 1.7-2.1-.5-1.5.2-2.9 1.9-2.9h1.9c1.9 0 3-1.3 3-3.2 0-4.9-3.8-8.8-8.5-8.8z"/><path d="M7.5 12.3v.01M9.3 8.3v.01M14.3 7.8v.01"/>',
        'layers'       => '<path d="m12 3.5 8.5 4.5-8.5 4.5L3.5 8z"/><path d="m3.5 12.2 8.5 4.5 8.5-4.5"/><path d="m3.5 16.2 8.5 4.5 8.5-4.5"/>',
        'list'         => '<path d="M8.5 6.5h12M8.5 12h12M8.5 17.5h12M4 6.5v.01M4 12v.01M4 17.5v.01"/>',
        'sliders'      => '<path d="M4 7h8.5M17.5 7H20M4 17h2.5M11.5 17H20"/><circle cx="15" cy="7" r="2.3"/><circle cx="9" cy="17" r="2.3"/>',
        'more'         => '<circle cx="5.5" cy="12" r="1.1" fill="currentColor"/><circle cx="12" cy="12" r="1.1" fill="currentColor"/><circle cx="18.5" cy="12" r="1.1" fill="currentColor"/>',
        'history'      => '<path d="M4.3 13.5a7.8 7.8 0 1 0 1.4-6.2L4 9.2"/><path d="M3.8 4.8v4.5h4.5M12 8v4.3l3 1.8"/>',
        'repeat'       => '<path d="M5 11V9.5a3 3 0 0 1 3-3h11M16 3.5l3 3-3 3"/><path d="M19 13v1.5a3 3 0 0 1-3 3H5M8 20.5l-3-3 3-3"/>',
        'sort'         => '<path d="M7.5 5v14M4 15.5 7.5 19l3.5-3.5M16.5 19V5M13 8.5 16.5 5 20 8.5"/>',
        'bookmark'     => '<path d="M6.5 3.5h11v17l-5.5-4-5.5 4z"/>',
        'help'         => '<circle cx="12" cy="12" r="8.5"/><path d="M9.6 9.6a2.5 2.5 0 1 1 3.6 2.2c-.8.4-1.2.9-1.2 1.8M12 16.5v.01"/>',
        'minus'        => '<path d="M5 12h14"/>',
        'check-circle' => '<circle cx="12" cy="12" r="8.5"/><path d="m8.3 12.2 2.6 2.6 4.9-5.2"/>',
        'close-circle' => '<circle cx="12" cy="12" r="8.5"/><path d="m9.2 9.2 5.6 5.6M14.8 9.2l-5.6 5.6"/>',
        'warehouse'    => '<path d="M3.5 20V9.5l8.5-5 8.5 5V20"/><path d="M7 20v-7.5h10V20M7 16.2h10"/>',
        'bike'         => '<circle cx="6" cy="17" r="3"/><circle cx="18.5" cy="17" r="2.5"/><path d="M9 17h4.5L16 8h-2.5M16.7 10.5l1.3 4M6.5 14l1-3.5h5.2"/>',
        'map'          => '<path d="M9 5 3.5 7.5v12L9 17l6 2.5 5.5-2.5V4.5L15 7z"/><path d="M9 5v12M15 7v12.5"/>',
        'route'        => '<circle cx="6" cy="18.5" r="2"/><circle cx="18" cy="5.5" r="2"/><path d="M8 18.5h7.5a3.25 3.25 0 0 0 0-6.5h-7a3.25 3.25 0 0 1 0-6.5H16"/>',
        'server'       => '<rect x="4" y="4.5" width="16" height="6" rx="1.5"/><rect x="4" y="13.5" width="16" height="6" rx="1.5"/><path d="M7.5 7.5v.01M7.5 16.5v.01M11 7.5h5.5M11 16.5h5.5"/>',
        'database'     => '<ellipse cx="12" cy="6" rx="7.5" ry="2.8"/><path d="M4.5 6v12c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8V6M4.5 12c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8"/>',
        'cpu'          => '<rect x="6.5" y="6.5" width="11" height="11" rx="2"/><path d="M10 10h4v4h-4zM9.5 3.5v3M14.5 3.5v3M9.5 17.5v3M14.5 17.5v3M3.5 9.5h3M3.5 14.5h3M17.5 9.5h3M17.5 14.5h3"/>',
        'cloud'        => '<path d="M7 18.5a4 4 0 0 1-.5-8 5.5 5.5 0 0 1 10.6-1 4.5 4.5 0 0 1-.1 9z"/>',
        'bolt'         => '<path d="M13 3.5 5.5 13.5H11l-1 7 8-10.5h-5.5z"/>',
        'pulse'        => '<path d="M3 12h4l2.5-6.5 4.5 13 2.5-6.5H21"/>',
        'code'         => '<path d="M8.5 7.5 4 12l4.5 4.5M15.5 7.5 20 12l-4.5 4.5M13.5 5l-3 14"/>',
        'plug'         => '<path d="M9 3.5V8M15 3.5V8M6.5 8h11v3a5.5 5.5 0 0 1-11 0zM12 16.5v4"/>',
        'building'     => '<path d="M5 20.5V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v15.5M15 10h3a1 1 0 0 1 1 1v9.5M3.5 20.5h17M8.5 8h3M8.5 12h3M8.5 16h3"/>',
        'hourglass'    => '<path d="M7 3.5h10M7 20.5h10"/><path d="M8 3.5c0 4.5 4 5 4 8.5 0-3.5 4-4 4-8.5M8 20.5c0-4.5 4-5 4-8.5 0 3.5 4 4 4 8.5"/>',
        'arch'         => '<path d="M6.5 20.5V11a5.5 5.5 0 0 1 11 0v9.5M4 20.5h16"/>',
        'tree'         => '<rect x="9.5" y="3.5" width="5" height="4.5" rx="1.2"/><rect x="3.5" y="16" width="5" height="4.5" rx="1.2"/><rect x="15.5" y="16" width="5" height="4.5" rx="1.2"/><path d="M12 8v4M6 16v-4h12v4"/>',
        'scale'        => '<path d="M12 4.5v15M8 19.5h8M5 7h14"/><path d="m5 7-2.5 6.5a2.7 2.7 0 0 0 5 0zM19 7l-2.5 6.5a2.7 2.7 0 0 0 5 0z"/>',
        'smartphone'   => '<rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 18h2"/>',
        'desktop'      => '<rect x="3" y="4.5" width="18" height="12" rx="1.8"/><path d="M9 20.5h6M12 16.5v4"/>',
        'quote'        => '<path d="M9.5 7C6.5 8 5 10.2 5 13v3.5h4.5V12H7.2M18.5 7c-3 1-4.5 3.2-4.5 6v3.5h4.5V12h-2.3"/>',
        'bulb'         => '<path d="M9.5 18h5M10.5 20.8h3"/><path d="M8.2 14.5a5.8 5.8 0 1 1 7.6 0c-.8.7-1.2 1.7-1.3 3.5h-5c-.1-1.8-.5-2.8-1.3-3.5z"/>',
        'expand'       => '<path d="M4 9V5a1 1 0 0 1 1-1h4M15 4h4a1 1 0 0 1 1 1v4M20 15v4a1 1 0 0 1-1 1h-4M9 20H5a1 1 0 0 1-1-1v-4"/>',
        'save'         => '<path d="M5 4h11l4 4v11a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z"/><path d="M8 4v4.5h6.5V4M7.5 20v-6.5h9V20"/>',
        'power'        => '<path d="M12 3.5v8M7 6.5a7.5 7.5 0 1 0 10 0"/>',
        'cart'         => '<path d="M3.5 4.5h2.3L8 15.5h9.5l2-8H6.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="16.5" cy="19" r="1.5"/>',
    ];

    $path = $paths[$name] ?? $paths['info'];
    $classes = 'k-icon' . ($directional ? ' k-icon--directional' : '');
@endphp
<svg {{ $attributes->merge(['class' => $classes]) }}
     width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24"
     fill="none" stroke="currentColor" stroke-width="1.7"
     stroke-linecap="round" stroke-linejoin="round"
     @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif>
    {!! $path !!}
</svg>
