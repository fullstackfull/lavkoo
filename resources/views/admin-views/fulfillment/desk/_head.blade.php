@php
    $tabs = ['places' => 'its_places', 'goods' => 'its_products', 'stock' => 'its_stock', 'money' => 'its_money'] + ($here->desk->takes_statements ? ['statements' => 'its_statements'] : []);
    $tabs = config('carrier_desks.' . $here->provider()) === null ? array_diff_key($tabs, ['goods' => 0, 'stock' => 0]) : $tabs;
@endphp
<x-k.page-header :title="$here->carrier->label()" :subtitle="translate('goods_stock_and_money_of_this_carrier')" :back="$here->back()">
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
</x-k.page-header>
@if (count($accountChoices = $here->choices($open)) > 1)
    <x-k.way class="k-lane" :label="translate('whose_account')">
        @foreach ($accountChoices as $choice)
            <x-k.way-to :href="$choice['href']" :open="$choice['is_open']">@if ($choice['country'] === '')<x-k.icon name="globe" :size="16" />@else<x-k.flag :market="$choice['country']" />@endif{{ $choice['name'] }}</x-k.way-to>
        @endforeach
    </x-k.way>
@endif
<x-k.tabs :items="array_map(static fn (string $tab, string $word): array => ['label' => translate($word), 'href' => $here->url($tab), 'active' => $tab === $open], array_keys($tabs), $tabs)" />
