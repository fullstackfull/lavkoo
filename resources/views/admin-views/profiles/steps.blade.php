@php
    use App\Services\Profiles\ProfileSettingWords;
    $__said = static fn ($sheet): int => count($sheet?->live ?? []);
@endphp
@extends('layouts.admin.app')

@section('title', translate('settings_of_a_country_and_of_a_theme'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('settings_of_a_country_and_of_a_theme')" :subtitle="translate('what_they_do_not_say_themselves_is_as_the_shop_says')" :back="route('admin.profiles.settings.show')" :backLabel="translate('look_and_settings')" />

        <div class="k-step-places">
            <x-k.pane :title="translate('countries')" class="k-people__room">
                <ul>
                    @foreach ($countries as $one)
                        <li><a href="{{ route('admin.profiles.settings.show', ['step' => 'country', 'id' => $one['code']]) }}">
                            <b>{{ $one['name'] }}</b>
                            <small>{{ $__said($one['sheet']) ? translate('settings_of_its_own') . ': ' . $__said($one['sheet']) : translate('as_the_shop_says') }}</small>
                            @if ($one['sheet']?->draft !== null)<span class="k-people__state">{{ translate('draft') }}</span>@endif
                            <x-k.icon name="chevron-end" :size="16" />
                        </a></li>
                    @endforeach
                </ul>
            </x-k.pane>
            <x-k.pane :title="translate('themes')" class="k-people__room">
                <ul>
                    @foreach ($themes as $one)
                        <li><a href="{{ route('admin.profiles.settings.show', ['step' => 'theme', 'id' => $one['theme']->id]) }}">
                            <b><bdi>{{ $one['theme']->name }}</bdi></b>
                            <small>{{ $__said($one['sheet']) ? translate('settings_of_its_own') . ': ' . $__said($one['sheet']) : translate('as_the_shop_says') }}</small>
                            @if ($one['sheet']?->draft !== null)<span class="k-people__state">{{ translate('draft') }}</span>@endif
                            @if ($one['seen'])<span class="k-people__state is-shown">{{ translate('customers_see_it') }}</span>@endif
                            <x-k.icon name="chevron-end" :size="16" />
                        </a></li>
                    @endforeach
                </ul>
            </x-k.pane>
        </div>

        <x-k.pane :title="translate('which_step_wins')" class="k-people__room k-step-why" id="which-step-wins">
            <p class="k-step-why__how">{{ translate('the_nearer_step_wins') }}</p>
            <form method="get" action="{{ route('admin.profiles.steps.index') }}#which-step-wins">
                <label>{{ translate('country') }}<select class="form-select" name="country">@foreach ($countries as $one)<option value="{{ $one['code'] }}" @selected($one['code'] === $asked['country'])>{{ $one['name'] }}</option>@endforeach</select></label>
                <label>{{ translate('theme') }}<select class="form-select" name="theme"><option value="">{{ translate('the_one_customers_see_there') }}</option>@foreach ($themes as $one)<option value="{{ $one['theme']->id }}" @selected($one['theme']->id === $asked['theme'])>{{ $one['theme']->name }}</option>@endforeach</select></label>
                <label>{{ translate('type') }}<select class="form-select" name="type"><option value="">{{ translate('no_type') }}</option>@foreach ($types as $id => $name)<option value="{{ $id }}" @selected($id === $asked['type'])>{{ $name }}</option>@endforeach</select></label>
                <label>{{ translate('page_of_somebody') }}<select class="form-select" name="profile"><option value="">{{ translate('nobody') }}</option>@foreach ($people as $one)<option value="{{ $one->id }}" @selected($one->id === $asked['profile'])>{{ $one->displayName() }}</option>@endforeach</select></label>
                <button class="k-btn k-btn--secondary">{{ translate('show_why') }}</button>
            </form>
            @if ($rows === [])
                <x-k.empty icon="check" :title="translate('everything_is_as_it_came')" :text="translate('neither_the_shop_nor_a_step_beneath_it_said_anything_here')" />
            @else
                <div class="k-table-wrap"><table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('setting') }}</th><th>{{ translate('what_holds') }}</th><th>{{ translate('who_said_it') }}</th><th>{{ translate('what_it_wins_over') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="k-cell--grows"><b>{{ ProfileSettingWords::name($row['key']) }}</b><span class="k-table__under">{{ ProfileSettingWords::group($row['group']) }}</span></td>
                                <td><b>{{ ProfileSettingWords::answer($row['key'], $row['value']) }}</b>@if ($row['limited'])<span class="k-table__under">{{ translate('the_shop_does_not_allow_what_was_asked_for') }}</span>@endif</td>
                                <td><span class="k-step-why__from is-{{ $row['from'] }}">{{ ProfileSettingWords::step($row['from']) }}</span></td>
                                <td>@foreach ($row['over'] as $step => $said)<span class="k-step-why__over">{{ ProfileSettingWords::step($step) }}: {{ ProfileSettingWords::answer($row['key'], $said) }}</span>@endforeach</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-k.pane>
    </div>
@endsection
