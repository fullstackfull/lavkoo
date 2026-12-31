<?php

namespace App\Models;

use App\Traits\IsWrittenOnce;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * One seller agreed to one version of the words they sell under.
 *
 * @property int $id
 * @property int $seller_id
 * @property string $version of {@see SellerAgreementText}
 * @property string $source panel or app
 * @property Carbon $agreed_at
 */
class SellerAgreement extends Model
{
    use IsWrittenOnce;

    public $timestamps = false;

    protected $fillable = ['seller_id', 'version', 'source', 'agreed_at'];

    protected $casts = ['seller_id' => 'integer', 'agreed_at' => 'datetime'];
}
