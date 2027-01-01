<?php

namespace App\Enums\Fulfillment;

/** What a rule of the owner may ask about a parcel. How each is read stands in `ConditionsOfARule`, and which page offers it follows from its group. */
enum RuleFact: string
{
    case Market = 'market';
    case LegalEntity = 'legal_entity';
    case Branch = 'branch';
    case Channel = 'channel';
    case Seller = 'seller';
    case Supplier = 'supplier';
    case InfluencerShop = 'influencer_shop';
    case Customer = 'customer';
    case CustomerGroup = 'customer_group';

    case Warehouse = 'warehouse';
    case HeldBy = 'held_by';
    case FromCountry = 'from_country';
    case ToCountry = 'to_country';
    case Governorate = 'governorate';
    case City = 'city';
    case Centre = 'centre';
    case District = 'district';
    case Village = 'village';
    case Postcode = 'postcode';
    case Area = 'area';

    case Brand = 'brand';
    case Category = 'category';
    case Product = 'product';
    case Sku = 'sku';
    case StockKind = 'stock_kind';
    case GoodsKind = 'goods_kind';
    case SuppliedFrom = 'supplied_from';
    case Quantity = 'quantity';
    case Weight = 'weight';
    case LongestSide = 'longest_side';
    case Value = 'value';
    case IsMixed = 'is_mixed';

    case IsAbroad = 'is_abroad';
    case Speed = 'speed';
    case Weekday = 'weekday';
    case TimeOfDay = 'time_of_day';
    case DeliveryPolicy = 'delivery_policy';

    case Payment = 'payment';
    case Cash = 'cash';
    case Currency = 'currency';
    case CashCurrency = 'cash_currency';

    /** Nothing in the shop writes these down yet, so a page shows them and no rule may ask for them. */
    public function isRecorded(): bool
    {
        return !in_array($this, [self::Branch, self::Speed, self::DeliveryPolicy], true);
    }

    /** A line of the parcel answers it, and each line by itself. */
    public function isOfALine(): bool
    {
        return in_array($this, [self::Brand, self::Category, self::Product, self::Sku, self::StockKind, self::GoodsKind, self::SuppliedFrom], true);
    }

    /** Between two figures, and not out of a list. Weight is in grams, a side in millimetres, the time of day in minutes after midnight. */
    public function isAFigure(): bool
    {
        return in_array($this, [self::Quantity, self::Weight, self::LongestSide, self::Value, self::TimeOfDay, self::Cash], true);
    }

    /** A figure of money says nothing without its currency. */
    public function isMoney(): bool
    {
        return $this === self::Value || $this === self::Cash;
    }

    /** The row of the owner's table it stands in. */
    public function group(): string
    {
        return match ($this) {
            self::Market, self::LegalEntity, self::Branch, self::Channel, self::Seller, self::Supplier, self::InfluencerShop, self::Customer, self::CustomerGroup => 'who_sells',
            self::Warehouse, self::HeldBy, self::FromCountry, self::ToCountry, self::Governorate, self::City, self::Centre, self::District, self::Village, self::Postcode, self::Area => 'from_where_to_where',
            self::IsAbroad, self::Speed, self::Weekday, self::TimeOfDay, self::DeliveryPolicy => 'how_and_when',
            self::Payment, self::Cash, self::Currency, self::CashCurrency => 'payment',
            default => 'what',
        };
    }

    public function labelKey(): string
    {
        return 'rule_fact_' . $this->value;
    }
}
