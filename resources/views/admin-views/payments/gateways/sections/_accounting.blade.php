{{-- Where the money of each assignment is booked belongs to the part "Settlements", which draws its own view here once it is installed. --}}
@if ($assignments === [])
    @include('admin-views.payments.gateways.sections._no-markets')
@elseif (view()->exists('admin-views.payments.settlements._gateway-accounting'))
    @include('admin-views.payments.settlements._gateway-accounting', ['gateway' => $gateway, 'accounts' => $accounts, 'content' => $draft->content, 'markets' => $markets])
@else
    <x-k.empty scene="card" :title="translate('the_part_that_books_the_money_is_not_installed_yet')" :text="translate('a_payment_runs_without_it_and_its_settlement_waits')" />
@endif
