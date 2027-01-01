{{-- The e-mail address this market asks for before one pays ($emailAsked). Whoever has one on record reads it here; payment.js sends a typed one with the way that is chosen,
     and hides the field beside a way that does not need it. --}}
@use('App\Services\Checkout\EmailOfTheCustomer')
@if ($emailAsked ?? null)
    <div class="lk-pays__email" data-lk-email="{{ $emailAsked->forEveryWay ? '*' : implode(' ', $emailAsked->gateways) }}">
        @if ($emailAsked->known)
            <x-lk.notice kind="plain">{{ translate('we_write_to_you_about_this_payment_at') }} <bdi dir="ltr">{{ $emailAsked->known }}</bdi></x-lk.notice>
        @else
            <x-lk.field :label="translate('your_email_address')" :for="EmailOfTheCustomer::FIELD" icon="mail" needed :hint="translate('we_send_you_the_receipt_and_what_becomes_of_the_payment')" :error="$errors->first(EmailOfTheCustomer::FIELD) ?: null">
                <input type="email" id="{{ EmailOfTheCustomer::FIELD }}" name="{{ EmailOfTheCustomer::FIELD }}" value="{{ old(EmailOfTheCustomer::FIELD) }}" required maxlength="191" autocomplete="email" inputmode="email" dir="ltr" placeholder="name@example.com">
            </x-lk.field>
        @endif
    </div>
@endif
