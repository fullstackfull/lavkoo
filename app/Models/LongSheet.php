<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $panel admin | seller, which is also the name of the guard
 * @property int $user_id
 * @property int|null $staff_id the person of the seller's team who asked for it
 * @property string $address
 * @property array<string, mixed>|null $asked_with the session it was asked in until the sheet is written, and then the countries of the employee it was written with
 * @property int $lines
 * @property string $status
 * @property string|null $name
 * @property string|null $path
 */
class LongSheet extends Model
{
    public const WAITING = 'waiting';
    public const WRITING = 'writing';
    public const READY = 'ready';
    public const FAILED = 'failed';

    protected $fillable = ['panel', 'user_id', 'staff_id', 'address', 'address_hash', 'asked_with', 'lines', 'status', 'name', 'path', 'ready_at'];

    protected $hidden = ['asked_with', 'path'];

    protected $casts = ['user_id' => 'integer', 'staff_id' => 'integer', 'lines' => 'integer', 'ready_at' => 'datetime'];

    /** Kept as a session is kept, whole and encrypted: it holds objects that an array would not bring back. */
    protected function askedWith(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $kept): ?array => $kept === null ? null : decrypt($kept),
            set: static fn (?array $asked): ?string => $asked === null ? null : encrypt($asked),
        );
    }
}
