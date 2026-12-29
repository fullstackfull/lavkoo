@extends('layouts.admin.app')

@section('title', translate('Manual_Message'))

@use('App\Services\Fulfillment\Support\RefusalInWords')
@use('App\Services\Storefront\HomeCountry')

@section('content')
    @php $eligibility = session('eligibility'); @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Manual_Message')" :subtitle="translate('whatsapp_lets_you_answer_a_customer_freely_for_24_hours_after_the_customer_wrote')" />

        @include('admin-views.integrations.partials._said')
        @include('admin-views.integrations.partials._senders', ['senders' => [['market' => null, 'why' => $whyNot]], 'canDo' => translate('numbers_can_be_checked')])

        <x-k.bench>
            <section class="k-pane k-reach">
                <h2>{{ translate('may_you_write_to_this_customer') }}</h2>
                <form method="POST" action="{{ route('admin.integrations.manual-message.check') }}" class="k-reach__ask">
                    @csrf
                    <x-k.field :label="translate('phone_Number')" for="manual-phone" :hint="translate('Include_the_country_code.')" required>
                        <input type="text" name="phone" id="manual-phone" class="form-control" inputmode="tel" autocomplete="off" dir="ltr" placeholder="+{{ HomeCountry::diallingCode() . HomeCountry::numberLike(hidden: '0') }}" value="{{ old('phone') }}" required @disabled($whyNot !== null)>
                    </x-k.field>
                    <button type="submit" class="k-btn {{ $eligibility ? 'k-btn--secondary' : 'k-btn--primary' }}" @disabled($whyNot !== null)>{{ translate('Check_Number') }}</button>
                </form>
                @if (session('eligibility'))
                    <div class="k-reach__answer" role="status">
                        <h3>{{ $eligibility['eligible'] ? translate('Messaging_is_available') : translate('Normal_messaging_is_not_available') }}</h3>
                        <p>{{ RefusalInWords::of($eligibility['reason']) }}</p>
                        @include('admin-views.integrations.partials._window-of-a-day', ['hours' => $eligibility['hours_ago'] ?? null])
                        <x-k.facts :items="[[translate('customer'), $eligibility['contact']['name'] ?? null], [translate('conversation_number'), $eligibility['conversation_id']]]">
                            <div><dt>{{ translate('phone') }}</dt><dd><bdi dir="ltr">{{ $eligibility['phone'] }}</bdi></dd></div>
                            @if (!empty($eligibility['last_inbound_at']))
                                <div><dt>{{ translate('the_customer_wrote_last') }}</dt><dd>{{ dateForItsReaders(date: $eligibility['last_inbound_at'], format: 'j M Y, H:i') }}</dd></div>
                            @endif
                        </x-k.facts>
                    </div>
                @else
                    @include('admin-views.integrations.partials._window-of-a-day', ['hours' => null])
                @endif
            </section>

            @if ($eligibility && $eligibility['eligible'])
                <form method="POST" action="{{ route('admin.integrations.manual-message.send') }}" class="k-pane k-reach">
                    @csrf
                    <input type="hidden" name="phone" value="{{ $eligibility['phone'] }}">
                    <input type="hidden" name="conversation_id" value="{{ $eligibility['conversation_id'] }}">
                    <x-k.field :label="translate('Message')" for="manual-words" required>
                        <textarea name="message" id="manual-words" class="form-control" rows="6" maxlength="4000" placeholder="{{ translate('Write_your_message...') }}" required>{{ old('message') }}</textarea>
                    </x-k.field>
                    <x-k.word tone="warning">{{ translate('this_page_cannot_send_yet_copy_the_words_and_send_them_in_the_conversation_in_lynomia_chat') }}</x-k.word>
                    <div class="k-reach__do">
                        <button type="button" class="k-btn k-btn--primary" data-k-copies="manual-words" data-k-done="{{ translate('copied') }}"><span>{{ translate('copy_the_words') }}</span></button>
                        <button type="submit" class="k-btn k-btn--secondary" disabled>{{ translate('Send_Message') }}</button>
                    </div>
                </form>
            @endif

            <x-slot:side>
                <x-k.look :title="translate('as_it_arrives')">
                    <x-k.texted :from="getWebConfig(name: 'company_name')">
                        @if (!empty($eligibility['last_inbound_at']))
                            <p class="k-texted__when">{{ translate('the_customer_wrote_last') }}: {{ dateForItsReaders(date: $eligibility['last_inbound_at'], format: 'j M, H:i') }}</p>
                        @endif
                        <div class="k-bubble"><span data-k-mirror="message" data-k-empty="{{ translate('your_words_stand_here') }}" dir="auto"></span></div>
                    </x-k.texted>
                </x-k.look>
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
