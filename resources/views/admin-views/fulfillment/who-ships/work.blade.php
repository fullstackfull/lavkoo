@php
    use App\Enums\Fulfillment\HowFarDocumented;
    use App\Enums\Fulfillment\OperationMode;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;

    $mayChange = app(LogisticsRights::class)->may(right: LogisticsRight::Accounts, country: MarketOfAnAccount::of($standing));
    $to = static fn (string $step): string => route('admin.fulfillment-providers.who-ships.work.' . $step, array_filter([$standing->account->provider, $standing->account->id, 'service' => $service]));
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'work'])

        <form method="POST" action="{{ $to('roles') }}" class="k-pane k-night k-stage k-duties">
            @csrf
            <header><h2>{{ translate('what_this_account_does_for_the_shop') }}</h2><p>{{ translate('only_what_its_contract_has_can_be_chosen') }}</p></header>
            <ul>
                @foreach ($roles as $line)
                    @php $role = $line['role']; $isShut = $line['why'] !== null; @endphp
                    <li @class(['is-given' => $line['isGiven'], 'is-shut' => $isShut])>
                        <label><input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->value }}" @checked($line['isGiven']) @disabled(!$mayChange || ($isShut && !$line['isGiven']))> <b>{{ translate($role->labelKey()) }}</b></label>
                        @if ($isShut)
                            <p>{{ $line['why']->text() }} {{ $line['why']->repair() }}</p>
                        @elseif ($line['row']?->is_proved)
                            <p>{{ translate('proved_in_the_contract') }}: <bdi>{{ $line['row']->proof }}</bdi></p>
                        @elseif ($line['evidence'])
                            <p>{{ translate('written_in_its_documents_and_not_proved_on_this_account') }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($mayChange)
                <footer>
                    <x-k.step-up id="k-roles" action="integration_switch" />
                    <x-k.button variant="primary" type="submit">{{ translate('save_its_work') }}</x-k.button>
                    <x-k.button variant="ghost" data-bs-toggle="modal" data-bs-target="#k-prove-role">{{ translate('write_what_the_contract_says') }}</x-k.button>
                </footer>
            @endif
        </form>

        <div class="k-reach">
            <header><h2 class="k-title">{{ translate('how_far_each_operation_may_go') }}</h2><p class="k-note">{{ translate('how_far_each_operation_may_go_help') }}</p></header>
            @foreach ($heaps as $heap)
                @php $open = collect($heap['operations'])->reject(static fn (array $line): bool => $line['mode'] === OperationMode::Closed)->count(); @endphp
                <section id="{{ $heap['heap']->value }}">
                    <div class="k-reach__name">
                        <h3>{{ translate($heap['heap']->labelKey()) }}</h3>
                        <p>{{ translate($heap['heap']->helpKey()) }}</p>
                        <p>{{ translate('open_of_them') }}: <b class="k-num">{{ $open }}</b></p>
                        @if ($mayChange && $open > 0)
                            <form method="POST" action="{{ $to('operations') }}">
                                @csrf
                                @foreach ($heap['operations'] as $line)<input type="hidden" name="modes[{{ $line['operation']->value }}]" value="{{ OperationMode::Closed->value }}">@endforeach
                                <x-k.step-up :id="'k-close-' . $heap['heap']->value" action="integration_switch" />
                                <x-k.button variant="secondary" size="sm" type="submit">{{ translate('close_all_of_these') }}</x-k.button>
                            </form>
                        @endif
                    </div>
                    <form method="POST" action="{{ $to('operations') }}" class="k-pane k-sheet">
                        @csrf
                        @foreach ($heap['operations'] as $line)
                            @php $operation = $line['operation']; @endphp
                            <div class="k-reach__one" role="radiogroup" aria-label="{{ translate($operation->labelKey()) }}">
                                <div>
                                    <b>{{ translate($operation->labelKey()) }}</b>
                                    @if ($line['state'] !== null && $line['state'] !== HowFarDocumented::Documented)<small>{{ translate('documented_' . $line['state']->value) }}</small>@endif
                                </div>
                                <div class="k-segments" data-k-segments>
                                    @foreach ($operation->modes() as $mode)
                                        <label><input type="radio" name="modes[{{ $operation->value }}]" value="{{ $mode->value }}" @checked($line['mode'] === $mode) @disabled(!$mayChange || (!in_array($mode, $line['modes'], true) && $line['mode'] !== $mode))>{{ translate('operation_mode_short_' . $mode->value) }}</label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        @if ($mayChange)
                            <x-k.step-up :id="'k-reach-' . $heap['heap']->value" action="integration_switch" />
                            <x-k.save><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button></x-k.save>
                        @endif
                    </form>
                </section>
            @endforeach
        </div>
    </div>

    @if ($mayChange)
        <x-k.dialog id="k-prove-role" :title="translate('write_what_the_contract_says')" :of="$standing->name()" :lead="translate('what_the_contract_says_chooses_nothing')">
            <form method="POST" action="{{ $to('prove') }}">
                @csrf
                <x-k.field :label="translate('kind_of_work')" for="k-prove-what" required><select class="form-select" id="k-prove-what" name="role">@foreach ($roles as $line)<option value="{{ $line['role']->value }}">{{ translate($line['role']->labelKey()) }}</option>@endforeach</select></x-k.field>
                <x-k.field :label="translate('does_the_contract_have_it')" for="k-prove-has" required><select class="form-select" id="k-prove-has" name="is_proved"><option value="1">{{ translate('yes') }}</option><option value="0">{{ translate('no') }}</option></select></x-k.field>
                <x-k.field :label="translate('where_the_proof_is')" for="k-prove-proof" :hint="translate('where_the_proof_is_help')" required><input class="form-control" id="k-prove-proof" name="proof" maxlength="500" required></x-k.field>
                <x-k.field :label="translate('seen_on')" for="k-prove-on" required><input class="form-control" type="date" id="k-prove-on" name="on" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></x-k.field>
                <div class="k-dialog__foot"><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button></div>
            </form>
        </x-k.dialog>
    @endif
@endsection
