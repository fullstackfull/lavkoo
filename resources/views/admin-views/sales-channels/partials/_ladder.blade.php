{{-- The activation ladder as a stair: eight steps, each with what it needs, what stops it and who approved it. One step lies open at a time; without the script all of them do.
     Expects $account, $rungs (list<LadderRung>), $extraScopes, $labels. --}}
@use('App\Enums\SalesChannels\IntegrationCapability')
@php
    $signs = [
        IntegrationCapability::ConnectionTest->value => 'plug',
        IntegrationCapability::ReadOnlySync->value => 'eye',
        IntegrationCapability::ProductSync->value => 'tag',
        IntegrationCapability::InventoryPublishing->value => 'layers',
        IntegrationCapability::PricePublishing->value => 'coins',
        IntegrationCapability::OrderImport->value => 'orders',
        IntegrationCapability::FulfillmentDispatch->value => 'truck',
        IntegrationCapability::FinancialReconciliation->value => 'receipt',
    ];
    $whoAndWhen = static fn (array $approval): string => implode(', ', array_filter([$approval['by'] ?? null, isset($approval['at']) ? dateForItsReaders(date: $approval['at'], format: 'j F Y, H:i') : null]));
    $openStep = collect($rungs)->first(fn ($rung) => $errors->hasBag('capability_' . $rung->capability->value) || $errors->hasBag('approval_' . $rung->capability->value))
        ?? collect($rungs)->firstWhere('held', false) ?? collect($rungs)->last();
@endphp
<x-k.part :title="translate('activation_ladder')" :lead="translate('activation_ladder_help')">
    @unless ($account->enabled)
        <x-k.word class="mb-3">{{ translate('account_is_disabled_nothing_is_sent') }}</x-k.word>
    @endunless

    <ol class="k-climb" data-k-climb>
        @foreach ($rungs as $rung)
            <li style="--k-height: {{ $loop->iteration }}">
                <a href="#capability-{{ $rung->capability->value }}" @class(['is-held' => $rung->held, 'is-stopped' => ! $rung->held && $rung->blocker, 'is-chosen' => $rung === $openStep])>
                    <span aria-hidden="true"><x-k.icon :name="$signs[$rung->capability->value] ?? 'bolt'" :size="22" /></span>
                    <b>{{ translate($rung->capability->labelKey()) }}</b>
                    <small>{{ $rung->held ? translate('switched_on') : translate('switched_off') }}</small>
                </a>
            </li>
        @endforeach
    </ol>

    @foreach ($rungs as $rung)
        @php
            $capability = $rung->capability;
            $bag = 'capability_' . $capability->value;
            $approvalBag = 'approval_' . $capability->value;
            $reasonField = 'reason-' . $capability->value;
            $dependentNames = collect($rung->dependents)->map(fn ($dependent) => translate($dependent->labelKey()))->implode(', ');
            $switchOffQuestion = translate('switch_off_confirm') . ($dependentNames === '' ? '' : ' ' . translate('this_also_switches_off') . ': ' . $dependentNames);
        @endphp
        <article id="capability-{{ $capability->value }}" @class(['k-landing', 'is-shown' => $rung === $openStep])>
            <div>
                <h3>{{ translate($capability->labelKey()) }}</h3>
                @if ($rung->needsApproval())<p class="k-landing__heavy">{{ translate('changes_things_at_the_channel') }}</p>@endif
                <p>{{ $labels->capabilityHelp($capability) }}</p>
                <p class="k-landing__needs">{{ translate('requires') }}:
                    @forelse ($rung->requires as $need)
                        <span @class(['is-held' => $need['held']])>{{ translate($need['capability']->labelKey()) }}</span>
                    @empty
                        {{ translate('nothing_else') }}
                    @endforelse
                </p>
                @if ($dependentNames !== '' && $rung->held)
                    <p>{{ translate('this_also_switches_off') }}: {{ $dependentNames }}</p>
                @endif
            </div>
            <div class="k-landing__do">
                @if (!$rung->held && $rung->blocker)
                    <x-k.word tone="warning">{{ translate('cannot_be_switched_on_yet') }}: {{ $labels->ladderBlocker($rung->blocker) }}@if ($rung->blockerDetail) <bdi>({{ $rung->blockerDetail }})</bdi>@endif</x-k.word>
                @endif
                @if ($rung->held && $rung->needsApproval())
                    @if ($rung->approval)
                        <x-k.word tone="good">{{ translate('approved') }}: {{ $whoAndWhen($rung->approval) }}@if ($rung->approval['reason'])<br>{{ translate('reason') }}: <bdi>{{ $rung->approval['reason'] }}</bdi>@endif</x-k.word>
                    @else
                        <x-k.word tone="danger">{{ translate('approval_missing_writes_of_this_kind_are_refused') }}</x-k.word>
                    @endif
                @endif
                @if (!$rung->held)
                    <form method="POST" action="{{ route('admin.sales-channels.accounts.capability', ['account' => $account, 'capability' => $capability->value, 'action' => 'enable']) }}">@csrf
                        @if ($rung->needsApproval())
                            <x-k.field :label="translate('approval_reason')" :for="$reasonField" required :error="$errors->getBag($bag)->has('approval_reason') ? $errors->getBag($bag)->first('approval_reason') : null">
                                <textarea class="form-control" id="{{ $reasonField }}" name="approval_reason" rows="2" minlength="5" maxlength="500" required>{{ $errors->hasBag($bag) ? old('approval_reason') : '' }}</textarea>
                            </x-k.field>
                        @endif
                        <x-k.step-up :id="$reasonField . '-on'" action="integration_switch" :words="!$rung->needsApproval()" />
                        <button class="k-btn k-btn--primary" type="submit" @disabled(!$rung->canSwitchOn())>{{ translate($rung->needsApproval() ? 'approve_and_switch_on' : 'switch_on') }}</button>
                    </form>
                @else
                    @if ($rung->needsApproval())
                        @if ($rung->approval)
                            <form method="POST" action="{{ route('admin.sales-channels.accounts.approval', ['account' => $account, 'scope' => $capability->value, 'action' => 'revoke']) }}" onsubmit="return confirm(@js(translate('withdraw_approval_confirm')))">@csrf
                                <x-k.step-up :id="$reasonField . '-withdraw'" action="integration_switch" />
                                <x-k.button type="submit">{{ translate('withdraw_approval') }}</x-k.button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.sales-channels.accounts.approval', ['account' => $account, 'scope' => $capability->value, 'action' => 'approve']) }}">@csrf
                                <x-k.field :label="translate('approval_reason')" :for="$reasonField . '-again'" required :error="$errors->getBag($approvalBag)->has('approval_reason') ? $errors->getBag($approvalBag)->first('approval_reason') : null">
                                    <textarea class="form-control" id="{{ $reasonField }}-again" name="approval_reason" rows="2" minlength="5" maxlength="500" required>{{ $errors->hasBag($approvalBag) ? old('approval_reason') : '' }}</textarea>
                                </x-k.field>
                                <x-k.step-up :id="$reasonField . '-again'" action="integration_switch" :words="false" />
                                <x-k.button type="submit" variant="primary">{{ translate('approve_again') }}</x-k.button>
                            </form>
                        @endif
                    @endif
                    <form method="POST" action="{{ route('admin.sales-channels.accounts.capability', ['account' => $account, 'capability' => $capability->value, 'action' => 'disable']) }}"
                          onsubmit="return confirm(@js($switchOffQuestion))">@csrf
                        <x-k.step-up :id="$reasonField . '-off'" action="integration_switch" />
                        <x-k.button type="submit">{{ translate('switch_off') }}</x-k.button>
                    </form>
                @endif
            </div>
        </article>
    @endforeach
</x-k.part>

@if ($extraScopes !== [])
<x-k.part :title="translate('other_approvals')" :lead="translate('other_approvals_help')">
    <div class="k-seals">
        @foreach ($extraScopes as $scope => $approval)
            <article @class(['k-sealed', 'is-given' => $approval])>
                <h3>{{ $labels->approvalScope($scope) }}</h3>
                <p>{{ $labels->approvalScopeHelp($scope) }}</p>
                <p class="k-sealed__said">{{ $approval ? translate('approved') : translate('not_approved') }}@if ($approval): {{ $whoAndWhen($approval) }}@endif</p>
                @if ($approval)
                    @if ($approval['reason'])<p>{{ translate('reason') }}: <bdi>{{ $approval['reason'] }}</bdi></p>@endif
                    <form method="POST" action="{{ route('admin.sales-channels.accounts.approval', ['account' => $account, 'scope' => $scope, 'action' => 'revoke']) }}" onsubmit="return confirm(@js(translate('withdraw_approval_confirm')))">@csrf
                        <x-k.step-up :id="'withdraw-' . $scope" action="integration_switch" />
                        <x-k.button type="submit">{{ translate('withdraw_approval') }}</x-k.button>
                    </form>
                @else
                    <details @if ($errors->hasBag('approval_' . $scope)) open @endif>
                        <summary class="k-btn">{{ translate('approve') }}</summary>
                        <form method="POST" action="{{ route('admin.sales-channels.accounts.approval', ['account' => $account, 'scope' => $scope, 'action' => 'approve']) }}">@csrf
                            <x-k.field :label="translate('approval_reason')" :for="'reason-' . $scope" required :error="$errors->getBag('approval_' . $scope)->has('approval_reason') ? $errors->getBag('approval_' . $scope)->first('approval_reason') : null">
                                <textarea class="form-control" id="reason-{{ $scope }}" name="approval_reason" rows="2" minlength="5" maxlength="500" required>{{ $errors->hasBag('approval_' . $scope) ? old('approval_reason') : '' }}</textarea>
                            </x-k.field>
                            <x-k.step-up :id="'approve-' . $scope" action="integration_switch" :words="false" />
                            <x-k.button type="submit" variant="primary">{{ translate('approve') }}</x-k.button>
                        </form>
                    </details>
                @endif
            </article>
        @endforeach
    </div>
</x-k.part>
@endif
