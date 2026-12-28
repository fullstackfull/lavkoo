@extends('layouts.front-end.app')

@section('title',translate('FAQ'))

@section('content')
    <x-lk.area name="pages" />
    <div class="__inline-60 container rtl text-align-direction pb-5">
        <h1 class="lk-title">{{ translate('frequently_asked_question') }}</h1>

        @if(count($helps) > 0)
            <div class="lk-faq" id="accordion">
                @foreach($helps as $help)
                    <div class="lk-faq__one">
                        <button class="lk-faq__ask collapsed" type="button" data-toggle="collapse"
                                id="faq-ask-{{ $help['id'] }}" data-target="#collapseTwo{{ $help['id'] }}"
                                aria-expanded="false" aria-controls="collapseTwo{{ $help['id'] }}">
                            <span>{{ $help['question'] }}</span>
                            <i class="lk-faq__sign" aria-hidden="true"></i>
                        </button>
                        <div id="collapseTwo{{ $help['id'] }}" class="collapse"
                             aria-labelledby="faq-ask-{{ $help['id'] }}" data-parent="#accordion">
                            <div class="lk-faq__answer">{{ $help['answer'] }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="d-flex flex-column justify-content-center align-items-center gap-3 pt-4">
                <img src="{{ dynamicAsset(path: 'public/assets/front-end/img/empty-icons/empty-faqs.svg') }}"
                     alt="" class="img-fluid" width="100">
                <h5 class="text-muted fs-14 font-semi-bold text-center">{{ translate('there_is_no_FAQs') }}</h5>
            </div>
        @endif
    </div>
@endsection
