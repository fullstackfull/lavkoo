{{-- Read-only live verification: what was asked, and what each answer proved. Expects $card, $page, $integrationMode, $verificationRuns, $latestVerification. --}}
@php
    $lamps = ['pass' => 'check', 'warn' => 'alert', 'fail' => 'close', 'skipped' => 'minus'];
@endphp
<section class="k-pane k-dock__proof" id="live-verification">
    <h3 class="k-title">{{ translate('live_verification') }}</h3>
    <p>{{ translate('live_verification_help') }}</p>
    <form method="POST" action="{{ $page->url('admin.fulfillment-providers.verification.run', [$card['slug']]) }}" class="k-dock__ask">
        @csrf
        @if ($card['code'] === \App\Enums\Fulfillment\ProviderCode::TorodPoint)
            <x-k.field :label="translate('counted_product_skus')" for="verify-skus" :hint="translate('counted_product_skus_help')"><input class="form-control" id="verify-skus" type="text" name="skus" value="{{ old('skus') }}" maxlength="300" placeholder="13222, 13223, 13224" autocomplete="off"></x-k.field>
        @endif
        <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="search" :size="17" />{{ translate('run_read_only_checks') }}</button>
    </form>

    @if ($latestVerification === null)
        <p class="k-rounds__quiet">{{ translate('verification_never_run') }}</p>
    @else
        <header class="k-dock__row"><b>{{ translate('verification_latest_run') }}: {{ $latestVerification['started_at'] }}</b><a href="{{ $page->url('admin.fulfillment-providers.verification.download', [$card['slug'], $latestVerification['run_id']]) }}"><x-k.icon name="download" :size="16" />{{ translate('download_evidence') }}</a></header>
        <ol class="k-dock__checks">
            @foreach ($latestVerification['checks'] as $check)
                <li class="is-{{ $check['status'] }}">
                    <span class="k-dock__mark"><x-k.icon :name="$lamps[$check['status']] ?? 'minus'" :size="14" /></span>
                    <div>
                        <b>{{ translate($check['label']) }}<small>{{ translate('verification_status_' . $check['status']) }}</small></b>
                        <p>{{ $check['summary'] }}</p>
                        @if (!empty($check['findings']))
                            <details><summary>{{ translate('what_the_response_told_us') }}</summary>
                                <pre dir="ltr">{{ json_encode($check['findings'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details>
                        @endif
                    </div>
                    <span class="k-num">{{ $check['id'] }} · HTTP {{ $check['http_status'] ?? '—' }} · {{ $check['duration_ms'] }} ms</span>
                </li>
            @endforeach
        </ol>
        <p>{{ translate('verification_evidence_note') }}</p>
        @if (count($verificationRuns) > 1)
            <p class="k-dock__runs"><b>{{ translate('verification_history') }}</b>
                @foreach ($verificationRuns as $run)
                    <a href="{{ $page->url('admin.fulfillment-providers.verification.download', [$card['slug'], $run['run_id']]) }}">{{ $run['started_at'] }} <span class="k-num">({{ $run['summary']['pass'] ?? 0 }}/{{ $run['summary']['warn'] ?? 0 }}/{{ $run['summary']['fail'] ?? 0 }})</span></a>
                @endforeach
            </p>
        @endif
    @endif
</section>
