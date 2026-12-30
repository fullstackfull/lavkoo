@extends('layouts.admin.app')

@section('title', translate('Channel_Taxonomy'))

@section('content')
    @use('App\Services\Storefront\StorefrontChoice')
    <x-k.area name="channels" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Channel_Taxonomy')" :subtitle="translate('channel_taxonomy_subtitle')" />
        @include('admin-views.sales-channels.partials._way', ['here' => 'taxonomy'])

        {{-- A screen whose rows are not being read has to say so: recording a mapping changes nothing until the reading is switched on. --}}
        @if ($isRead)
            <x-k.word tone="good">{{ translate('channel_taxonomy_is_being_read') }}</x-k.word>
        @else
            <x-k.word tone="warning">{{ translate('channel_taxonomy_is_not_being_read') }}</x-k.word>
        @endif

        <form method="POST" action="{{ route('admin.sales-channels.taxonomy.store') }}" class="k-splice" aria-labelledby="splice-title">@csrf
            <header>
                <h2 id="splice-title">{{ translate('record_a_mapping') }}</h2>
                <p>{{ count($markets) > 1 ? translate('channel_taxonomy_record_help') : translate('channel_taxonomy_record_help_of_one_country') }}</p>
                @foreach ($errors->taxonomy->all() as $message)<p class="k-splice__wrong" role="alert">{{ $message }}</p>@endforeach
            </header>
            <div class="k-splice__end is-ours">
                <h3>{{ translate('our_shop') }}</h3>
                <x-k.field :label="translate('kind')" for="taxonomy-kind" required>
                    <select class="form-select" id="taxonomy-kind" name="kind" required>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ translate('channel_taxonomy_kind_' . $kind) }}</option>
                        @endforeach
                    </select>
                </x-k.field>
                <div class="k-seeker" data-k-ourname="{{ json_encode(array_map(static fn (array $names): array => array_map(null, array_keys($names), array_values($names)), $ourNames)) }}" data-k-none="{{ translate('nothing_by_this_name') }}" hidden>
                    <x-k.field :label="translate('name_of_our_brand_or_category')" for="taxonomy-local-name">
                        <input class="form-control" id="taxonomy-local-name" type="search" autocomplete="off" dir="auto">
                    </x-k.field>
                    <div class="k-seeker__found" aria-live="polite"></div>
                </div>
                <x-k.field :label="translate('our_id')" for="taxonomy-local-id" required :help="translate('the_number_of_our_brand_or_category')">
                    <input class="form-control" id="taxonomy-local-id" name="local_id" type="text" maxlength="64" value="{{ old('local_id') }}" required>
                </x-k.field>
                @if (count($markets) > 1)
                    <x-k.field :label="translate('market')" for="taxonomy-market">
                        <select class="form-select" id="taxonomy-market" name="market">
                            <option value="">{{ translate('every_market') }}</option>
                            @foreach ($markets as $market)
                                <option value="{{ $market }}" @selected(old('market') === $market)>{{ StorefrontChoice::nameOf(country: $market) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                @endif
            </div>
            <i aria-hidden="true"></i>
            <div class="k-splice__end">
                <h3>{{ translate('at_the_channel') }}</h3>
                <x-k.field :label="translate('channel')" for="taxonomy-channel" required>
                    <select class="form-select" id="taxonomy-channel" name="channel" required>
                        @foreach ($channels as $channel)
                            <option value="{{ $channel->value }}" @selected(old('channel') === $channel->value)>{{ translate($channel->labelKey()) }}</option>
                        @endforeach
                    </select>
                </x-k.field>
                @if ($typeChoices !== [])
                    <x-k.field :label="translate('the_channels_product_type')" for="taxonomy-remote-type">
                        <select class="form-select" id="taxonomy-remote-type" name="remote_type">
                            <option value="">{{ translate('choose_the_channels_product_type') }}</option>
                            @foreach ($typeChoices as $accountNames => $types)
                                <optgroup label="{{ $accountNames }}">
                                    @foreach ($types as $value => $name)
                                        <option value="{{ $value }}" @selected((string) old('remote_type') === (string) $value)>{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </x-k.field>
                @endif
                <x-k.field :label="translate('their_id')" for="taxonomy-remote-id" :required="$typeChoices === []" :help="translate('a_channel_that_takes_a_brand_by_name_help')">
                    <input class="form-control" id="taxonomy-remote-id" name="remote_id" type="text" maxlength="191" value="{{ old('remote_id') }}" @required($typeChoices === [])>
                </x-k.field>
                <x-k.field :label="translate('their_name_for_it')" for="taxonomy-remote-label">
                    <input class="form-control" id="taxonomy-remote-label" name="remote_label" type="text" maxlength="191" value="{{ old('remote_label') }}">
                </x-k.field>
            </div>
            <x-k.button type="submit" variant="primary" icon="link">{{ translate('record') }}</x-k.button>
        </form>

        @if ($typeLists !== [])
            <section class="k-theirlists">
                <h2>{{ translate('the_channels_own_product_types') }}</h2>
                <p>{{ translate('the_channels_own_product_types_help') }}</p>
                @foreach ($typeLists as $row)
                    @include('admin-views.sales-channels.partials._product-type-list', $row)
                @endforeach
            </section>
        @endif

        <section class="k-spliced" aria-labelledby="spliced-title">
            <h2 id="spliced-title">{{ translate('recorded_mappings') }}</h2>
            <form method="GET" action="{{ route('admin.sales-channels.taxonomy.index') }}" class="k-sift k-sift--open">
                <div class="k-sift__first">
                    <select class="form-select" id="filter-channel" name="channel" aria-label="{{ translate('channel') }}">
                        <option value="">{{ translate('all_channels') }}</option>
                        @foreach ($channels as $channel)
                            <option value="{{ $channel->value }}" @selected($filters['channel'] === $channel->value)>{{ translate($channel->labelKey()) }}</option>
                        @endforeach
                    </select>
                    <select class="form-select" id="filter-kind" name="kind" aria-label="{{ translate('kind') }}">
                        <option value="">{{ translate('both_kinds') }}</option>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind }}" @selected($filters['kind'] === $kind)>{{ translate('channel_taxonomy_kind_' . $kind) }}</option>
                        @endforeach
                    </select>
                    <x-k.button type="submit">{{ translate('filter') }}</x-k.button>
                    @if (array_filter($filters))<a class="k-sift__none" href="{{ route('admin.sales-channels.taxonomy.index') }}">{{ translate('reset') }}</a>@endif
                </div>
            </form>
            @if ($rows->isEmpty())
                <x-k.empty scene="rings_apart" :title="translate('no_taxonomy_mappings_yet')" :text="translate('no_taxonomy_mappings_yet_help')" />
            @endif
            @foreach ($rows->groupBy('channel') as $channelCode => $threads)
                <section>
                    <h3><span>{{ translate('our_shop') }}</span><span>{{ collect($channels)->contains('value', $channelCode) ? translate(collect($channels)->firstWhere('value', $channelCode)->labelKey()) : $channelCode }}</span></h3>
                    <ul>
                        @foreach ($threads as $row)
                            <li @class(['is-brand' => $row->kind === 'brand'])>
                                <div>
                                    <b><bdi>{{ $ourNames[$row->kind][$row->local_id] ?? translate('no_longer_in_our_shop') }}</bdi></b>
                                    <small>{{ translate('channel_taxonomy_kind_' . $row->kind) }}, {{ translate('our_id') }}: <bdi>{{ $row->local_id }}</bdi></small>
                                </div>
                                <p>@if ($row->market !== $everyMarket)<span><x-k.flag :market="$row->market" />{{ StorefrontChoice::nameOf(country: $row->market) }}</span>@elseif (count($markets) > 1)<span>{{ translate('every_market') }}</span>@endif</p>
                                <div>
                                    <b><bdi>{{ $row->remote_label ?? $row->remote_id }}</bdi></b>
                                    @if ($row->remote_label)<small>{{ translate('their_id') }}: <bdi>{{ $row->remote_id }}</bdi></small>@endif
                                </div>
                                <form method="POST" action="{{ route('admin.sales-channels.taxonomy.forget', $row->id) }}" data-k-asks="{{ translate('forget_this_match_confirm') }}">@csrf<x-k.button type="submit" variant="ghost" size="sm" icon="unlink">{{ translate('forget') }}</x-k.button></form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </section>
    </div>
@endsection
