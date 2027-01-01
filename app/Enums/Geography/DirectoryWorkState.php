<?php

namespace App\Enums\Geography;

enum DirectoryWorkState: string
{
    case Waiting = 'waiting';
    case Building = 'building';
    case Installing = 'installing';
    /** The difference was counted and a person says whether it is published. */
    case Looked = 'looked';
    case Finished = 'finished';
    case Failed = 'failed';
    case Stopped = 'stopped';

    /** @return list<string> those the machine goes on with */
    public static function open(): array
    {
        return [self::Waiting->value, self::Building->value, self::Installing->value];
    }
}
