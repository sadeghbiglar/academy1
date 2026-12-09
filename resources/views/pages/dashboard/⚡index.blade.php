<?php

use App\Enums\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\DashboardReport;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::academy')]
class extends Component {
    public string $title = 'داشبورد';

    public function render()
    {
        $user = auth()->user();
        $report = app(DashboardReport::class);

        // دبیر فقط کلاس‌های خودش را می‌بیند — همان قاعدهٔ صفحه‌های تقویم و
        // حضور و غیاب. بدون پروندهٔ استاد صفر می‌رود، نه «همهٔ کلاس‌ها»
        $teacherId = $user->isTeacher() ? ($user->teacher?->id ?? 0) : null;

        $canStudents = $user->canSee(Section::Students);
        $canTeachers = $user->canSee(Section::Teachers);
        $canSchedule = $user->canSee(Section::Schedule);
        $canFinance = $user->canSee(Section::Finance);
        $canAttendance = $user->canSee(Section::Attendance);
        $canEnrollments = $user->canSee(Section::Enrollments);

        // شمارش فقط برای نقش‌هایی که واقعاً به آن نیاز دارند. شمردن چیزی که
        // کاربر اجازه دیدنش را ندارد نشت اطلاعات است، حتی اگر فقط عدد باشد.
        $counts = [];

        if ($canStudents) {
            $counts['دانش‌آموزان'] = Student::count();
        }

        if ($canTeachers) {
            $counts['اساتید'] = Teacher::count();
        }

        $cards = [];

        if ($canStudents) {
            $cards[] = [
                'label' => 'دانش‌آموز فعال',
                'value' => $report->activeStudents(),
                'hint' => 'پروندهٔ فعال',
            ];
        }

        if ($canSchedule) {
            $cards[] = [
                'label' => 'کلاس امروز',
                'value' => $report->todaySessions($teacherId)->count(),
                'hint' => to_persian_digits(jalali_date(now())),
            ];
        }

        if ($canFinance) {
            $cards[] = [
                'label' => 'درآمد '.$report->currentMonthLabel(),
                'value' => $report->monthIncome(),
                'money' => true,
                'hint' => 'وصولی ماه جاری',
            ];

            $cards[] = [
                'label' => 'بدهکاران',
                'value' => $report->debtors(),
                'hint' => 'دارای ماندهٔ باز',
            ];
        }

        if ($canAttendance) {
            $rate = $report->attendanceRate($teacherId);

            $cards[] = [
                'label' => 'نرخ حضور ماه',
                'value' => $rate['rate'],
                'percent' => true,
                'hint' => $rate['total'] === 0
                    ? 'هنوز رکوردی ثبت نشده'
                    : 'از '.to_persian_digits($rate['total']).' رکورد',
            ];
        }

        $enrollments = $canEnrollments
            ? $this->bars($report->enrollmentTrend(6), 'value')
            : null;

        $income = $canFinance
            ? $this->bars($report->incomeTrend(6), 'value')
            : null;

        $week = $canAttendance
            ? $this->weekBars($report->weeklyAttendance($teacherId))
            : null;

        $todayClasses = $canSchedule ? $report->todaySessions($teacherId) : collect();
        $dueInstallments = $canFinance ? $report->dueInstallments(8) : collect();
        $newAbsences = $canAttendance ? $report->newAbsences($teacherId) : collect();

        // بخش‌هایی که این نقش می‌بیند ولی هنوز ساخته نشده‌اند
        $pending = array_values(array_filter(
            Section::menuOrder(),
            fn (Section $section) => $user->canSee($section) && $section->url() === null,
        ));

        return view('pages.dashboard.index', compact(
            'counts',
            'cards',
            'enrollments',
            'income',
            'week',
            'todayClasses',
            'dueInstallments',
            'newAbsences',
            'canSchedule',
            'canFinance',
            'canAttendance',
            'pending',
        ));
    }

    /**
     * درصدِ بلندیِ هر ستون نسبت به بلندترین ستون — ارتفاع میلهٔ نمودار.
     *
     * ماهِ خالی صفر می‌ماند و حذف نمی‌شود: نموداری که ماه‌های بی‌فعالیت را
     * جا می‌اندازد فاصلهٔ زمانی را پنهان می‌کند و «رشد» را بزرگ‌تر نشان می‌دهد.
     *
     * @param  Collection<int, array>  $rows
     * @return Collection<int, array>
     */
    private function bars(Collection $rows, string $key): Collection
    {
        $max = max(1, (int) $rows->max($key));

        return $rows->map(fn (array $row) => $row + [
            'percent' => $row[$key] > 0 ? max(1, (int) round($row[$key] / $max * 100)) : 0,
        ]);
    }

    /**
     * میله‌های هفته: بلندی از مجموع روز، و تقسیم داخلِ میله از نسبت حاضرها.
     *
     * @param  Collection<int, array>  $days
     * @return Collection<int, array>
     */
    private function weekBars(Collection $days): Collection
    {
        $max = max(1, (int) $days->max('total'));

        return $days->map(fn (array $day) => $day + [
            'percent' => $day['total'] > 0 ? max(1, (int) round($day['total'] / $max * 100)) : 0,
            'presentPercent' => $day['total'] > 0
                ? (int) round($day['present'] * 100 / $day['total'])
                : 0,
        ]);
    }
}
?>
