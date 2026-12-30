{{-- A copy of what the shop holds about the customer: asked for here, written in the background, taken from here for a week. --}}
@inject('copyOfTheirData', 'App\Services\Privacy\CopyOfACustomersData')
@php
    $copy = $copyOfTheirData->state(customerId: (int) auth('customer')->id());
    $mayAsk = $copy['state'] !== $copyOfTheirData::PREPARING && $copyOfTheirData->mayBeAskedForAgain(customerId: (int) auth('customer')->id());
@endphp
<section class="lk-pane mt-4" id="my-data">
    <fieldset class="lk-profile__part">
        <legend>{{ translate('a_copy_of_your_data') }}</legend>
        <p>{{ translate('a_copy_of_your_data_holds_what_we_know_of_you') }}</p>
        @if ($copy['state'] === $copyOfTheirData::PREPARING)
            <p class="lk-proof" role="status"><x-lk.icon name="clock" size="18" />{{ translate('your_copy_is_being_written_come_back_in_some_minutes') }}</p>
        @elseif ($copy['state'] === $copyOfTheirData::READY)
            <div><x-lk.button kind="quiet" icon="download" :href="route('account-data-copy.download')">{{ translate('download_your_copy') }}</x-lk.button></div>
            <small>{{ translate('it_can_be_downloaded_for_a_week') }}</small>
        @endif
        @if ($mayAsk)
            <form action="{{ route('account-data-copy') }}" method="post">@csrf
                <x-lk.button kind="quiet" type="submit">{{ $copy['state'] === $copyOfTheirData::READY ? translate('ask_for_a_new_copy') : translate('ask_for_a_copy') }}</x-lk.button>
            </form>
        @endif
    </fieldset>
</section>
