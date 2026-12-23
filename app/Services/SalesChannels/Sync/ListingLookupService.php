<?php

namespace App\Services\SalesChannels\Sync;

use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\SalesChannels\ChannelConnectorRegistry;
use App\Services\SalesChannels\Contracts\FindsListingsByCode;
use App\Services\SalesChannels\Data\RemoteListing;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use RuntimeException;

/**
 * Finds an account's listings at a channel that answers only about the codes it is given (h:365), and records the ones it confirms.
 *
 * The codes come from a file the operator exported from the channel, which can hold every listing, or from our own products of the account's country,
 * which can hold only what we also sell. Either way the outcome is about the codes that were named: {@see ListingSyncService::markUnseen()} is never
 * called here, so a listing nobody asked about never looks as if it had left the channel.
 *
 * A code the channel confirms becomes a row that waits to be linked by a person. Nothing is linked, no price and no stock is sent.
 */
final class ListingLookupService
{
    public const CODES_IN_A_PAGE = 50;

    public function __construct(
        private readonly ChannelConnectorRegistry $connectors,
        private readonly ListingSyncService $listings,
        private readonly ProductMatcher $products,
        private readonly ChannelAccountCountry $accountCountry,
    ) {
    }

    /** @return list<string> the codes of our products an account of this country can sell; none where the platform has no catalogue for its country */
    public function codesOfOurProducts(SalesChannelAccount $account): array
    {
        return $this->accountCountry->sellsWhereWeHaveNoCatalogue($account) ? [] : $this->products->codes(country: $this->accountCountry->of($account));
    }

    /**
     * @param list<string> $codes
     * @return array{recorded: array<string, int>, found: int, holds_nothing: list<string>, not_answered: array<string, string>}
     */
    public function find(SalesChannelAccount $account, array $codes): array
    {
        $channel = $this->connectors->able($account, FindsListingsByCode::class);
        $outcome = ['recorded' => [], 'found' => 0, 'holds_nothing' => [], 'not_answered' => []];

        foreach (array_chunk($codes, self::CODES_IN_A_PAGE) as $number => $page) {
            try {
                $answer = $channel->findListings($account, $page);
            } catch (RuntimeException $unanswered) {
                // The channel is down, refuses the account or asks for a pause: whatever it is holds for the next page too, so none of the rest is asked.
                $outcome['not_answered'] += array_fill_keys(array_slice($codes, $number * self::CODES_IN_A_PAGE), $unanswered->getMessage());
                break;
            }
            foreach ($this->listings->sync($account, $this->besideWhatIsStored($account, $answer->found)) as $what => $count) {
                $outcome['recorded'][$what] = ($outcome['recorded'][$what] ?? 0) + $count;
            }
            $outcome['found'] += count($answer->found);
            $outcome['holds_nothing'] = [...$outcome['holds_nothing'], ...$answer->holdsNothing];
            $outcome['not_answered'] += $answer->notAnswered;
        }

        return $outcome;
    }

    /**
     * The answers laid over what the rows already say. An answer about a price and a quantity carries no title, no barcode and no product group, and
     * a sync writes what it is given, so without this a second look at a listing would wipe what an earlier reading or a person's draft put there.
     *
     * @param list<RemoteListing> $found
     * @return list<RemoteListing>
     */
    private function besideWhatIsStored(SalesChannelAccount $account, array $found): array
    {
        $stored = SalesChannelProductMapping::where('account_id', $account->id)
            ->whereIn('listing_key', array_map(static fn (RemoteListing $listing): string => $listing->listingKey, $found))
            ->get()->keyBy('listing_key');

        return array_map(static function (RemoteListing $listing) use ($stored): RemoteListing {
            $row = $stored->get($listing->listingKey);

            return $row === null ? $listing : new RemoteListing(
                listingKey: $listing->listingKey,
                sku: $listing->sku,
                externalId: $listing->externalId ?? $row->external_id,
                barcode: $listing->barcode ?? $row->external_barcode,
                parentId: $listing->parentId ?? $row->external_parent_id,
                title: $listing->title !== '' ? $listing->title : (string) $row->external_title,
                fulfillmentMode: $listing->fulfillmentMode ?? $row->fulfillment_mode,
                status: $listing->status,
                price: $listing->price,
                currency: $listing->currency,
                quantity: $listing->quantity,
                updatedAt: $listing->updatedAt,
                snapshot: array_replace((array) $row->snapshot, $listing->snapshot),
            );
        }, $found);
    }
}
