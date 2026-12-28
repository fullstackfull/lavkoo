{{-- One routing decision, with the reason in words, the rule as it was, and what it was based on. Expects $decision, $labels. --}}
@use('App\Enums\Fulfillment\ProviderCode')
@use('App\Services\Storefront\StorefrontChoice')
@php
    $inputs = (array) ($decision->inputs ?? []);
    $rule = (array) ($decision->rule_snapshot ?? []);
    $wantedProvider = $inputs['wanted_provider'] ?? null;
    $providerName = static fn (?string $code): string => (string) (ProviderCode::tryFrom((string) $code)?->label() ?? $code);
    $basis = array_filter([
        translate('fulfillment_mode') => $labels->fulfillmentMode($inputs['fulfillment_mode'] ?? null),
        translate('status') => $labels->orderStatus($inputs['order_status'] ?? null),
        translate('who_pays_the_carrier') => $labels->carrierPayer($inputs['carrier_payer'] ?? null),
        translate('cash_on_delivery') => ($inputs['cod'] ?? false) ? translate('yes') : translate('no'),
        translate('destination') => collect([$inputs['city'] ?? null, strlen((string) ($inputs['country'] ?? '')) === 2 ? StorefrontChoice::nameOf(country: $inputs['country']) : ($inputs['country'] ?? null)])->filter()->implode(', '),
        translate('order_total') => isset($inputs['order_total']) ? amountWithCode(amount: $inputs['order_total'], currencyCode: $currency ?? null) : null,
    ], static fn (?string $value): bool => filled($value) && $value !== '—');
@endphp
<x-k.moment id="decision-{{ $decision->version }}" :name="$labels->routingAction($decision->action) . ($decision->provider ? ': ' . $providerName($decision->provider) : '')"
            :when="$decision->created_at ? dateForItsReaders(date: $decision->created_at, format: 'j F Y, H:i') : null" :state="$decision->is_current ? 'now' : null">
    <p><b>@include('admin-views.sales-channels.partials._reason', ['reason' => $decision->reason_code])</b></p>
    <p class="k-verdict__marks">@if ($decision->is_current)<span>{{ translate('current_decision') }}</span>@endif
        <span>{{ $decision->applied ? translate('applied_to_the_order') : translate('not_applied') }}</span>
        <span>{{ $decision->decided_by === 'admin' ? translate('decided_by_an_administrator') : translate('decided_by_the_system') }}</span>
        <span>{{ translate('version') }}: {{ $decision->version }}</span></p>

    @if ($decision->reason_code === 'managed_dispatch_not_available')
        <x-k.word tone="warning">{{ translate('what_the_rule_wanted') }}: {{ $labels->routingAction($inputs['wanted_action'] ?? null) }}@if ($wantedProvider), {{ $providerName($wantedProvider) }}@endif. {{ translate('managed_dispatch_not_available_explained') }}</x-k.word>
    @elseif (isset($inputs['wanted_action']))
        <p>{{ translate('what_the_rule_wanted') }}: {{ $labels->routingAction($inputs['wanted_action']) }}@if ($wantedProvider), {{ $providerName($wantedProvider) }}@endif</p>
    @endif

    <p>
        @if ($rule !== [])
            {{ translate('rule') }}: <bdi>{{ $rule['name'] ?? '#' . ($rule['id'] ?? '') }}</bdi>@isset($rule['priority']), {{ translate('priority') }} {{ $rule['priority'] }}@endisset
        @else
            {{ translate('no_rule_decided_this') }}
        @endif
    </p>

    <details class="k-verdict">
        <summary>{{ translate('what_the_decision_was_based_on') }}</summary>
        <x-k.facts lines>
            @foreach ($basis as $asked => $answer)<div><dt>{{ $asked }}</dt><dd>{{ $answer }}</dd></div>@endforeach
        </x-k.facts>
        @if ($decision->reason)<p>{{ translate('original_reason_text') }}: <bdi>{{ $decision->reason }}</bdi></p>@endif
        @if (! empty($inputs['lines']))
            <ul>
                @foreach ($inputs['lines'] as $line)
                    <li><b class="k-num">{{ $line['quantity'] ?? '?' }}</b><bdi>{{ $line['sku'] ?? $line['line'] ?? '' }}</bdi>
                        <small>{{ translate('line') }}: <bdi>{{ $line['line'] ?? translate('unknown_value') }}</bdi>@if (! empty($line['product_id'])), {{ translate('product_id') }}: {{ $line['product_id'] }}@endif @if (! empty($line['provider'])), {{ $providerName($line['provider']) }}@endif, {{ translate('stock_confirmed') }}: {{ ($line['stock_confirmed'] ?? false) ? translate('yes') : translate('no') }}@if (! empty($line['cancelled'])), {{ translate('cancelled') }}@endif</small></li>
                @endforeach
            </ul>
        @endif
    </details>

    @if (! empty($decision->line_decisions))
        <details class="k-verdict">
            <summary>{{ translate('decision_per_line') }}</summary>
            <ul>
                @foreach ($decision->line_decisions as $lineDecision)
                    <li><b class="k-num">{{ $lineDecision['quantity'] ?? '?' }}</b><span>{{ $labels->routingAction($lineDecision['action'] ?? null) }}@if ($lineDecision['provider'] ?? null), {{ $providerName($lineDecision['provider']) }}@endif</span>
                        <small>{{ translate('line') }}: <bdi>{{ $lineDecision['line'] ?? translate('unknown_value') }}</bdi>@if (! empty($lineDecision['product_id'])), {{ translate('product_id') }}: {{ $lineDecision['product_id'] }}@endif</small></li>
                @endforeach
            </ul>
        </details>
    @endif
</x-k.moment>
