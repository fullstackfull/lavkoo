<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing an account of OTO is kept for: a company, a market, an origin, a brand, a branch or a service. A kind nobody bound is not a limit.
 *
 * @property int $oto_account_id
 * @property string $kind
 * @property string $value
 */
class OtoAccountBinding extends Model
{
    public const COMPANY = 'company';
    public const MARKET = 'market';
    public const ORIGIN = 'origin';
    public const BRAND = 'brand';
    public const BRANCH = 'branch';
    public const SERVICE = 'service';

    public const KINDS = [self::COMPANY, self::MARKET, self::ORIGIN, self::BRAND, self::BRANCH, self::SERVICE];

    protected $table = 'oto_account_bindings';

    protected $fillable = ['oto_account_id', 'kind', 'value'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(OtoAccount::class, 'oto_account_id');
    }
}
