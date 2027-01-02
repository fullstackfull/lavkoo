<?php

namespace App\Enums\Fulfillment;

/**
 * Why a fulfillment is `held` instead of dispatched. Held is a safe state: nothing was sent, nothing is
 * lost, and an operator (or a fixed setting) releases it. Values double as translation keys.
 */
final class HoldReason
{
    public const PROVIDER_DISABLED = 'hold_provider_disabled';
    public const EXTERNAL_WRITES_DISABLED = 'hold_external_writes_disabled';
    public const AWAITING_APPROVAL = 'hold_awaiting_approval';
    public const PROVIDER_NOT_READY = 'hold_provider_not_ready';
    /** The carrier account it was sent under, or its order was placed under, is gone. No other company's account is used in its place. */
    public const ACCOUNT_MISSING = 'hold_account_missing';
    public const LIVE_SUBMISSION_UNPROVEN = 'hold_live_submission_unproven';
    public const BEFORE_GO_LIVE = 'hold_before_go_live';
    public const MAPPING_MISSING = 'hold_mapping_missing';
    public const MAPPING_NOT_APPROVED = 'hold_mapping_not_approved';
    public const STOCK_UNAVAILABLE = 'hold_stock_unavailable';
    public const MIXED_COD_BLOCKED = 'hold_mixed_cod_blocked';
    public const CURRENCY_UNCONVERTIBLE = 'hold_currency_unconvertible';
    public const CITY_UNMAPPED = 'hold_city_unmapped';
    /** The destination is outside the routes this provider declares it serves (H1-02). */
    public const ROUTE_UNSUPPORTED = 'hold_route_unsupported';
    public const ADDRESS_INCOMPLETE = 'hold_address_incomplete';
    public const PHONE_INVALID = 'hold_phone_invalid';
    public const ACKNOWLEDGEMENT_REQUIRED = 'hold_acknowledgement_required';
    public const GOODS_NOT_CLEARED = 'hold_goods_not_cleared';
    public const STOCK_TOO_OLD = 'hold_stock_too_old';
    public const DECISION_IS_OF_ANOTHER_ADDRESS = 'hold_decision_is_of_another_address';
    public const ALREADY_WITH_PROVIDER = 'hold_already_with_provider';
    /** By the owner's rules of who ships for whom nobody may carry it, it is undecided, or another company was chosen. */
    public const WHO_SHIPS = 'hold_who_ships';
    public const MANUAL = 'hold_manual';
    /** The agreement with this supplier says that Odoo asks them for the goods: a parcel sent from here as well would be a second request. */
    public const ODOO_SENDS_THE_REQUEST = 'hold_odoo_sends_the_request';
}
