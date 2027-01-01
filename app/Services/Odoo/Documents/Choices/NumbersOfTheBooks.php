<?php

namespace App\Services\Odoo\Documents\Choices;

use App\Enums\Odoo\OdooDomain;

/** The records of Odoo a scope names for its documents, each by its field on the page: where it is kept, and the list it is chosen from. */
final class NumbersOfTheBooks
{
    public const OF_INVOICES = [
        'sale_journal' => [OdooDomain::Invoicing, NamesOfTheBooks::SALE_JOURNALS],
        'credit_note_journal' => [OdooDomain::Returns, NamesOfTheBooks::SALE_JOURNALS],
        'shipping_product' => [OdooDomain::Invoicing, NamesOfTheBooks::SERVICES],
        'guest_partner' => [OdooDomain::Invoicing, NamesOfTheBooks::GUESTS],
    ];

    public const OF_COMMISSIONS = [
        'commission_journal' => [OdooDomain::Commissions, NamesOfTheBooks::SALE_JOURNALS],
        'commission_product' => [OdooDomain::Commissions, NamesOfTheBooks::SERVICES],
        'creator_journal' => [OdooDomain::Commissions, NamesOfTheBooks::BILL_JOURNALS],
        'creator_product' => [OdooDomain::Commissions, NamesOfTheBooks::SERVICES],
    ];

    public const OF_SELLERS = [
        'agent_product' => [OdooDomain::Invoicing, NamesOfTheBooks::SERVICES],
        'seller_share_product' => [OdooDomain::Commissions, NamesOfTheBooks::SERVICES],
        'seller_share_journal' => [OdooDomain::Commissions, NamesOfTheBooks::BILL_JOURNALS],
        'seller_goods_product' => [OdooDomain::Commissions, NamesOfTheBooks::SERVICES],
        'seller_goods_journal' => [OdooDomain::Commissions, NamesOfTheBooks::BILL_JOURNALS],
    ];

    public const OF_ENTRIES = [
        DocumentChoices::ENTRY_JOURNAL => [OdooDomain::Payments, NamesOfTheBooks::ENTRY_JOURNALS],
    ];

    public const ALL = self::OF_INVOICES + self::OF_COMMISSIONS + self::OF_SELLERS + self::OF_ENTRIES;

    /** Each paper whose tax a person decides, and the taxes it is chosen from. */
    public const TAXES = [
        'commission' => NamesOfTheBooks::SALE_TAXES,
        'creator' => NamesOfTheBooks::TAXES,
        'seller_goods' => NamesOfTheBooks::TAXES,
    ];

    public static function settingOf(string $field): string
    {
        return self::ALL[$field][0]->value . ".{$field}";
    }

    public static function taxesOf(string $paper): string
    {
        return OdooDomain::Commissions->value . ".{$paper}_taxes";
    }
}
