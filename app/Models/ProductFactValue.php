<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one product tells of a fact: one of its choices, or words by language.
 *
 * @property int $product_id
 * @property int $product_fact_id
 * @property int|null $product_fact_choice_id
 * @property array<string, string>|null $words
 */
class ProductFactValue extends Model
{
    protected $fillable = ['product_id', 'product_fact_id', 'product_fact_choice_id', 'words'];

    protected $casts = [
        'product_id' => 'integer',
        'product_fact_id' => 'integer',
        'product_fact_choice_id' => 'integer',
        'words' => 'array',
    ];
}
