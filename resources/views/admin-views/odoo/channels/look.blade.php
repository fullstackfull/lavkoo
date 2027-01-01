@php
    use App\Services\Odoo\Channels\InWords;
    use App\Services\Odoo\Channels\MovementGroup;
@endphp
@extends('layouts.admin.app')

@section('title', $name)

@section('content')
    <x-k.area name="settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="$name" :subtitle="translate('nothing_is_written_down_yet')" :back="route('admin.accounting.odoo.settlements.source', $source->id)" :back-label="$source->name">
            @if ($read->canBeTaken())
                <x-slot:actions>
                    <form method="POST" action="{{ route('admin.accounting.odoo.settlements.take', [$source->id, $token]) }}">
                        @csrf
                        <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="check" :size="16" />{{ translate('take_this_statement') }}</button>
                    </form>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        @foreach ($read->refusals as $refusal)
            <p class="k-settle__refusal" role="alert"><x-k.icon name="alert" :size="18" />{{ $refusal }}</p>
        @endforeach

        @foreach ($read->statements as $statement)
            <section class="k-settle__paper">
                <header>
                    <h2 class="k-title"><bdi>{{ $statement->number }}</bdi></h2>
                    <span class="k-muted">{{ dateForItsReaders($statement->from, 'j M Y') }} – {{ dateForItsReaders($statement->until, 'j M Y') }}</span>
                </header>
                <dl class="k-settle__sums">
                    @foreach ($statement->byGroup() as $group => $sum)
                        <div @class(['is-asking' => $group === 'aside'])><dt>{{ $group === 'aside' ? translate('set_aside_until_it_has_a_name') : MovementGroup::from($group)->inWords() }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->toStorage(), $statement->currency) }}</dd></div>
                    @endforeach
                    <div class="is-sum"><dt>{{ translate('owed_by_the_statement') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($statement->payable()->toStorage(), $statement->currency) }}</dd></div>
                    @if ($statement->payableStated !== null)
                        <div @class(['is-asking' => !$statement->agreesWithThePaper()])><dt>{{ translate('total_on_the_paper') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($statement->payableStated, $statement->currency) }}</dd></div>
                    @endif
                </dl>
            </section>
        @endforeach

        @if ($read->unknown !== [])
            <section>
                <h2 class="k-title">{{ translate('labels_without_a_name_yet') }}</h2>
                <p class="k-muted">{{ translate('you_say_what_they_are_after_it_is_taken_and_it_is_kept_for_the_next_files') }}</p>
                <ul class="k-settle__labels">@foreach ($read->unknown as $label => $times)<li><bdi>{{ $label }}</bdi> <span class="k-num">× {{ number_format($times) }}</span></li>@endforeach</ul>
            </section>
        @endif

        <div class="k-settle__sides">
            <section>
                <h2 class="k-title">{{ translate('which_column_was_taken_for_what') }}</h2>
                <dl class="k-settle__columns">
                    @foreach ($read->columns as $field => $column)
                        <div><dt>{{ InWords::column($field) }}</dt><dd><bdi dir="ltr">{{ $column }}</bdi></dd></div>
                    @endforeach
                </dl>
            </section>
            <aside>
                <h2 class="k-title">{{ translate('columns_nothing_was_read_from') }}</h2>
                <ul class="k-settle__labels">@forelse ($read->unused as $column)<li><bdi dir="ltr">{{ $column }}</bdi></li>@empty<li>{{ translate('none') }}</li>@endforelse</ul>
            </aside>
        </div>

        <form class="k-pane k-sheet k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.again', [$source->id, $token]) }}">
            @csrf
            <h2 class="k-title">{{ translate('say_it_otherwise_and_read_the_file_again') }}</h2>
            <div class="k-fields">
                @include('admin-views.odoo.channels._file-fields', ['names' => $told['names'] ?? ($read->canBeTaken() ? [] : ['number' => ''])])
            </div>
            <button class="k-btn k-btn--secondary" type="submit">{{ translate('read_it_again') }}</button>
        </form>
    </div>
@endsection
