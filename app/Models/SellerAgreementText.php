<?php

namespace App\Models;

use App\Traits\IsWrittenOnce;
use Illuminate\Database\Eloquent\Model;

/**
 * The words sellers agreed to, as they stood. They are known by their hash, so the same words are kept once.
 *
 * @property int $id
 * @property string $version
 * @property string|null $title
 * @property string $words
 */
class SellerAgreementText extends Model
{
    use IsWrittenOnce;

    public const UPDATED_AT = null;

    protected $fillable = ['version', 'title', 'words'];
}
