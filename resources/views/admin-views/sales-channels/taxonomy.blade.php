@extends('layouts.admin.app')

@section('title', translate('Channel_Taxonomy'))

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Channel_Taxonomy')" :subtitle="translate('channel_taxonomy_subtitle')">
            <x-slot:actions>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.sales-channels.index') }}">{{ translate('Channels_Hub') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        {{-- A screen whose rows are not being read has to say so: recording a mapping changes nothing until the reading is switched on. --}}
        @if ($isRead)
            <div class="alert alert-secondary fs-12 py-2" role="note">{{ translate('channel_taxonomy_is_being_read') }}</div>
        @else
            <div class="alert alert-warning fs-12 py-2" role="note">{{ translate('channel_taxonomy_is_not_being_read') }}</div>
        @endif

        <x-k.card :title="translate('record_a_mapping')" class="mb-3">
            <p class="fs-12">{{ translate('channel_taxonomy_record_help') }} {{ translate('a_channel_that_takes_a_brand_by_name_help') }}</p>
            <form method="POST" action="{{ route('admin.sales-channels.taxonomy.store') }}" class="row g-2 align-items-end">@csrf
                <div class="col-md-2">
                    <label class="form-label fs-12" for="taxonomy-channel">{{ translate('channel') }}<span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm" id="taxonomy-channel" name="channel" required>
                        @foreach ($channels as $channel)
                            <option value="{{ $channel->value }}" @selected(old('channel') === $channel->value)>{{ translate($channel->labelKey()) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fs-12" for="taxonomy-kind">{{ translate('kind') }}<span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm" id="taxonomy-kind" name="kind" required>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ translate('channel_taxonomy_kind_' . $kind) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fs-12" for="taxonomy-market">{{ translate('market') }}</label>
                    <select class="form-select form-select-sm" id="taxonomy-market" name="market">
                        <option value="">{{ translate('every_market') }}</option>
                        @foreach ($markets as $market)
                            <option value="{{ $market }}" @selected(old('market') === $market)>{{ $market }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fs-12" for="taxonomy-local-id">{{ translate('our_id') }}<span class="text-danger">*</span></label>
                    <input class="form-control form-control-sm" id="taxonomy-local-id" name="local_id" type="text" maxlength="64" value="{{ old('local_id') }}" required>
                </div>
                @if ($typeChoices !== [])
                    <div class="col-md-4">
                        <label class="form-label fs-12" for="taxonomy-remote-type">{{ translate('the_channels_product_type') }}</label>
                        <select class="form-select form-select-sm" id="taxonomy-remote-type" name="remote_type">
                            <option value="">{{ translate('choose_the_channels_product_type') }}</option>
                            @foreach ($typeChoices as $accountNames => $types)
                                <optgroup label="{{ $accountNames }}">
                                    @foreach ($types as $value => $name)
                                        <option value="{{ $value }}" @selected((string) old('remote_type') === (string) $value)>{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-md-2">
                    <label class="form-label fs-12" for="taxonomy-remote-id">{{ translate('their_id') }}@if ($typeChoices === [])<span class="text-danger">*</span>@endif</label>
                    <input class="form-control form-control-sm" id="taxonomy-remote-id" name="remote_id" type="text" maxlength="191" value="{{ old('remote_id') }}" @required($typeChoices === [])>
                </div>
                <div class="col-md-2">
                    <label class="form-label fs-12" for="taxonomy-remote-label">{{ translate('their_name_for_it') }}</label>
                    <input class="form-control form-control-sm" id="taxonomy-remote-label" name="remote_label" type="text" maxlength="191" value="{{ old('remote_label') }}">
                </div>
                <div class="col-12">
                    @foreach ($errors->taxonomy->all() as $message)
                        <div class="text-danger fs-12">{{ $message }}</div>
                    @endforeach
                    <button class="btn btn-primary btn-sm mt-2" type="submit">{{ translate('record') }}</button>
                </div>
            </form>
        </x-k.card>

        @if ($typeLists !== [])
            <x-k.card :title="translate('the_channels_own_product_types')" class="mb-3">
                <p class="fs-12">{{ translate('the_channels_own_product_types_help') }}</p>
                @foreach ($typeLists as $row)
                    @include('admin-views.sales-channels.partials._product-type-list', $row)
                @endforeach
            </x-k.card>
        @endif

        <x-k.card :title="translate('recorded_mappings')" :padded="false">
            <form method="GET" action="{{ route('admin.sales-channels.taxonomy.index') }}" class="row g-2 align-items-end p-3">
                <div class="col-md-3">
                    <label class="form-label fs-12" for="filter-channel">{{ translate('channel') }}</label>
                    <select class="form-select form-select-sm" id="filter-channel" name="channel">
                        <option value="">{{ translate('all') }}</option>
                        @foreach ($channels as $channel)
                            <option value="{{ $channel->value }}" @selected($filters['channel'] === $channel->value)>{{ translate($channel->labelKey()) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fs-12" for="filter-kind">{{ translate('kind') }}</label>
                    <select class="form-select form-select-sm" id="filter-kind" name="kind">
                        <option value="">{{ translate('all') }}</option>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind }}" @selected($filters['kind'] === $kind)>{{ translate('channel_taxonomy_kind_' . $kind) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-outline-secondary btn-sm" type="submit">{{ translate('filter') }}</button>
                </div>
            </form>
            <div class="k-table-wrap table-responsive">
                <table class="k-table">
                    <thead><tr>
                        <th>{{ translate('channel') }}</th><th>{{ translate('kind') }}</th><th>{{ translate('market') }}</th>
                        <th>{{ translate('our_id') }}</th><th>{{ translate('their_id') }}</th><th>{{ translate('their_name_for_it') }}</th><th>{{ translate('actions') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ $row->channel }}</td>
                            <td>{{ translate('channel_taxonomy_kind_' . $row->kind) }}</td>
                            <td>{{ $row->market === $everyMarket ? translate('every_market') : $row->market }}</td>
                            <td>{{ $row->local_id }}</td>
                            <td>{{ $row->remote_id }}</td>
                            <td>{{ $row->remote_label ?? '—' }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.sales-channels.taxonomy.forget', $row->id) }}">@csrf
                                    <button class="btn btn-outline-danger btn-sm" type="submit">{{ translate('forget') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7">
                            <x-k.empty icon="settings" :title="translate('no_taxonomy_mappings_yet')" :text="translate('no_taxonomy_mappings_yet_help')" />
                        </td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-k.card>
    </div>
@endsection
