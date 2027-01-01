{{-- What a company settled, and what its account costs, is read on the one desk every company has, and only there. Expects $standing. --}}
@php
    use App\Services\Fulfillment\Depots\CarrierDesks;

    $provider = $standing->account->provider;
    $takesStatements = app(CarrierDesks::class)->of(provider: $provider, accountKey: (string) $standing->account->id)->takes_statements;
@endphp
@if (app(CarrierDesks::class)->carrier($provider) !== null)
    <p class="k-kept__desk"><a class="k-link" href="{{ route('admin.fulfillment-providers.desk.' . ($takesStatements ? 'statements' : 'places'), ['carrier' => str_replace('_', '-', $provider), 'account' => $standing->account->id]) }}">{{ translate($takesStatements ? 'its_statements' : 'its_statements_and_fees') }}</a></p>
@endif
