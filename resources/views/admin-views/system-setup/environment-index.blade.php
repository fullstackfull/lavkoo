@extends('layouts.admin.app')

@section('title', translate('how_the_shop_runs'))

@section('content')
    @php $isDemo = config('app.mode') == 'demo'; @endphp
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('how_the_shop_runs')" />
        @include('admin-views.system-setup.system-settings-inline-menu')

        <form action="{{route('admin.system-setup.environment-setup') }}" method="post" enctype="multipart/form-data" class="k-engine" data-k-bench>
            @csrf
            <div class="k-pane k-sheet">
                <x-k.part :title="translate('two_levers')" :lead="translate('both_work_at_once_for_everybody_who_is_in_the_shop')">
                    <x-k.line kind="middle" :label="translate('when_something_breaks')" for="app_debug">
                        <select name="app_debug" id="app_debug" class="form-select">
                            <option value="false" {{env('APP_DEBUG')==0?'selected':''}}>{{ translate('show_a_calm_page') }}</option>
                            <option value="true" {{env('APP_DEBUG')==1?'selected':''}}>{{ translate('show_the_whole_fault') }}</option>
                        </select>
                        <x-k.choose for="app_debug" look="words" :label="translate('when_something_breaks')">
                            <x-k.choice value="false">{{ translate('show_a_calm_page') }}</x-k.choice>
                            <x-k.choice value="true">{{ translate('show_the_whole_fault') }}</x-k.choice>
                        </x-k.choose>
                    </x-k.line>
                    <p class="k-told k-told--bad" data-k-when="app_debug=true"><x-k.icon name="alert" :size="22" /><span>{{ translate('every_visitor_would_see_the_inside_of_the_shop_with_each_fault_switch_it_back_as_soon_as_you_have_looked') }}</span></p>
                    <x-k.line kind="middle" :label="translate('the_shop_is')" for="app_mode">
                        <select name="app_mode" id="app_mode" class="form-select">
                            @if (!in_array(config('app.mode'), ['live', 'dev'], true))<option value="{{ config('app.mode') }}" selected>{{ config('app.mode') }}</option>@endif
                            <option value="live" {{config('app.mode')=='live'?'selected':''}}>{{ translate('in_business') }}</option>
                            <option value="dev" {{config('app.mode')=='dev'?'selected':''}}>{{ translate('under_construction') }}</option>
                        </select>
                        <x-k.choose for="app_mode" look="words" :label="translate('the_shop_is')">
                            <x-k.choice value="live">{{ translate('in_business') }}</x-k.choice>
                            <x-k.choice value="dev">{{ translate('under_construction') }}</x-k.choice>
                        </x-k.choose>
                    </x-k.line>
                    <p class="k-told" data-k-when="app_mode=dev"><x-k.icon name="code" :size="22" /><span>{{ translate('for_the_technicians_test_answers_and_tools_are_open_not_for_a_shop_that_sells') }}</span></p>
                </x-k.part>
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="{{config('app.mode')!='demo'?'submit':'button'}}" class="k-btn k-btn--primary {{config('app.mode')!='demo'?'':'call-demo-alert'}}">{{ translate('save') }}</button>
                </x-k.save>
            </div>

            <section class="k-pane k-sheet">
                <x-k.part :title="translate('what_was_set_when_the_shop_was_installed')" :lead="translate('only_to_read_whoever_looks_after_the_server_changes_it_there')">
                    @foreach ([
                        ['name_and_address', 'globe', [['app_name', 'name', env('APP_NAME')], ['app_url', 'address', env('APP_URL')]]],
                        ['database', 'database', [
                            ['db_connection', 'kind', $isDemo ? '---' : env('DB_CONNECTION')], ['db_host', 'server', $isDemo ? '---' : env('DB_HOST')],
                            ['db_port', 'port', $isDemo ? '---' : env('DB_PORT')], ['db_database', 'name', $isDemo ? '---' : env('DB_DATABASE')],
                            ['db_username', 'username', $isDemo ? '---' : env('DB_USERNAME')], ['db_password', 'password', env('DB_PASSWORD') ? '••••••••' : ''],
                        ]],
                        ['licence', 'key', [['buyer_username', 'buyer', env('BUYER_USERNAME')], ['purchase_code', 'purchase_code', env('PURCHASE_CODE') ? '••••••••' : '']]],
                    ] as [$group, $icon, $facts])
                        <div class="k-plate-of-facts">
                            <h3><x-k.icon :name="$icon" :size="20" />{{ translate($group) }}</h3>
                            <div>
                                @foreach ($facts as [$name, $label, $value])
                                    <label for="{{ $name }}"><span>{{ translate($label) }}</span><input type="text" id="{{ $name }}" name="{{ $name }}" dir="ltr" value="{{ $value }}" placeholder="{{ translate('nothing_written') }}" readonly></label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    @include('admin-views.system-setup.partials._how-the-keys-are-stored')
                </x-k.part>
            </section>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._environment-setup")
@endsection
