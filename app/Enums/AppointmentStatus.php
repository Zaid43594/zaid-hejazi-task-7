<?php

namespace App\Enums;

use App\Models\User;

enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Arrived = 'arrived';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::NoShow]);
    }

    public static function active(): array
    {
        return [self::Pending, self::Confirmed, self::Arrived, self::Completed];
    }

    public static function activeValues(): array
    {
        return array_map(fn(self $s) => $s->value, self::active());
    }
   
}
