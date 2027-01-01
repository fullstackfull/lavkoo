@switch($stop->level)
    @case('everything'){{ translate('odoo_everything_is_stopped') }}@break
    @case('direction'){{ translate($stop->of === 'to_odoo' ? 'odoo_everything_that_is_written_there' : 'odoo_everything_that_is_read_there') }}@break
    @case('domain'){{ \App\Services\Odoo\Engine\Words::domain($stop->of) }}@break
    @case('country'){{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $stop->of) }}@break
    @case('account'){{ translate('odoo_a_connection') }}: <bdi>{{ \App\Models\SalesChannelAccount::query()->withoutGlobalScopes()->whereKey((int) $stop->of)->value('name') ?? '#' . $stop->of }}</bdi>@break
    @case('scope'){{ translate('odoo_a_stream') }}: <bdi>{{ \App\Models\Odoo\OdooScopeRow::query()->whereKey((int) $stop->of)->value('company_name') ?? '#' . $stop->of }}</bdi>@break
    @default{{ translate('odoo_a_company') }}: <bdi class="k-num">#{{ \Illuminate\Support\Str::afterLast($stop->of, ':') }}</bdi>
@endswitch
