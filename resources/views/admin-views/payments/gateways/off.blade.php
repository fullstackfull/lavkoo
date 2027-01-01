@extends('layouts.admin.app')

@section('title', translate('payment_gateways'))

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('payment_gateways')" />
        <section class="k-pane k-pay-off">
            <x-k.scene name="rings_apart" :height="120" />
            <div>
                <h2>{{ translate('the_new_pages_of_the_gateways_are_off') }}</h2>
                <p>{{ translate('while_they_are_off_paying_runs_on_the_settings_it_has_and_nothing_changes') }}</p>
                @unless ($isInstalled)<p class="k-pay-off__why">{{ translate('the_part_that_chooses_the_account_is_not_installed_yet') }}</p>@endunless
                @if ($maySwitch)
                    <form action="{{ route('admin.payments.gateways.switch') }}" method="post">
                        @csrf
                        <input type="hidden" name="on" value="{{ $isOn ? 0 : 1 }}">
                        <x-k.step-up id="switch" action="integration_switch" class="k-pay-sure" />
                        <x-k.button type="submit" :variant="$isOn ? 'secondary' : 'primary'">{{ translate($isOn ? 'switch_these_pages_off' : 'switch_these_pages_on') }}</x-k.button>
                    </form>
                @endif
            </div>
        </section>
    </div>
@endsection
