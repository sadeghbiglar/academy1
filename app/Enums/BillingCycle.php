<?php

namespace App\Enums;

/**
 * الگوی صدور خودکار شهریه (شماره 83).
 *
 * null یعنی دوره شهریهٔ خودکار ندارد و فاکتورش دستی صادر می‌شود؛
 * فقط دوره‌هایی که یکی از این سه الگو داشته باشند وارد برنامهٔ خودکار می‌شوند.
 */
enum BillingCycle: string
{
    case Once = 'once';             // یک‌بار برای کل دوره (با اقساط اختیاری)
    case Monthly = 'monthly';       // هر ماه شمسی، به تعداد دفعات
    case PerSession = 'per_session'; // هر جلسه/هفته، به تعداد دفعات

    public function label(): string
    {
        return match ($this) {
            self::Once => 'یک‌بار (کل دوره)',
            self::Monthly => 'ماهانه (شمسی)',
            self::PerSession => 'جلسه‌ای',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $cycle) => ['id' => $cycle->value, 'name' => $cycle->label()], self::cases());
    }
}
