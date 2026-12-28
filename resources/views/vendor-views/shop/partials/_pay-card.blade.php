{{-- A way the shop is paid, as the card one would take out for it. $method: VendorWithdrawMethodInfo. What has the most figures is its number, the rest stands under it. --}}
@php
    use Illuminate\Support\Str;

    $said = collect(is_array($method->method_info) ? $method->method_info : json_decode((string) $method->method_info, true))->filter(fn ($info) => $info !== null && $info !== '');
    $numberIs = $said->map(fn ($info): int => preg_match_all('/\d/', (string) $info))->filter()->sortDesc()->keys()->first() ?? $said->keys()->first();
    $kindOf = (string) ($method->withdraw_method->method_name ?? '');
@endphp
<div class="k-paycard{{ $method->is_default == 1 ? ' is-first k-night' : '' }}{{ $method->is_active ? '' : ' is-put-away' }}">
    <p class="k-paycard__kind"><x-k.icon :name="Str::contains(Str::lower($kindOf), ['bank', 'iban', 'بنك', 'بنكي']) ? 'bank' : 'wallet'" :size="19" /><span dir="auto">{{ $kindOf !== '' ? $kindOf : translate('this_way_is_not_offered_any_more') }}</span></p>
    <b class="k-paycard__name" dir="auto">{{ $method->method_name ?? '' }}</b>
    @if ($numberIs !== null)
        <p class="k-paycard__number"><span>{{ Str::of(translateIfKnown(text: (string) $numberIs))->replace('_', ' ')->ucfirst() }}</span><bdi>{{ $said[$numberIs] }}</bdi></p>
    @endif
    <dl class="k-paycard__more">
        @foreach ($said->except($numberIs) as $label => $info)
            <div><dt>{{ Str::of(translateIfKnown(text: (string) $label))->replace('_', ' ')->ucfirst() }}</dt><dd><bdi>{{ $info }}</bdi></dd></div>
        @endforeach
    </dl>
    <svg class="k-paycard__rings" viewBox="0 0 64 36" width="58" height="33" fill="none" stroke="currentColor" stroke-width="3.2" aria-hidden="true"><circle cx="21" cy="18" r="14.5"/><circle cx="43" cy="18" r="14.5"/></svg>
</div>
