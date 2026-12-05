<?php

namespace Tests\Feature\SalesChannels;

use App\Enums\SalesChannels\RoutingAction;
use App\Models\FulfillmentRoutingDecision;
use App\Services\SalesChannels\Dispatch\DispatchOutcome;
use Illuminate\Support\Facades\DB;

/**
 * H2-V1, first criterion: a channel order reaches a provider ONLY through a recorded routing decision.
 *
 * The decision is not advice the dispatcher may take: it is the only door. `DispatchGate::evaluate` reads the order's
 * CURRENT decision and refuses with `no_routing_decision_to_one_provider` unless that decision is `route_to_provider`
 * naming one provider the platform knows. This pins each way a decision can fail to be that -- absent, superseded,
 * watch-only, a provider nobody registered -- and pins that the provider the shipment is made for is the one the
 * DECISION names rather than the one the rule wanted, so a decision cannot be bypassed by writing a rule.
 *
 * Nothing about the buyer is read while the door is shut: the recipient call count is asserted beside every refusal,
 * because a gate that refuses after reading the buyer's address has already done the thing it exists to prevent.
 */
class AChannelOrderReachesAProviderOnlyThroughARecordedDecisionTest extends DispatchTestCase
{
    public function test_an_order_with_no_recorded_decision_is_refused_and_nothing_about_the_buyer_is_read(): void
    {
        $mapping = $this->placed();
        FulfillmentRoutingDecision::query()->delete();

        $outcome = $this->dispatcher()->dispatch($mapping->refresh());

        $this->assertSame(DispatchOutcome::BLOCKED, $outcome->state);
        $this->assertSame('no_routing_decision_to_one_provider', $outcome->reason);
        $this->assertNull($outcome->provider);
        $this->assertSame(0, DB::table('orders')->count(), 'an order with no decision was turned into an internal order');
        $this->assertSame(0, $this->recipientReads(), 'the buyer was read although the gate was shut');
    }

    public function test_a_decision_that_has_been_superseded_is_no_longer_a_door(): void
    {
        $mapping = $this->placed();
        FulfillmentRoutingDecision::query()->update(['is_current' => false]);

        $outcome = $this->dispatcher()->dispatch($mapping->refresh());

        $this->assertSame('no_routing_decision_to_one_provider', $outcome->reason);
        $this->assertSame([0, 0], [DB::table('orders')->count(), $this->recipientReads()]);
    }

    public function test_a_decision_that_only_watches_the_order_is_not_a_decision_to_ship_it(): void
    {
        $mapping = $this->placed();
        FulfillmentRoutingDecision::query()->update(['action' => RoutingAction::MonitorOnly->value]);

        $outcome = $this->dispatcher()->dispatch($mapping->refresh());

        $this->assertSame('no_routing_decision_to_one_provider', $outcome->reason);
        $this->assertSame([0, 0], [DB::table('orders')->count(), $this->recipientReads()]);
    }

    public function test_a_decision_that_waits_for_a_person_is_not_a_decision_to_ship_it(): void
    {
        $mapping = $this->placed();
        FulfillmentRoutingDecision::query()->update(['action' => RoutingAction::ManualReview->value, 'provider' => null]);

        $outcome = $this->dispatcher()->dispatch($mapping->refresh());

        $this->assertSame('no_routing_decision_to_one_provider', $outcome->reason);
        $this->assertSame([0, 0], [DB::table('orders')->count(), $this->recipientReads()]);
    }

    public function test_a_decision_naming_a_provider_the_platform_does_not_know_is_no_decision_at_all(): void
    {
        $mapping = $this->placed();
        FulfillmentRoutingDecision::query()->update(['action' => RoutingAction::RouteToProvider->value, 'provider' => 'a_carrier_nobody_registered']);

        $outcome = $this->dispatcher()->dispatch($mapping->refresh());

        $this->assertSame('no_routing_decision_to_one_provider', $outcome->reason);
        $this->assertSame([0, 0], [DB::table('orders')->count(), $this->recipientReads()]);
    }

    public function test_the_recorded_decision_is_what_lets_the_order_through_and_names_the_provider_it_is_shipped_with(): void
    {
        $mapping = $this->placed();

        $decision = FulfillmentRoutingDecision::where('external_order_mapping_id', $mapping->id)->where('is_current', true)->firstOrFail();
        $this->assertSame([RoutingAction::RouteToProvider->value, 'torod_point'], [$decision->action, $decision->provider]);

        $outcome = $this->dispatcher()->dispatch($mapping->refresh());

        $this->assertSame(DispatchOutcome::MATERIALIZED, $outcome->state);
        $this->assertSame('torod_point', $outcome->provider);
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_the_shipment_follows_the_decisions_provider_and_not_the_rule_that_wanted_another(): void
    {
        $mapping = $this->placed();
        FulfillmentRoutingDecision::query()->update(['provider' => 'm5azn']);

        $outcome = $this->dispatcher()->dispatch($mapping->refresh());

        $this->assertSame(DispatchOutcome::BLOCKED, $outcome->state);
        $this->assertContains('provider_mapping_not_approved', $outcome->blockers, 'the gate judged the lines against the rule\'s provider rather than the decision\'s');
        $this->assertSame([0, 0], [DB::table('orders')->count(), $this->recipientReads()]);
    }
}
