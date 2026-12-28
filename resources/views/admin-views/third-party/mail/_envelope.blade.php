{{-- The letter as it lies in the customer's hand: from whom, stamped by whoever carries it. It follows the form under it. --}}
<section class="k-pane k-night k-stage k-post-stage" aria-labelledby="k-post-name">
    <figure @class(['k-envelope', 'is-still' => $carrier === null]) aria-label="{{ translate('what_customers_see') }}">
        <svg class="k-envelope__folds" viewBox="0 0 560 330" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 330 214 176M560 330 346 176" /><path d="M0 0l256 184q24 17 48 0L560 0" /></svg>
        <figcaption class="k-envelope__from">
            <span class="k-envelope__small">{{ translate('from') }}</span>
            <b dir="auto" data-k-mirror="name" data-k-empty="{{ translate('mailer_name') }}">{{ $shown['name'] ?? '' }}</b>
            <span class="k-envelope__address" data-k-mirror="email" data-k-empty="name@shop.com">{{ $shown['email_id'] ?? '' }}</span>
        </figcaption>
        <span class="k-envelope__stamp"><x-k.scene name="gift" :height="58" /></span>
        <span class="k-envelope__mark" aria-hidden="true"><i>{{ $carrier ?? '—' }}</i></span>
        <span class="k-envelope__to"><span class="k-envelope__small">{{ translate('to') }}</span><b>{{ translate('customer') }}</b><i></i><i></i></span>
        <span class="k-envelope__answer is-good" data-k-answer="1" hidden>{{ translate('the_letter_was_taken') }}</span>
        <span class="k-envelope__answer is-bad" data-k-answer="2" hidden>{{ translate('the_server_refused_the_letter') }}</span>
        <span class="k-envelope__answer" data-k-answer="0" hidden>{{ translate('no_server_is_switched_on') }}</span>
    </figure>
    <div class="k-post-stage__said">
        <h2 id="k-post-name">{{ translate('who_carries_your_letters') }}</h2>
        <p class="k-post-stage__carrier @if ($carrier === null) is-bad @endif">{{ $carrier ?? translate('no_letter_leaves_the_shop_now') }}</p>
        <p>{{ translate('set_up_email_configuration_here_to_enable_sending_emails_via') }} <a href="{{route('admin.system-setup.email-templates.view',['admin',\App\Enums\EmailTemplateKey::ADMIN_EMAIL_LIST[0]])}}" target="_blank">{{ translate('Email_Template') }}</a>.</p>
        <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-bs-toggle="modal" data-bs-target="#getInformationModal"><x-k.icon name="help" :size="16" />{{ translate('find_SMTP_server_details') }}</button>
    </div>
</section>
