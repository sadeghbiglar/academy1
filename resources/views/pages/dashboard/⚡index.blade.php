<?php

use App\Enums\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\DashboardReport;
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

        $charts = [];

        if ($canEnrollments) {
            $rows = $report->enrollmentTrend(6);

            $charts[] = [
                'id' => 'chart-enrollments',
                'title' => 'روند ثبت‌نام',
                'type' => 'bar',
                'labels' => $rows->pluck('label')->all(),
                'datasets' => [
                    ['label' => 'ثبت‌نام', 'data' => $rows->pluck('value')->all(), 'backgroundColor' => '#3b82f6'],
                ],
            ];
        }

        if ($canFinance) {
            // درآمد و هزینهٔ دوازده ماه اخیر؛ هر دو از یک منبع (ProfitAndLoss)
            $incomeRows = $report->incomeTrend(12);
            $expenseRows = $report->expenseTrend(12);

            $charts[] = [
                'id' => 'chart-finance',
                'title' => 'درآمد و هزینه ۱۲ ماه',
                'type' => 'bar',
                'labels' => $incomeRows->pluck('label')->all(),
                'datasets' => [
                    ['label' => 'درآمد', 'data' => $incomeRows->pluck('value')->all(), 'backgroundColor' => '#10b981'],
                    ['label' => 'هزینه', 'data' => $expenseRows->pluck('value')->all(), 'backgroundColor' => '#ef4444'],
                ],
            ];
        }

        if ($canAttendance) {
            $days = $report->weeklyAttendance($teacherId);

            $charts[] = [
                'id' => 'chart-attendance',
                'title' => 'حضور هفته',
                'type' => 'bar',
                'labels' => $days->pluck('short')->all(),
                'datasets' => [
                    ['label' => 'حاضر', 'data' => $days->pluck('present')->all(), 'backgroundColor' => '#22c55e'],
                    ['label' => 'غایب', 'data' => $days->pluck('absent')->all(), 'backgroundColor' => '#ef4444'],
                ],
            ];
        }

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
            'charts',
            'todayClasses',
            'dueInstallments',
            'newAbsences',
            'canSchedule',
            'canFinance',
            'canAttendance',
            'pending',
        ));
    }

}
?>
