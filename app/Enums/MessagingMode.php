<?php

namespace App\Enums;

/**
 * حالت ارسال (شماره 72).
 *
 * log یعنی فقط ثبت در لاگ برای آزمایش بدون هزینه و بدون تماس بیرونی؛
 * http یعنی فراخوانی واقعی درگاه با کلید API واردشده.
 */
enum MessagingMode: string
{
    case Log = 'log';
    case Http = 'http';

    public function label(): string
    {
        return match ($this) {
            self::Log => 'آزمایشی (ثبت در گزارش)',
            self::Http => 'واقعی (ارسال به درگاه)',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $mode) => ['id' => $mode->value, 'name' => $mode->label()], self::cases());
    }
}
