<?php

namespace App\Models\Odoo\Matching;

use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One comparison of one period. */
class MatchingRun extends Model
{
    protected $table = 'odoo_matching_runs';

    protected $guarded = [];

    protected $casts = [
        'period_from' => 'date:Y-m-d',
        'period_until' => 'date:Y-m-d',
        'cut_at' => 'datetime',
        'finished_at' => 'datetime',
        'totals' => 'array',
    ];

    public const DAILY = 'daily';
    public const MONTH = 'month';
    public const BY_HAND = 'by_hand';
    public const CLOSING = 'closing';

    public const RUNNING = 'running';
    /** Every side that is needed was read to its end. */
    public const WHOLE = 'whole';
    /** Something needed was not, so no percentage is said. */
    public const WITH_GAPS = 'with_gaps';
    /** It was cut off; what it had written stands, and the next one goes over all of it again. */
    public const CUT = 'cut';

    /** An employee of some countries reads the rows of their own companies. Inert for whoever is not narrowed, and for every run. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }

    /** @return HasMany<MatchingRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(related: MatchingRead::class, foreignKey: 'odoo_matching_run_id')->orderBy('kind')->orderBy('id');
    }
}
