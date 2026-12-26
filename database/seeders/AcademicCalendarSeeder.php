<?php

namespace Database\Seeders;

use App\Models\AcademicTerm;
use App\Models\Holiday;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * تقویم رسمی نمونه: سال تحصیلی جاری و تعطیلات ثابت (issue #78).
 *
 * تعطیلات با تاریخ شمسی نوشته و به میلادی تبدیل می‌شوند — همان قرارداد R1
 * که در کل پروژه استفاده می‌شود.
 */
class AcademicCalendarSeeder extends Seeder
{
    /**
     * تعطیلات ثابتِ تقویم رسمی Iran (ماه/روز شمسی).
     *
     * @var list<array{0: int, 1: int, 2: string}>
     */
    private const FIXED_HOLIDAYS = [
        [1, 1, 'نوروز'],
        [1, 2, 'نوروز'],
        [1, 3, 'نوروز'],
        [1, 4, 'نوروز'],
        [1, 12, 'روز جمهوری اسلامی ایران'],
        [1, 13, 'روز طبیعت'],
        [3, 14, 'رحلت امام خمینی'],
        [3, 15, 'قیام ۱۵ خرداد'],
        [11, 22, 'پیروزی انقلاب اسلامی'],
        [12, 29, 'روز ملی‌شدن صنعت نفت'],
    ];

    public function run(): void
    {
        [$jy] = array_map('intval', explode('/', jalali_date(today())));

        // ── سال/ترم تحصیلی ─────────────────────────────────
        // اگر بازه‌ای از قبل هست (خود مدیر ساخته) دست نمی‌خورد؛ دو بازهٔ
        // هم‌پوشان مدل را در خطا می‌اندازد.
        if (! AcademicTerm::query()->exists()) {
            $name = 'سال تحصیلی '.to_persian_digits($jy).'–'.to_persian_digits($jy + 1);

            $term = AcademicTerm::create([
                'name' => $name,
                'starts_on' => miladi_date(sprintf('%04d/07/01', $jy)),
                'ends_on' => miladi_date(sprintf('%04d/03/31', $jy + 1)),
                'is_current' => true,
            ]);

            // سربرگ چاپی هم از تنظیمات می‌خواند؛ هم‌خوان شود
            Setting::put(Setting::ACADEMIC_YEAR, to_persian_digits($jy).'–'.to_persian_digits($jy + 1), 'academic');
            Setting::put(Setting::TERM, 'سال تحصیلی', 'academic');

            $this->command?->info("Seeded academic term: {$term->name}");
        }

        // ── تعطیلات رسمی ───────────────────────────────────
        $added = 0;

        foreach (self::FIXED_HOLIDAYS as [$month, $day, $name]) {
            $date = miladi_date(sprintf('%04d/%02d/%02d', $jy, $month, $day));

            // whereDate لازم است نه برابری رشته‌ای: cast تاریخ در sqlite مقدار را
            // «YYYY-MM-DD 00:00:00» ذخیره می‌کند و firstOrCreate با «YYYY-MM-DD»
            // آن را پیدا نمی‌کند و به unique می‌خورد
            $exists = Holiday::query()->whereDate('observed_on', $date)->exists();

            if (! $exists) {
                Holiday::create([
                    'name' => $name,
                    'observed_on' => $date,
                ]);

                $added++;
            }
        }

        $this->command?->info("Seeded {$added} new holidays (total ".Holiday::count().').');
    }
}
