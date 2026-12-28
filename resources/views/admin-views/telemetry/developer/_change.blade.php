@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- One thing that is no longer as it was; what a client can no longer do stands out. --}}
<article class="k-turned" data-k-weight="{{ ['breaking' => 'critical', 'warning' => 'warning'][$change->severity] ?? 'notice' }}">
    <p><b>{{ Words::ofChange(kind: $change->detail_type) }}</b>@if ($change->severity === 'breaking') <strong>{{ translate('old_clients_break') }}</strong>@endif <time datetime="{{ $change->detected_at }}">{{ \Carbon\Carbon::parse($change->detected_at)->diffForHumans() }}</time></p>
    @isset($change->endpoint)<code class="k-address" dir="ltr">{{ $change->endpoint }}</code>@endisset
    <small lang="en" dir="ltr">{{ $change->detail }}</small>
</article>
