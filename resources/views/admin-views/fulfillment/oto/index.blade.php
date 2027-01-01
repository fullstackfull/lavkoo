@extends('layouts.admin.app')

@section('title', translate('oto_accounts'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid k-oto">
        <x-k.page-header :title="translate('oto_accounts')" :subtitle="translate('provider_role_shipping_platform')" :back="route('admin.fulfillment-providers.index')">
            <x-slot:actions>
                @if ($takesParcels)
                    <x-k.button icon="truck" :href="route('admin.fulfillment-providers.fulfillments.index', ['provider' => 'oto'])">{{ translate('all_provider_fulfillments') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @if ($accounts->isNotEmpty())
            <x-k.attention :items="$attention" />
        @endif

        <div class="k-harbour">
            @foreach ($accounts as $account)
                @php $works = $account->enabled && $account->checked_at && $account->last_error_message === null; @endphp
                <article @class(['k-harbour__one', 'is-joined' => $works])>
                    <header>
                        @include('admin-views.fulfillment.partials._rings', ['joined' => $works])
                        <h2><bdi>{{ $account->name }}</bdi></h2>
                        <p>{{ translate($account->environment->labelKey()) }}</p>
                        <p class="k-harbour__state"><b>{{ translate($account->enabled ? 'enabled' : 'Disabled') }}</b><span>{{ $account->package_name ?? translate('oto_plan_is_not_known_yet') }}</span></p>
                    </header>
                    @if ($account->last_error_message)
                        <p class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span><b>{{ $account->last_error_code }}</b><span>{{ $account->last_error_message }}</span></span></p>
                    @endif
                    <dl class="k-harbour__facts">
                        <div><dt>{{ translate('country') }}</dt><dd>{{ $account->country ?: '—' }}</dd></div>
                        <div><dt>{{ translate('last_checked') }}</dt><dd>{{ $account->checked_at?->diffForHumans() ?? translate('never') }}</dd></div>
                    </dl>
                    <footer><x-k.button variant="secondary" icon="settings" :href="route('admin.fulfillment-providers.oto.show', $account->id)">{{ translate('settings') }}</x-k.button></footer>
                </article>
            @endforeach
        </div>

        @if ($accounts->isEmpty())
            <x-k.empty scene="rings_link" :title="translate('oto_no_account_yet')" :text="translate('oto_no_account_yet_help')" />
        @endif

        <form method="POST" action="{{ route('admin.fulfillment-providers.oto.store') }}" class="k-pane k-sheet" autocomplete="off">@csrf
            <x-k.part :title="translate('oto_add_an_account')" :lead="translate('oto_add_an_account_help')">
                <x-k.line :label="translate('name')" for="oto-name" required><input class="form-control" id="oto-name" name="name" maxlength="120" required value="{{ old('name') }}"></x-k.line>
                <x-k.line :label="translate('oto_environment')" for="oto-environment" :hint="translate('oto_environment_help')" required>
                    <select class="form-control" id="oto-environment" name="environment">
                        @foreach (\App\Services\Fulfillment\Providers\Oto\OtoEnvironment::cases() as $environment)<option value="{{ $environment->value }}" @selected(old('environment') === $environment->value)>{{ translate($environment->labelKey()) }}</option>@endforeach
                    </select>
                </x-k.line>
                <x-k.line :label="translate('country')" for="oto-country" :hint="translate('oto_country_help')" required><input class="form-control" id="oto-country" name="country" maxlength="2" dir="ltr" required value="{{ old('country') }}"></x-k.line>
            </x-k.part>
            @if ($errors->any())<p class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span>@foreach ($errors->all() as $error)<b>{{ $error }}</b>@endforeach</span></p>@endif
            <x-k.step-up id="oto-open" action="credential_change" />
            <x-k.save :making="true"><button class="btn btn-primary" type="submit">{{ translate('oto_add_an_account') }}</button></x-k.save>
        </form>
    </div>
@endsection
