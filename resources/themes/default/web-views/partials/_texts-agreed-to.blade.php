{{-- The sentence a customer agrees with before an order, and the texts it names. --}}
@php
    $shown = $web_config['business_pages']->where('default_status', 1)->pluck('slug');
    $texts = [$first ?? 'terms-and-conditions' => translate('terms_and_condition')]
        + ($shown->contains('privacy-policy') ? ['privacy-policy' => translate('privacy_policy')] : [])
        + ($shown->contains('refund-policy') ? ['refund-policy' => translate('refund_policy')] : []);
@endphp
<span>{{ translate('i_agree_to_Your') }} @foreach ($texts as $slug => $name){{ beforeOneNamedInASentence(place: $loop->index, all: $loop->count) }}<a target="_blank" href="{{ businessPageUrl(slug: $slug) }}">{{ $name }}</a>@endforeach</span>
