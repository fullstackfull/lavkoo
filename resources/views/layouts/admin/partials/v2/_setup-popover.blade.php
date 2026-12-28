@php
    $v2SetupData = function_exists('checkSetupGuideRequirements') ? checkSetupGuideRequirements(panel: 'admin') : ['steps' => [], 'completePercent' => 100, 'totalSteps' => 0];
    $v2SetupDone = ($v2SetupData['completePercent'] ?? 100) >= 100;
    $v2SetupShow = !$v2SetupDone && auth('admin')->user()->admin_role_id == 1;
    $v2FirstIncomplete = null;
    foreach ($v2SetupData['steps'] ?? [] as $_s) {
        if (empty($_s['checked'])) { $v2FirstIncomplete = $_s; break; }
    }
    $v2Percent = (int)($v2SetupData['completePercent'] ?? 0);
@endphp

{{-- The way to the first sale: how much of it lies behind, the next step on its own, and the whole way under it. admin-v2.js opens and closes it. --}}
@if ($v2SetupShow)
    <div class="v2-setup-backdrop" id="v2-setup-backdrop" hidden></div>

    <div class="v2-setup-popover k-outset" id="v2-setup-popover" role="dialog" aria-label="{{ translate('Setup_Guide') }}" hidden>
        <button type="button" class="k-round k-round--small k-outset__close" data-v2-setup-close aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="16" /></button>

        <header class="k-outset__head">
            <svg viewBox="0 0 76 76" role="img" aria-label="{{ $v2Percent }}%"><circle cx="38" cy="38" r="32" pathLength="100" /><circle class="is-done" cx="38" cy="38" r="32" pathLength="100" stroke-dasharray="{{ $v2Percent }} 100" /><text x="38" y="43" text-anchor="middle">{{ $v2Percent }}%</text></svg>
            <div>
                <h3>{{ translate('Setup_and_Start_your_Selling') }}</h3>
                <p>{{ translate('Setup_and_start_managing_your_business_seamlessly') }}</p>
            </div>
        </header>

        @if ($v2FirstIncomplete)
            <a class="k-outset__next" href="{{ $v2FirstIncomplete['route'] }}?offcanvasShow=offcanvasSetupGuide">
                <span>{{ translate('next_step') }}</span>
                <b>{{ $v2FirstIncomplete['title'] }}</b>
                <i class="k-btn k-btn--primary k-btn--sm">{{ translate('Lets_Start') }}</i>
            </a>
        @endif

        <ol class="k-outset__way">
            @foreach (collect($v2SetupData['steps'] ?? [])->sortBy(static fn (array $step): int => empty($step['checked']) ? 0 : 1) as $step)
                <li class="{{ $step['checked'] ? 'is-done' : '' }}">
                    <a href="{{ $step['route'] }}?offcanvasShow=offcanvasSetupGuide"><i aria-hidden="true">@if ($step['checked'])<x-k.icon name="check" :size="13" />@endif</i>{{ $step['title'] }}</a>
                </li>
            @endforeach
        </ol>
    </div>
@endif
