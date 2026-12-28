@extends('layouts.admin.app')

@section('title', translate('contact_View'))

@php
    use App\Services\Support\Letters;
    use App\Utils\Helpers;

    $emailServices_smtp = getWebConfig(name: 'mail_config');
    if ($emailServices_smtp['status'] == 0) {
        $emailServices_smtp = getWebConfig(name: 'mail_config_sendgrid');
    }
    $came = $contact['created_at'];
@endphp

@section('content')
    <x-k.area name="talk" script />
    <div class="content container-fluid">
        <div class="k-letter">
            <nav class="k-letter__ways" aria-label="{{ translate('letters_of_the_contact_page') }}">
                <a href="{{ route('admin.contact.list') }}"><x-k.icon name="chevron-start" :size="18" directional /> {{ translate('all_letters') }}</a>
                @if ($beside['newer'])<a href="{{ route('admin.contact.view', $beside['newer']) }}">{{ translate('newer_letter') }}</a>@endif
                @if ($beside['older'])<a href="{{ route('admin.contact.view', $beside['older']) }}">{{ translate('older_letter') }}</a>@endif
            </nav>
            <div class="k-letter__pile">
                <article class="k-letter__paper">
                    <header>
                        <div>
                            <h2><bdi>{{ $contact['name'] }}</bdi></h2>
                            <p>
                                @if ($contact['email'])<a href="mailto:{{ $contact['email'] }}"><x-k.icon name="mail" :size="16" /> <bdi>{{ $contact['email'] }}</bdi></a>@endif
                                @if ($contact['mobile_number'])<a href="tel:{{ $contact['mobile_number'] }}"><x-k.icon name="phone" :size="16" /> <bdi dir="ltr">{{ $contact['mobile_number'] }}</bdi></a>@endif
                            </p>
                        </div>
                        @if ($came)
                            <time class="k-postmark" datetime="{{ $came->toIso8601String() }}">
                                <span>{{ dateForItsReaders($came, 'j') }}</span>
                                <span>{{ dateForItsReaders($came, 'M Y') }}</span>
                                <span>{{ dateForItsReaders($came, 'g:i A') }}</span>
                            </time>
                        @endif
                    </header>
                    <h1 dir="auto">{{ $contact['subject'] ?: translate('no_subject') }}</h1>
                    <div class="k-letter__words" dir="auto">{{ $contact['message'] }}</div>
                    <form action="{{route('admin.contact.update',$contact->id)}}" method="post" id="submit-form">
                        @csrf
                        @if ($contact['seen'])
                            <p><x-k.icon name="check" :size="17" /> {{ translate('letter_is_read') }}</p>
                        @else
                            <button type="button" class="k-btn k-btn--secondary form-alert" data-id="submit-form" data-message="{{ translate('want_check_this_message') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"><x-k.icon name="check" :size="17" /> {{ translate('mark_letter_as_read') }}</button>
                        @endif
                    </form>
                </article>
                @foreach ($answers as $answer)
                    <article class="k-letter__answer">
                        <p>{{ translate('our_answer') }}@if ($at = Letters::sentAt(answer: $answer))<time datetime="{{ $at->toIso8601String() }}">{{ dateForItsReaders($at, 'j F Y g:i A') }}</time>@endif</p>
                        <h2 dir="auto">{{ $answer['subject'] }}</h2>
                        <div class="k-letter__words" dir="auto">{{ $answer['body'] }}</div>
                    </article>
                @endforeach
                <section class="k-letter__write" id="answer">
                    <h2>{{ translate('answer_by_mail') }}</h2>
                    @if ($emailServices_smtp['status'] != 1)
                        <div class="k-letter__shut" role="status">
                            <x-k.icon name="info" :size="19" />
                            <p>{{ translate('mail_is_not_set_up') }}@if (Helpers::module_permission_check('3rd_party_setup')) <a href="{{ route('admin.third-party.mail.index') }}">{{ translate('set_up_mail') }}</a>@endif</p>
                        </div>
                    @endif
                    <form action="{{route('admin.contact.send-mail', $contact->id)}}" method="post" data-k-letter-answer>
                        @csrf
                        <p>{{ translate('goes_to') }} <bdi>{{ $contact['email'] }}</bdi></p>
                        <label><span>{{ translate('subject') }}</span><input name="subject" required dir="auto" value="{{ old('subject', trim(translate('re_of_a_letter') . ' ' . $contact['subject'])) }}"></label>
                        <label><span>{{ translate('mail_body') }}</span><textarea name="mail_body" rows="6" required dir="auto" placeholder="{{ translate('your_answer_to') }}">{{ old('mail_body') }}</textarea></label>
                        <button type="submit" class="k-btn k-btn--primary" @disabled($emailServices_smtp['status'] != 1)><x-k.icon name="send" :size="17" directional /> {{ translate('send_the_answer') }}</button>
                    </form>
                </section>
            </div>
        </div>
    </div>
@endsection
