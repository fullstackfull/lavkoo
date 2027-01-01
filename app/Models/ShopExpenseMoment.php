<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something that happened to an expense. Rows are added and never changed. */
class ShopExpenseMoment extends Model
{
    protected $table = 'shop_expense_moments';

    protected $guarded = ['id'];

    protected $casts = [
        'expense_id' => 'integer',
        'admin_id' => 'integer',
        'facts' => 'array',
    ];

    /** Why it happened, in the words of a person or in ours; the name of a paper where it was about one. */
    public function said(): ?string
    {
        $reason = $this->facts['reason'] ?? $this->facts['why'] ?? null;

        return match (true) {
            $reason === null => $this->facts['name'] ?? null,
            str_starts_with((string) $reason, 'expense_') => strtr(translate($reason), (array) ($this->facts['named'] ?? [])),
            default => (string) $reason,
        };
    }
}
