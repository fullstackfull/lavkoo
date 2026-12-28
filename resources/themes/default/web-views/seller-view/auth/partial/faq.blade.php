@php($helpTopicStatus = getWebConfig('vendor_registration_faq_status'))
@if($helpTopicStatus && count($helpTopics) > 0)
    <x-lk.area name="asked" />
    <section class="container lk-asked">
        <header>
            <h2>{{ translate('got_questions_about_becoming_a_vendor') }}</h2>
            <p>{{ translate('what_shops_ask_us_before_they_open') }}</p>
            <x-lk.button kind="line" :href="route('contacts')" icon="message">{{ translate('ask_us') }}</x-lk.button>
        </header>
        <div class="lk-faq" id="accordion">
            @foreach($helpTopics as $key => $topic)
                <div class="lk-faq__one">
                    <h3><button type="button" class="lk-faq__ask collapsed" data-toggle="collapse" data-target="#collapse-{{$key}}" aria-expanded="false" aria-controls="collapse-{{ $key }}">
                        <span>{{ $topic->question }}</span><i class="lk-faq__sign" aria-hidden="true"></i>
                    </button></h3>
                    <div id="collapse-{{ $key }}" class="collapse" data-parent="#accordion">
                        <div class="lk-faq__answer">{{ $topic->answer }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
