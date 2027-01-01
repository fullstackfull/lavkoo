<?php

namespace App\Enums\Odoo;

/** How a write ended. Only the first two are an answer; what is unknown waits for a person and is never sent a second time by a machine. */
enum WriteResult: string
{
    case Done = 'done';
    /** Odoo held it already, under the same reference and in the same company. */
    case FoundThere = 'found_there';
    /** Nothing left this server, or Odoo proved that it did nothing. */
    case NotDone = 'not_done';
    case Unknown = 'unknown';
    /** A switch, a policy, a missing right or approval held it back. */
    case HeldBack = 'held_back';
}
