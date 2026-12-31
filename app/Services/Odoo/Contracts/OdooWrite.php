<?php

namespace App\Services\Odoo\Contracts;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;

/** One thing we may do in Odoo: one name, one model, one method, the fields it may fill. */
interface OdooWrite
{
    /** `sales.create_order`, `invoicing.post_invoice`: what a switch, a right, an approval and the trail call it. */
    public function name(): string;

    public function domain(): OdooDomain;

    public function model(): string;

    /** `create`, `write`, or a business method of the model that the operation is registered with. */
    public function method(): string;

    /** The record it acts on; null for `create`. */
    public function on(): ?RemoteRef;

    /** What it stands for here. */
    public function of(): LocalRef;

    /** @return list<string> fields outside this list are refused before anything is sent */
    public function mayFill(): array;

    /** @return array<string, mixed> */
    public function values(): array;

    /** @return list<array{0: string, 1: string, 2: mixed}|string> how what an earlier attempt left behind is found */
    public function wouldBeFoundBy(): array;

    /** Whether what was found is this very thing: the company, the partner, the amount, and not the reference alone. */
    public function is(RemoteRecord $found): bool;

    /** The approval it needs beside its switch, bound to version, target and amount; null where the policy alone is enough. */
    public function needsApproval(): ?string;
}
