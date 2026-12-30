{{-- The three pages of the profiles. Pass $at: people, settings or types. --}}
<x-k.tabs :items="[
    ['label' => translate('people_and_shops'), 'href' => route('admin.profiles.index'), 'active' => $at === 'people'],
    ['label' => translate('look_and_settings'), 'href' => route('admin.profiles.settings.show'), 'active' => $at === 'settings'],
    ['label' => translate('types_and_their_names'), 'href' => route('admin.profiles.types.index'), 'active' => $at === 'types'],
]" />
