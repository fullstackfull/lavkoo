{{-- What the shop tells the systems of the vendors, how they know that it was the shop, and what happens while they do not answer. Every figure is the one in force. --}}
@php
    $contract = $data['contract'] ?? [];
    $health = $contract['delivery_health'] ?? ['state' => 'unavailable'];
    $signature = $contract['signature'] ?? [];
    $retries = $contract['retries'] ?? [];
    $attempts = max(1, (int) ($retries['max_attempts'] ?? 1));
    $header = 'HTTP_' . strtoupper(str_replace('-', '_', $signature['header'] ?? ''));
@endphp
<section class="k-pane k-page">
    <h2>{{ translate('what_the_shop_tells') }}</h2>
    <dl class="k-events">
        @foreach ($contract['events'] ?? [] as $event)
            <div><dt>{{ $event['meaning'] ? translate($event['meaning']) : '—' }}</dt><dd><code dir="ltr">{{ $event['event'] }}</code></dd></div>
        @endforeach
    </dl>
</section>
<div class="k-pane k-page k-page--chapters">
    <section>
        <h2>{{ translate('how_you_know_it_was_the_shop') }}</h2>
        <p>{{ translate('every_message_is_signed_check_it_before_you_believe_it') }}</p>
        <x-k.facts lines>
            <div><dt>{{ translate('the_signature_stands_in') }}</dt><dd><code dir="ltr">{{ $signature['header'] ?? '' }}</code></dd></div>
            <div><dt>{{ translate('it_is_made_with') }}</dt><dd><code dir="ltr">{{ $signature['algorithm'] ?? '' }}</code></dd></div>
            <div><dt>{{ translate('it_is_made_of') }}</dt><dd>{{ translate($signature['signed_over'] ?? '') }}</dd></div>
            <div><dt>{{ translate('the_secret') }}</dt><dd>{{ translate($signature['secret_shown'] ?? '') }}</dd></div>
            <div><dt>{{ translate('also_sent_along') }}</dt><dd class="k-apart">@foreach ($signature['other_headers'] ?? [] as $other)<code dir="ltr">{{ $other }}</code> @endforeach</dd></div>
        </x-k.facts>
    </section>
    <section>
        <h2>{{ translate('check_it_like_this') }}</h2>
        @include('admin-views.telemetry.developer._code', ['language' => 'php', 'code' => "\$body = file_get_contents('php://input');\n\$made = hash_hmac('sha256', \$body, \$secret);\n\nif (!hash_equals(\$made, \$_SERVER['{$header}'] ?? '')) {\n    http_response_code(401);\n    exit;\n}"])
    </section>
</div>
<section class="k-pane k-page">
    <h2>{{ translate('when_nobody_answers') }}</h2>
    <ol class="k-again">
        @for ($attempt = 1; $attempt <= min($attempts, 8); $attempt++)
            <li>@if ($attempt > 1)<span>{{ countOf(of: 'minute', count: ($retries['first_retry_minutes'] ?? 0) * 2 ** ($attempt - 2)) }}</span>@endif<b class="k-num">{{ $attempt }}</b></li>
        @endfor
        <li class="is-over"><span>{{ translate('then_it_is_given_up') }}</span></li>
    </ol>
    <x-k.facts lines>
        <div><dt>{{ translate('tries') }}</dt><dd class="k-num">{{ $attempts }}</dd></div>
        <div><dt>{{ translate('from_the_first_try_to_the_last') }}</dt><dd>{{ countOf(of: 'minute', count: (int) ($retries['total_window_minutes'] ?? 0)) }}</dd></div>
        <div><dt>{{ translate('an_answer_has_to_come_within') }}</dt><dd>{{ countOf(of: 'second', count: (int) ($retries['timeout_seconds'] ?? 0)) }}</dd></div>
        <div><dt>{{ translate('switched_off_after_this_many_failures_in_a_row') }}</dt><dd class="k-num">{{ $contract['auto_disable']['after_consecutive_failures'] ?? '—' }}</dd></div>
        <div><dt>{{ translate('switched_on_again_by') }}</dt><dd>{{ translate($contract['auto_disable']['cleared_by'] ?? '') }}</dd></div>
        <div><dt>{{ translate('where_the_shop_does_not_send') }}</dt><dd>{{ translate($contract['destination_rules']['refused'] ?? '') }}</dd></div>
        <div><dt>{{ translate('the_address_has_to_begin_with') }}</dt><dd class="k-apart"><code dir="ltr">https://</code><span>{{ translate('redirects_are_not_followed') }}</span></dd></div>
    </x-k.facts>
</section>
@if (($health['state'] ?? '') === 'ok')
    <section class="k-pane k-page">
        <h2>{{ translate('how_it_goes_in_this_shop') }}</h2>
        <x-k.figures :rows="[
            ['label' => translate('addresses_of_vendors'), 'value' => number_format($health['endpoints'])],
            ['label' => translate('active'), 'value' => number_format($health['active'])],
            ['label' => translate('switched_off_by_the_shop'), 'value' => number_format($health['auto_disabled'])],
            ['label' => translate('waiting_to_be_sent_again'), 'value' => number_format($health['pending'])],
            ['label' => translate('given_up'), 'value' => number_format($health['failed'])],
            ['label' => translate('arrived_today'), 'value' => number_format($health['delivered_today'])],
        ]" />
    </section>
@endif
