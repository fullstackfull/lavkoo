@use('App\Services\Storefront\LonePage')
@use('App\Services\Storefront\MarketSupportTelephone')
@use('Illuminate\Support\Carbon')
{{-- The shop, or one of its storefronts, is stopped for work: a candle that is put out, the words the operator wrote, when it opens again, and how to reach a person meanwhile. --}}
@php
    LonePage::speak();
    $words = $maintenanceMessages;
    $telephone = ($words['business_number'] ?? 0) == 1 ? app(MarketSupportTelephone::class)->shown() : null;
    $mail = ($words['business_email'] ?? 0) == 1 ? getWebConfig(name: 'company_email') : null;
    $ends = empty($until) ? null : rescue(static fn (): string => Carbon::parse($until, 'UTC')->toIso8601ZuluString(), report: false);
@endphp
<x-lk.lone :title="translate('maintenance_Mode_On')" :heading="($words['maintenance_message'] ?? '') ?: translate('we_are_working_on_something_special')" scene="candle_out" night data-lk-closed>
    <p>{{ ($words['message_body'] ?? '') ?: translate('we_apologize_for_any_inconvenience.') }}</p>
    @if (!empty($until))
        <p>{{ translate('the_stop_is_expected_to_end') }} <time @if ($ends) datetime="{{ $ends }}" data-lk-until @endif><bdi dir="ltr">{{ $until }} UTC</bdi></time></p>
    @endif
    @if ($telephone || $mail)
        <x-slot:do>
            @if ($telephone)<x-lk.button kind="line" icon="phone" :href="'tel:' . $telephone"><bdi dir="ltr">{{ $telephone }}</bdi></x-lk.button>@endif
            @if ($mail)<x-lk.button kind="line" icon="mail" :href="'mailto:' . $mail"><bdi dir="ltr">{{ $mail }}</bdi></x-lk.button>@endif
        </x-slot:do>
    @endif
    <x-slot:more>
        {{-- Only where one storefront of several is stopped. Choosing is a form, as in the top bar: it changes what the site serves. --}}
        @if (!empty($openStorefronts))
            <section class="lk-lone__else">
                <h2>{{ translate('these_stores_of_ours_are_open') }}</h2>
                <div class="lk-lone__many">
                    @foreach ($openStorefronts as $storefront)
                        <form action="{{ route('storefront.choose') }}" method="post">
                            @csrf
                            <input type="hidden" name="storefront" value="{{ $storefront['country'] }}">
                            <x-lk.button kind="quiet" type="submit">{{ $storefront['name'] }}</x-lk.button>
                        </form>
                    @endforeach
                </div>
            </section>
        @endif
        @if ($ends)
            <script>
                (function (time) { try { time.textContent = new Intl.DateTimeFormat((document.documentElement.dataset.dates || document.documentElement.lang) + '-u-nu-latn-ca-gregory', { dateStyle: 'full', timeStyle: 'short' }).format(new Date(time.dateTime)); } catch (unreadable) {} })(document.querySelector('[data-lk-until]'));
            </script>
        @endif
    </x-slot:more>
</x-lk.lone>
