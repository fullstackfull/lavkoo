@php $tabs = ['places' => 'its_places', 'goods' => 'its_products', 'stock' => 'its_stock', 'money' => 'its_money']; @endphp
<x-k.page-header :title="$here->carrier->label()" :subtitle="translate('goods_stock_and_money_of_this_carrier')" :back="route('admin.fulfillment-providers.index')">
    @isset($actions)<x-slot:actions>{{ $actions }}</x-slot:actions>@endisset
</x-k.page-header>
@include('admin-views.fulfillment.partials._account-choice', ['route' => 'admin.fulfillment-providers.desk.' . $open, 'parameters' => ['carrier' => $here->carrier->slug()]])
<x-k.tabs :items="array_map(static fn (string $tab, string $word): array => ['label' => translate($word), 'href' => $here->url($tab), 'active' => $tab === $open], array_keys($tabs), $tabs)" />
