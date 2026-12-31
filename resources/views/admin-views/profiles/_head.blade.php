{{-- The pages of the profiles. Pass $at: people, members, settings or types. --}}
@php $__waiting = app(\App\Services\Profiles\Members\MemberApproval::class)->waiting(); @endphp
<x-k.tabs :items="[
    ['label' => translate('people_and_shops'), 'href' => route('admin.profiles.index'), 'active' => $at === 'people'],
    ['label' => translate('their_own_changes'), 'href' => route('admin.profiles.members.index'), 'active' => $at === 'members', 'count' => $__waiting ?: null],
    ['label' => translate('look_and_settings'), 'href' => route('admin.profiles.settings.show'), 'active' => $at === 'settings'],
    ['label' => translate('types_and_their_names'), 'href' => route('admin.profiles.types.index'), 'active' => $at === 'types'],
]" />
