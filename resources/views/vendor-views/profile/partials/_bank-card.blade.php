{{-- The account of the shop as the card one keeps of it. $vendor; $isWrittenBeside: it follows the fields next to it. --}}
@php
    $said = fn (string $field): string => (string) ($vendor->{$field} ?? '');
    $follows = fn (string $field): string => ($isWrittenBeside ?? false) ? 'data-k-mirror=' . $field : '';
@endphp
<div class="k-paycard is-first k-night k-bankcard">
    <p class="k-paycard__kind"><x-k.icon name="bank" :size="21" /><span dir="auto" {{ $follows('bank_name') }}>{{ $said('bank_name') ?: translate('bank_Name') }}</span></p>
    <p class="k-paycard__number"><span>{{ translate('account_Number') }}</span><bdi {{ $follows('account_no') }}>{{ $said('account_no') ?: '0000 0000 0000' }}</bdi></p>
    <dl class="k-paycard__more">
        <div><dt>{{ translate('holder_name') }}</dt><dd><bdi {{ $follows('holder_name') }}>{{ $said('holder_name') ?: translate('not_written_yet') }}</bdi></dd></div>
        <div><dt>{{ translate('branch_Name') }}</dt><dd><bdi {{ $follows('branch') }}>{{ $said('branch') ?: translate('not_written_yet') }}</bdi></dd></div>
    </dl>
    <svg class="k-paycard__rings" viewBox="0 0 64 36" width="64" height="36" fill="none" stroke="currentColor" stroke-width="3.2" aria-hidden="true"><circle cx="21" cy="18" r="14.5"/><circle cx="43" cy="18" r="14.5"/></svg>
</div>
