<?php

namespace App\Services\Odoo\Channels\Contracts;

use App\Models\ChannelStatement;

/**
 * For a part that keeps something of its own beside the statements of a source. Tag: `channels.statements.hears`.
 *
 * Called inside the transaction of the change, so what it throws undoes the change too. It is called for every source: look at `source->kind` first.
 */
interface HearsOfStatements
{
    public function taken(ChannelStatement $statement): void;

    /** The kind of some of its lines, or whether they count, was decided by a person. */
    public function changed(ChannelStatement $statement): void;

    public function approved(ChannelStatement $statement): void;

    public function takenBack(ChannelStatement $statement): void;
}
