@extends('layouts.admin.app')

@section('title', translate('odoo_what_is_which'))

@php
    $because = ['same_barcode' => translate('odoo_the_same_barcode'), 'same_code' => translate('odoo_the_same_code'), 'same_reference' => translate('odoo_the_same_reference'), 'same_tax_number' => translate('odoo_the_same_tax_number'), 'same_name' => translate('odoo_only_the_same_name'), 'more_than_one' => translate('odoo_several_would_fit'), 'none' => translate('odoo_nothing_fits')];
    $kindOf = fn (string $part): string => \App\Services\Odoo\Engine\Words::domain($parts[$part]->domain()) . ' (' . $parts[$part]->model() . ')';
    $certain = collect($proposals)->where('isCertain', true)->count();
@endphp

@section('content')
    <x-k.area name="odoo" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_what_is_which')" />
        @include('admin-views.odoo.engine._menu')

        @if ($scope === null || $parts === [])
            <x-k.empty scene="rings_apart" :title="translate($scope === null ? 'odoo_no_stream_yet' : 'odoo_no_part_has_anything_to_tie')" :text="translate($scope === null ? 'odoo_no_stream_yet_help' : 'odoo_no_part_has_anything_to_tie_help')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.accounting.odoo.shops.index') }}">{{ translate('odoo_the_shops_and_odoo') }}</a></x-slot:action>
            </x-k.empty>
        @else
            <section class="k-pane k-night k-stage k-knots-head" aria-labelledby="k-knots-name">
                <x-k.scene :name="$proposals === [] ? 'rings' : 'rings_apart'" :height="104" />
                <div>
                    <h2 id="k-knots-name">{{ translate($proposals === [] ? 'odoo_nothing_is_loose_here' : 'odoo_these_belong_to_nothing_yet') }}</h2>
                    <p>{{ translate('odoo_proposals_that_are_certain') }}: <b class="k-num">{{ $certain }}</b> {{ translate('of') }} <b class="k-num">{{ count($proposals) }}</b></p>
                </div>
                <form method="GET" action="{{ route('admin.accounting.odoo.shops.ties.index') }}">
                    <label><span>{{ translate('odoo_a_stream') }}</span><select class="form-select" name="stream">@foreach ($streams as $stream)<option value="{{ $stream['row']->id }}" @selected($scope->id === $stream['row']->id)>{{ sideBySide([$stream['name'], $stream['row']->company_name]) }}</option>@endforeach</select></label>
                    <label><span>{{ translate('odoo_what') }}</span><select class="form-select" name="part">@foreach (array_keys($parts) as $part)<option value="{{ $part }}" @selected($chosen === $part)>{{ $kindOf($part) }}</option>@endforeach</select></label>
                    <label><span>{{ translate('search') }}</span><input class="form-control" type="search" name="search" value="{{ $search }}"></label>
                    <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="search" :size="16" />{{ translate('show') }}</button>
                </form>
            </section>

            @if ($stopped)<div class="k-refused is-told" role="alert"><x-k.icon name="alert" :size="20" /><p>@include('admin-views.odoo.engine._why', ['code' => $stopped])</p></div>@endif

            @if ($proposals !== [])
                <form method="POST" action="{{ route('admin.accounting.odoo.shops.ties.store') }}" class="k-knots">
                    @csrf
                    <input type="hidden" name="stream" value="{{ $scope->id }}"><input type="hidden" name="part" value="{{ $chosen }}">
                    <ul>
                        @foreach ($proposals as $place => $proposal)
                            <li @class(['is-certain' => $proposal->isCertain])>
                                <input type="hidden" name="pairs[{{ $place }}][id]" value="{{ $proposal->local->id }}"><input type="hidden" name="pairs[{{ $place }}][line]" value="{{ $proposal->local->line }}">
                                <label class="k-knots__ours"><input type="checkbox" name="pairs[{{ $place }}][tie]" value="1" @checked($proposal->isCertain)><span><b><bdi>{{ $proposal->localName }}</bdi></b><small><bdi class="k-num">#{{ $proposal->local->id }}</bdi> <bdi>{{ $proposal->local->line }}</bdi></small></span></label>
                                <span class="k-knots__why"><i aria-hidden="true"></i><em>{{ $because[$proposal->because] ?? $proposal->because }}</em></span>
                                <label class="k-knots__theirs">@if ($proposal->remoteName !== '')<b><bdi>{{ $proposal->remoteName }}</bdi></b>@endif<span>{{ translate('odoo_number_in_odoo') }}</span><input class="form-control" type="number" min="1" name="pairs[{{ $place }}][remote]" value="{{ $proposal->remote?->id }}"></label>
                            </li>
                        @endforeach
                    </ul>
                    <div class="k-knots__do"><p>{{ translate('odoo_a_tie_changes_neither_of_the_two') }}</p><button class="k-btn k-btn--primary" type="submit"><x-k.icon name="link" :size="16" />{{ translate('odoo_tie_what_is_ticked') }}</button></div>
                </form>
            @endif

            <section class="k-part" aria-labelledby="k-tied-name">
                <header class="k-part__head"><h2 class="k-part__title" id="k-tied-name">{{ translate('odoo_what_is_tied') }}: <span class="k-num">{{ number_format($tied->total()) }}</span></h2></header>
                @if ($tied->isEmpty())
                    <p class="k-note">{{ translate('odoo_nothing_is_tied_yet') }}</p>
                @else
                    <ul class="k-pairs">
                        @foreach ($tied as $link)
                            <li>
                                <span><bdi class="k-num">#{{ $link->local_id }}</bdi> <bdi>{{ $link->local_line }}</bdi></span><x-k.icon name="link" :size="15" /><span><code dir="ltr">{{ $link->model }}</code> <bdi class="k-num">#{{ $link->remote_id }}</bdi></span>
                                <small>{{ dateForItsReaders($link->created_at, 'j M Y') }}</small>
                                <details><summary><x-k.icon name="unlink" :size="15" />{{ translate('odoo_undo_the_tie') }}</summary>
                                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.ties.destroy', $link->id) }}">@csrf @method('DELETE')<input class="form-control form-control-sm" type="text" name="reason" maxlength="190" required placeholder="{{ translate('reason') }}" aria-label="{{ translate('reason') }}"><button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_undo_the_tie') }}</button></form>
                                </details>
                            </li>
                        @endforeach
                    </ul>
                    <div>{{ $tied->links() }}</div>
                @endif
            </section>
        @endif
    </div>
@endsection
