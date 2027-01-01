{{-- What may be paid later under this price. Drawn by resources/assets/lavkoo/areas/pay-plans.js from the answer of the server; without an answer it closes. Nothing of it stands on a page of a shop that
     shows no plan here. $place: product | cart; $ask: the address that answers. --}}
@if (app(\App\Services\Payments\PayPlans\PlansUnderAPrice::class)->mayStandAt(place: $place))
    @include('web-views.partials.pay-plans._space')
@endif
