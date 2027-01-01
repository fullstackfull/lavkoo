<?php

namespace App\Enums\DirectSupply;

/** Where the goods of one line of a sale come from. Whose they are, who holds them and who sends them are three questions, and one word never answers all of them. */
enum GoodsSource: string
{
    case OwnWarehouse = 'own_warehouse';
    /** Our own goods, in the store of another company. */
    case OwnStockElsewhere = 'own_stock_elsewhere';
    /** Sent by the supplier straight to the customer. */
    case SupplierDirect = 'supplier_direct';
    /** Our own goods, held and sent by the marketplace. */
    case ChannelWarehouse = 'channel_warehouse';
    /** Our own goods, packed and sent by another company. */
    case OutsidePacker = 'outside_packer';
    /** The goods of a seller of the marketplace. */
    case Vendor = 'vendor';
    /** Nobody said it yet. */
    case Unknown = 'unknown';

    /** @return array{goods_of: string, held_by: string, sent_by: string} */
    public function parties(): array
    {
        [$goodsOf, $heldBy, $sentBy] = match ($this) {
            self::OwnWarehouse => ['shop', 'shop', 'shop'],
            self::OwnStockElsewhere => ['shop', 'other_company', 'shop'],
            self::SupplierDirect => ['supplier', 'supplier', 'supplier'],
            self::ChannelWarehouse => ['shop', 'channel', 'channel'],
            self::OutsidePacker => ['shop', 'other_company', 'other_company'],
            self::Vendor => ['vendor', 'vendor', 'vendor'],
            self::Unknown => ['unknown', 'unknown', 'unknown'],
        };

        return ['goods_of' => $goodsOf, 'held_by' => $heldBy, 'sent_by' => $sentBy];
    }

    public function label(): string
    {
        return match ($this) {
            self::OwnWarehouse => translate('goods_source_own_warehouse'),
            self::OwnStockElsewhere => translate('goods_source_own_stock_elsewhere'),
            self::SupplierDirect => translate('goods_source_supplier_direct'),
            self::ChannelWarehouse => translate('goods_source_channel_warehouse'),
            self::OutsidePacker => translate('goods_source_outside_packer'),
            self::Vendor => translate('goods_source_vendor'),
            self::Unknown => translate('goods_source_unknown'),
        };
    }
}
