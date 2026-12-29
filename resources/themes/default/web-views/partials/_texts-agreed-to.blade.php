{{-- The sentence a customer agrees with before an order, and the texts it names. --}}
@php($texts = ['terms-and-conditions' => 'terms_and_condition'])
@foreach ($web_config['business_pages']->where('default_status', 1) as $businessPage)
    @if ($businessPage['slug'] == 'privacy-policy' || $businessPage['slug'] == 'refund-policy')
        @php($texts[$businessPage['slug']] = str_replace('-', '_', $businessPage['slug']))
    @endif
@endforeach
<span>{{ translate('i_agree_to_Your') }} @foreach ($texts as $slug => $name){{ beforeOneNamedInASentence(place: $loop->index, all: $loop->count) }}<a target="_blank" href="{{ businessPageUrl(slug: $slug) }}">{{ translate($name) }}</a>@endforeach</span>
