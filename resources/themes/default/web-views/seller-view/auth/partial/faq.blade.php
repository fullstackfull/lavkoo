@php($helpTopicStatus = getWebConfig('vendor_registration_faq_status'))
@if($helpTopicStatus)
        <section class="lk-asked">
        <div class="container">
            <div class="lk-asked__words">
                <h2>{{translate('frequently_asked_questions')}}</h2>
                <p class="lk-asked__first">{{ translate('got_questions_about_becoming_a_vendor') }}</p>
                <p>{{ translate('explore_our_vendor_FAQ_section_for_answers_to_any_queries_you_may_have_about_joining_our_platform_as_a_vendor') }}</p>
            </div>

            <div class="lk-faq" id="accordion">
                @foreach($helpTopics as $key => $topic)
                    <div class="lk-faq__one">
                        <button type="button" class="lk-faq__ask collapsed" data-toggle="collapse" data-target="#collapse-{{ $key }}" aria-expanded="false" aria-controls="collapse-{{ $key }}">
                            <span>{{ $topic->question }}</span><span class="lk-faq__sign" aria-hidden="true"></span>
                        </button>
                        <div id="collapse-{{ $key }}" class="collapse" data-parent="#accordion">
                            <div class="lk-faq__answer">{{ $topic->answer }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
