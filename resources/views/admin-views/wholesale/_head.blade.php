{{-- The pages of the wholesale prices. Pass $at: groups, requests or report. --}}
@if (!$isOn)
    <div class="k-word k-word--warning"><x-k.icon name="alert" :size="17" /><p>{{ translate('wholesale_prices_are_off_nobody_buys_by_them_yet') }} <a href="{{ route('admin.settings.features.index') }}">{{ translate('features_of_the_shop') }}</a></p></div>
@endif
<x-k.tabs :items="[
    ['label' => translate('wholesale_groups'), 'href' => route('admin.wholesale.index'), 'active' => $at === 'groups'],
    ['label' => translate('who_asks_to_come_in'), 'href' => route('admin.wholesale.requests.index'), 'count' => $waiting ?: null, 'active' => $at === 'requests'],
    ['label' => translate('what_the_groups_bought'), 'href' => route('admin.wholesale.report'), 'active' => $at === 'report'],
]" />
@if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
