<?php

namespace App\Enums\SalesChannels;

/**
 * What a call that changes something at a channel does there. A market that has been stopped refuses the second kind and goes on sending
 * the first (I2-09, GCC-12, A1-02): the buyer of an order that was already placed is still owed the parcel, the papers and the money, and
 * the marketplace still counts the order against the shop.
 */
enum ChannelWriteSide: string
{
    /** Serves an order a buyer has placed: its shipment, its papers, a line that cannot be supplied, its return, and how orders reach us. */
    case FinishesAPlacedOrder = 'finishes_a_placed_order';

    /** Changes what a buyer is shown or may buy: a price, a quantity, a listing or its content. */
    case ChangesWhatIsOffered = 'changes_what_is_offered';
}
