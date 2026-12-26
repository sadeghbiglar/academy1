<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * مقادیر پیش‌فرض تنظیمات آموزشگاه (issue #78).
 *
 * هر کلید فقط اگر مقدار نداشته باشد نوشته می‌شود؛ seed نباید تنظیماتی را که
 * مدیر آموزشگاه وارد کرده بازنویسی کند.
 */
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [Setting::ACADEMY_NAME, 'آموزشگاه نمونه', 'general'],
            [Setting::ACADEMY_PHONE, '02433221100', 'general'],
            [Setting::ACADEMY_ADDRESS, 'زنجان، خیابان آزادی', 'general'],
            [Setting::CURRENCY, 'تومان', 'finance'],
            [Setting::TAX_PERCENT, '0', 'finance'],
            [Setting::INVOICE_NEXT_NUMBER, '1001', 'finance'],
            [Setting::ATTENDANCE_WARNING, '15', 'general'],
        ];

        foreach ($defaults as [$key, $value, $group]) {
            if (Setting::get($key) === null) {
                Setting::put($key, $value, $group);
            }
        }

        $this->command?->info('Seeded academy settings (existing values kept).');
    }
}
