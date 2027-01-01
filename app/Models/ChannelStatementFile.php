<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One file a person brought: a statement of a channel or of a bank. The file itself is not kept, only what tells it from another. */
class ChannelStatementFile extends Model
{
    protected $table = 'channel_statement_files';

    protected $fillable = ['what', 'source_id', 'bank_account_id', 'name', 'sha256', 'content_key', 'in_force', 'names_of_columns', 'lines_taken', 'lines_known', 'period_from', 'period_until', 'admin_id', 'taken_back_at'];

    protected $casts = ['source_id' => 'integer', 'bank_account_id' => 'integer', 'names_of_columns' => 'array', 'period_from' => 'date', 'period_until' => 'date', 'taken_back_at' => 'datetime'];

    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('in_force'));
    }
}
