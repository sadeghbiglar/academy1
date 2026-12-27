<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\Status;
use App\Enums\WeekDay;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\CourseEnrollment;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\StudentProfile;
use App\Support\ClassOccurrence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * اعداد داشبورد مدیریتی (شماره 59).
 *
 * همهٔ تاریخ‌ها شمسی‌اند (R1) و محاسبهٔ «امروز» و «ماه جاری» هم شمسی است:
 * ماه شمسی با ماه میلادی جور نیست، پس «درآمد ماه» اگر با startOfMonth()
 * میلادی حساب شود همیشه بخشی از ماهِ قبل و بعد را هم می‌آورد.
 *
 * مجوز در صفحه اعمال می‌شود، نه اینجا: این سرویس عدد می‌دهد و صفحه هر بخش
 * را فقط وقتی نشان می‌دهد که نقش اجازهٔ دیدنش را داشته باشد — همان قاعدهٔ
 * شمارش‌های قدیمی داشبورد.
 *
 * دو محدودیتِ داده که باید صریح بمانند:
 *   - حضور و غیاب تاریخ ندارد، فقط شناسهٔ جلسه. پس حضورِ جلسهٔ هفتگی را نمی‌شود
 *     به روزی نسبت داد و همهٔ محاسبه‌های روزانه فقط جلسه‌های تاریخ‌دارند.
 *   - «امروز» برای کلاس‌ها هر دو شکل جلسه را می‌بیند (تاریخ‌دار و الگوی هفتگی)،
 *     چون کلاسِ امروزِ الگویی واقعاً امروز برگزار می‌شود.
 */
class DashboardReport
{
    public function __construct(
        private readonly CalendarBuilder $calendar = new CalendarBuilder,
        private readonly ProfitAndLoss $pnl = new ProfitAndLoss,
        private readonly BalanceReport $balance = new BalanceReport,
        private readonly AcademicReport $academic = new AcademicReport,
    ) {}

    // ── کارت‌ها ─────────────────────────────────────────────

    /** دانش‌آموزانی که پروندهٔ فعال دارند؛ بدون پرونده یعنی هنوز فعال نشده. */
    public function activeStudents(): int
    {
        return StudentProfile::query()
            ->where('status', Status::Active->value)
            ->count();
    }

    /**
     * وقوع‌های کلاس امروز — جلسهٔ تاریخ‌دار و الگوی هفتگی هر دو.
     *
     * @return Collection<int, ClassOccurrence>
     */
    public function todaySessions(?int $teacherId = null): Collection
    {
        $today = today()->toDateString();

        return $this->calendar->forRange($today, $today, $teacherId);
    }

    /** وصولی ماه شمسیِ جاری. */
    public function monthIncome(): int
    {
        [$from, $to] = $this->currentJalaliMonthRange();

        return $this->pnl->income($from, $to);
    }

    /** شمار دانش‌آموزانی که ماندهٔ باز دارند. */
    public function debtors(): int
    {
        return $this->balance->debtorCount();
    }

    /**
     * نرخ حضور ماه جاری.
     *
     * @return array{rate: float|null, present: int, absent: int, excused: int, total: int}
     */
    public function attendanceRate(?int $teacherId = null): array
    {
        [$from, $to] = $this->currentJalaliMonthRange();

        return $this->academic->overallAttendanceRate($from, $to, $teacherId);
    }

    /** برچسب ماه جاری برای سربرگ کارت درآمد — شمسی، با ارقام فارسی. */
    public function currentMonthLabel(): string
    {
        return jalali_month_name((int) jalali_date(now(), 'm'))
            .' '
            .to_persian_digits(jalali_date(now(), 'Y'));
    }

    // ── نمودارها ────────────────────────────────────────────

    /**
     * ثبت‌نام هر ماه شمسی در N ماه اخیر، قدیمی‌ترین اول.
     *
     * لغوشده‌ها حساب نمی‌شوند: لغو یعنی «این آمد و رفت» و در آمارِ روند جایی
     * ندارد — وگرنه نمودار ماهی را نشان می‌دهد که ثبت‌نامش پس گرفته شده.
     *
     * @return Collection<int, array{key: string, label: string, year: int, month: int, from: string, to: string, value: int}>
     */
    public function enrollmentTrend(int $months = 6): Collection
    {
        return $this->recentMonths($months)->map(fn (array $month) => $month + [
            'value' => CourseEnrollment::query()
                ->whereNotIn('status', [EnrollmentStatus::Cancelled->value])
                // whereDate نه whereBetween: ستون‌های تاریخ در sqlite با ساعت
                // ذخیره می‌شوند ('Y-m-d H:i:s') و مقایسهٔ رشته‌ای، مرزِ آخرین
                // روزِ ماه را بیرون می‌زند — دقیقاً همان رکوردی که باید بیاید
                ->whereDate('enrolled_at', '>=', $month['from'])
                ->whereDate('enrolled_at', '<=', $month['to'])
                ->count(),
        ]);
    }

    /**
     * وصولی هر ماه شمسی در N ماه اخیر، قدیمی‌ترین اول.
     *
     * همان عددِ گزارش سود و زیان، به‌تک‌تکِ ماه‌ها؛ نمودار داشبورد و صفحهٔ
     * ProfitAndLoss نباید دو جواب متفاوت بدهند.
     *
     * @return Collection<int, array{key: string, label: string, year: int, month: int, from: string, to: string, value: int}>
     */
    public function incomeTrend(int $months = 6): Collection
    {
        return $this->recentMonths($months)->map(fn (array $month) => $month + [
            'value' => $this->pnl->income($month['from'], $month['to']),
        ]);
    }

    /**
     * هزینه هر ماه شمسی در N ماه اخیر، قدیمی‌ترین اول — جفتِ incomeTrend
     * برای نمودار درآمد و هزینه. همان عددهای صورت سود و زیان.
     *
     * @return Collection<int, array{key: string, label: string, year: int, month: int, from: string, to: string, value: int}>
     */
    public function expenseTrend(int $months = 6): Collection
    {
        return $this->recentMonths($months)->map(fn (array $month) => $month + [
            'value' => (int) $this->pnl->monthly($month['from'], $month['to'])->sum('expenses'),
        ]);
    }

    /**
     * حضور هر روز از هفتهٔ جاری، شنبه تا جمعه.
     *
     * @return Collection<int, array{date: string, day: WeekDay, label: string, short: string, present: int, late: int, absent: int, excused: int, total: int, rate: float|null}>
     */
    public function weeklyAttendance(?int $teacherId = null): Collection
    {
        $saturday = today()->subDays(WeekDay::fromDate(today())->value - 1);
        $friday = $saturday->copy()->addDays(6);

        $sessions = ClassSession::query()
            ->when($teacherId !== null, fn ($query) => $query->whereHas(
                'course',
                fn ($course) => $course->where('teacher_id', $teacherId),
            ))
            ->whereNotNull('session_date')
            // whereDate نه whereBetween: session_date با ساعت ذخیره می‌شود و
            // مقایسهٔ رشته‌ای جلسهٔ جمعه را بیرون از هفته می‌اندازد
            ->whereDate('session_date', '>=', $saturday->toDateString())
            ->whereDate('session_date', '<=', $friday->toDateString())
            ->get();

        $dateOfSession = [];

        foreach ($sessions as $session) {
            $dateOfSession[$session->id] = $session->session_date->format('Y-m-d');
        }

        $rows = $sessions->isEmpty()
            ? collect()
            : Attendance::query()->whereIn('class_session_id', array_keys($dateOfSession))->get();

        $byDate = $rows->groupBy(fn (Attendance $attendance) => $dateOfSession[$attendance->class_session_id] ?? null);

        return collect(range(0, 6))
            ->map(fn (int $offset) => $saturday->copy()->addDays($offset))
            ->map(function (Carbon $date) use ($byDate) {
                $summary = $this->academic->attendanceSummary($byDate->get($date->toDateString(), collect()));

                return [
                    'date' => $date->toDateString(),
                    'day' => WeekDay::fromDate($date),
                    'label' => WeekDay::fromDate($date)->label(),
                    'short' => WeekDay::fromDate($date)->shortLabel(),
                ] + $summary;
            });
    }

    // ── کارهای امروز ────────────────────────────────────────

    /**
     * غیبت‌های ثبت‌شده روی جلسه‌های تاریخ‌دارِ امروز.
     *
     * جلسهٔ هفتگی تاریخ ندارد، پس غیبتش را نمی‌شود به امروز نسبت داد —
     * نشان دادنش به‌جای امروز یعنی غیبتِ هفتهٔ پیش به‌عنوان «جدید».
     *
     * @return Collection<int, Attendance>
     */
    public function newAbsences(?int $teacherId = null): Collection
    {
        $sessionIds = ClassSession::query()
            ->when($teacherId !== null, fn ($query) => $query->whereHas(
                'course',
                fn ($course) => $course->where('teacher_id', $teacherId),
            ))
            ->whereDate('session_date', today()->toDateString())
            ->pluck('id');

        if ($sessionIds->isEmpty()) {
            return collect();
        }

        return Attendance::query()
            ->whereIn('class_session_id', $sessionIds)
            ->where('status', AttendanceStatus::Absent->value)
            ->with(['student', 'classSession.course'])
            ->orderBy('id')
            ->get();
    }

    /**
     * اقساطی که موعدشان رسیده و هنوز پوشش داده نشده‌اند.
     *
     * «سررسیدشده» شاملِ امروز می‌شود: موعدِ امروز رسیده است، منتظر فردا نمی‌مانیم.
     * فاکتورِ لغوشده حساب نمی‌شود چون دیگر طلبی در کار نیست.
     *
     * @return Collection<int, Installment>
     */
    public function dueInstallments(?int $limit = null): Collection
    {
        $invoiceIds = Installment::query()
            ->whereDate('due_at', '<=', today()->toDateString())
            ->distinct()
            ->pluck('invoice_id');

        if ($invoiceIds->isEmpty()) {
            return collect();
        }

        $invoices = Invoice::query()
            ->whereIn('id', $invoiceIds)
            ->whereNotIn('status', [InvoiceStatus::Cancelled->value])
            ->with('student')
            ->get();

        if ($invoices->isEmpty()) {
            return collect();
        }

        $due = $invoices
            ->flatMap(function (Invoice $invoice) {
                $today = today()->toDateString();

                return $invoice->overdueInstallments($today)
                    ->each(fn (Installment $installment) => $installment->setRelation('invoice', $invoice));
            })
            ->sortBy([['due_at', 'asc'], ['sequence', 'asc']])
            ->values();

        return $limit === null ? $due : $due->take($limit)->values();
    }

    // ── تاریخ شمسی ──────────────────────────────────────────

    /**
     * بازهٔ میلادیِ ماه شمسیِ جاری، شامل.
     *
     * @return array{0: string, 1: string}
     */
    public function currentJalaliMonthRange(): array
    {
        return $this->calendar->jalaliMonthRange(
            (int) jalali_date(now(), 'Y'),
            (int) jalali_date(now(), 'm'),
        );
    }

    /**
     * N ماه شمسیِ اخیر، از ماه جاری به عقب، با بازهٔ میلادیِ هر کدام.
     *
     * خروجی قدیمی‌ترین اول است چون نمودار از چپ به راست خوانده می‌شود.
     * ماه‌های خالی هم برمی‌گردند با صفر: حذفِ ماهِ بی‌فعالیت یعنی نمودار
     * فاصلهٔ زمانی را پنهان می‌کند.
     *
     * @return Collection<int, array{key: string, label: string, year: int, month: int, from: string, to: string}>
     */
    public function recentMonths(int $count = 6): Collection
    {
        $year = (int) jalali_date(now(), 'Y');
        $month = (int) jalali_date(now(), 'm');
        $months = collect();

        for ($i = 0; $i < $count; $i++) {
            [$from, $to] = $this->calendar->jalaliMonthRange($year, $month);

            $months->push([
                'key' => sprintf('%04d/%02d', $year, $month),
                'label' => jalali_month_name($month),
                'year' => $year,
                'month' => $month,
                'from' => $from,
                'to' => $to,
            ]);

            // یک ماه به عقب: روزِ پیش از اولِ ماه، آخرین روزِ ماهِ قبلِ شمسی است
            if ($month === 1) {
                $month = 12;
                $year--;
            } else {
                $month--;
            }
        }

        return $months->reverse()->values();
    }
}
