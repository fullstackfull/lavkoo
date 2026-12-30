{{-- The sentence a customer agrees with before an order, and the texts it names. --}}
@php
    $texts = [$first ?? 'terms-and-conditions' => translate('terms_and_condition')];
    $names = ['privacy-policy' => translate('privacy_policy'), 'refund-policy' => translate('refund_policy')];
@endphp
@foreach ($web_config['business_pages']->where('default_status', 1) as $businessPage)
    @if ($businessPage['slug'] == 'privacy-policy' || $businessPage['slug'] == 'refund-policy')
        @php
            $texts[$businessPage['slug']] = $names[$businessPage['slug']];
        @endphp
    @endif
@endforeach
<span>{{ translate('i_agree_to_Your') }} @foreach ($texts as $slug => $name){{ beforeOneNamedInASentence(place: $loop->index, all: $loop->count) }}<a target="_blank" href="{{ businessPageUrl(slug: $slug) }}">{{ $name }}</a>@endforeach</span>
