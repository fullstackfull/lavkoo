@php
    use App\Enums\Fulfillment\CarrierEnvironment;
    use App\Enums\Fulfillment\HowAnAccountStands;
    use App\Services\Fulfillment\Centre\PageOfAnAccount;
    use App\Services\Storefront\ProductCountry;

    $accounts = collect($companies)->pluck('accounts')->flatten(1);
    $stands = $accounts->countBy(static fn (array $account): string => $account['stands']->value);
    $working = $accounts->filter(static fn (array $account): bool => $account['stands']->isWorking())->count();
    $toOpen = array_filter($companies, static fn (array $company): bool => $company['branches'] !== []);
@endphp
@extends('layouts.admin.app')

@section('title', translate('who_ships_for_whom'))

@section('content')
    <x-k.area name="dispatch" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('who_ships_for_whom')" :subtitle="translate('who_ships_for_whom_subtitle')" :back="route('admin.fulfillment-providers.index')" :back-label="translate('Fulfillment_Providers')">
            <x-slot:actions>
                <x-k.button variant="secondary" :href="route('admin.fulfillment-providers.who-ships.report')">{{ translate('report_by_company') }}</x-k.button>
                @if ($mayReadRules)<x-k.button variant="secondary" :href="route('admin.fulfillment-providers.who-ships.rules')">{{ translate('rules_of_shipping') }}</x-k.button>@endif
                @if ($mayOpen && $toOpen !== [])<x-k.button variant="primary" icon="plus" data-bs-toggle="modal" data-bs-target="#k-open-account">{{ translate('open_an_account') }}</x-k.button>@endif
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-fleet__stage">
            <div>
                <h2>{{ translate('accounts_at_work') }}</h2>
                <p>{{ translate('the_companies_stand_by_name_and_not_by_preference') }}</p>
            </div>
            <b class="k-num">{{ $working }}</b>
            <dl>
                @foreach ([HowAnAccountStands::Unassigned, HowAnAccountStands::SwitchedOff, HowAnAccountStands::Stopped, HowAnAccountStands::ContractOver] as $how)
                    <div><dt>{{ translate($how->labelKey()) }}</dt><dd class="k-num">{{ $stands[$how->value] ?? 0 }}</dd></div>
                @endforeach
            </dl>
        </section>

        <ul class="k-fleet">
            @foreach ($companies as $company)
                <li id="company-{{ $company['code'] }}">
                    <div class="k-fleet__who">
                        <h2><bdi>{{ $company['label'] }}</bdi></h2>
                        @if ($company['role'] !== '')<p>{{ translate('provider_role_' . $company['role']) }}</p>@endif
                    </div>
                    @if ($company['accounts'] === [])
                        <p class="k-fleet__none"><b>{{ translate('account_stands_unassigned') }}</b>{{ translate('this_company_has_no_account_yet') }}</p>
                    @else
                        <ul class="k-fleet__accounts">
                            @foreach ($company['accounts'] as $account)
                                @php
                                    $standing = $account['standing'];
                                    $at = [$company['code'], $standing->account->id];
                                @endphp
                                <li @class(['is-joined' => $account['stands']->isWorking()])>
                                    @include('admin-views.fulfillment.partials._rings', ['joined' => $account['stands']->isWorking()])
                                    <div>
                                        <h3><a href="{{ PageOfAnAccount::address($standing) }}"><bdi>{{ $standing->name() }}</bdi></a></h3>
                                        <p class="k-fleet__marks">
                                            <x-k.badge :tone="$account['stands']->tone()">{{ translate($account['stands']->labelKey()) }}</x-k.badge>
                                            @if ($standing->row)<span>{{ translate($standing->row->environment->labelKey()) }}</span>@endif
                                            <span>{{ $account['market'] ? ProductCountry::label(country: $account['market']) : translate('of_no_single_market') }}</span>
                                        </p>
                                        <p class="k-fleet__work">{{ $account['roles'] === [] ? translate($standing->stoodBefore ? 'goes_on_by_its_own_settings' : 'nothing_was_given_to_it_yet') : sideBySide(array_map(translate(...), $account['roles'])) }}</p>
                                    </div>
                                    <nav aria-label="{{ $standing->name() }}">
                                        <a class="k-link" href="{{ route('admin.fulfillment-providers.who-ships.work', $at) }}">{{ translate('what_it_does') }}</a>
                                        <a class="k-link" href="{{ route('admin.fulfillment-providers.who-ships.roads', $at) }}">{{ translate('where_it_ships') }}</a>
                                    </nav>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    @if ($mayOpen && $toOpen !== [])
        <x-k.dialog id="k-open-account" :title="translate('open_an_account')" :lead="translate('a_new_account_is_closed_and_has_no_work')">
            <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.store') }}" autocomplete="off">
                @csrf
                <x-k.field :label="translate('company_and_branch')" for="k-open-branch" :error="$errors->first('branch')" required>
                    <select class="form-select" id="k-open-branch" name="branch" required>
                        <option value="">{{ translate('choose_one') }}</option>
                        @foreach ($toOpen as $company)
                            <optgroup label="{{ $company['label'] }}">
                                @foreach ($company['branches'] as $branch)
                                    @php $value = $company['code'] . ':' . $branch->code; @endphp
                                    <option value="{{ $value }}" @selected(old('branch') === $value)>{{ $company['label'] }} ({{ translateIfKnown($branch->labelKey) }})</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('name_of_the_account')" for="k-open-name" :hint="translate('name_of_the_account_help')" :error="$errors->first('name')" required><input class="form-control" id="k-open-name" name="name" maxlength="120" required value="{{ old('name') }}"></x-k.field>
                <x-k.field :label="translate('environment')" for="k-open-environment" :error="$errors->first('environment')" required>
                    <select class="form-select" id="k-open-environment" name="environment">@foreach (CarrierEnvironment::cases() as $environment)<option value="{{ $environment->value }}" @selected(old('environment') === $environment->value)>{{ translate($environment->labelKey()) }}</option>@endforeach</select>
                </x-k.field>
                <x-k.field :label="translate('shop_of_the_account')" for="k-open-market" :error="$errors->first('storefront_country')">
                    <select class="form-select" id="k-open-market" name="storefront_country"><option value="">{{ translate('of_no_single_market') }}</option>@foreach (ProductCountry::offered() as $market)<option value="{{ $market }}" @selected(old('storefront_country') === $market)>{{ ProductCountry::label(country: $market) }}</option>@endforeach</select>
                </x-k.field>
                <x-k.step-up id="k-open" action="credential_change" />
                <div class="k-dialog__foot"><x-k.button variant="primary" type="submit">{{ translate('open_an_account') }}</x-k.button></div>
            </form>
        </x-k.dialog>
    @endif
@endsection
