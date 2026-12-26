@include('theme-sections.partials.banner-strip', [
    'card' => array_intersect_key($s, array_flip(['image', 'image_mobile', 'image_dark', 'image_alt', 'eyebrow', 'title', 'subtitle', 'link', 'button_text'])),
    'settings' => $s, 'placeholder' => $__placeholder,
])
