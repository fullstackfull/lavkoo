<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;

/** Which class of goods a product or a category is in for the tax of one country, with its evidence. */
class OdooTaxGoodsClass extends Model
{
    protected $table = 'odoo_tax_goods_classes';

    protected $guarded = [];

    protected $casts = [
        'legal_entity_id' => 'integer',
        'subject_id' => 'integer',
        'confirmed_by' => 'integer',
    ];

    /** A restricted employee reads only the rows of their own companies; a run in the background reads all. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }
}
