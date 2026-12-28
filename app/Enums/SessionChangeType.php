<?php

namespace App\Enums;

/** نوع تغییر ثبت‌شده روی جلسه (شماره 70). */
enum SessionChangeType: string
{
    case Makeup = 'makeup';
    case Reschedule = 'reschedule';
    case RoomChange = 'room_change';

    public function label(): string
    {
        return match ($this) {
            self::Makeup => 'جلسهٔ جبرانی',
            self::Reschedule => 'تغییر زمان',
            self::RoomChange => 'تغییر اتاق',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Makeup => 'badge-success',
            self::Reschedule => 'badge-warning',
            self::RoomChange => 'badge-info',
        };
    }
}
