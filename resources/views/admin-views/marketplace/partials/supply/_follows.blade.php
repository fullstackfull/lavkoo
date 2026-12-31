@use('App\Services\Marketplace\Batches\BatchesFollowTheStock')
{{-- Says that the figures of the page are records a sale does not change, for as long as nobody switched it on. $off says it for this page. --}}
@if (!app(BatchesFollowTheStock::class)->isOn())
    <x-k.word tone="warning">
        <b>{{ translate('these_are_records') }}</b>
        <span>{{ translate($off) }}</span>
        <a class="k-link" href="{{ route('admin.settings.policies.group', ['group' => 'inventory']) }}">{{ translate('let_them_follow_the_sales') }}</a>
    </x-k.word>
@endif
