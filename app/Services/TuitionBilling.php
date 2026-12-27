<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\EnrollmentStatus;
use App\Models\CourseEnrollment;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Morilog\Jalali\Jalalian;

/**
 * صدور خودکار شهریهٔ ثبت‌نامی‌ها (شماره 83).
 *
 * تکرارپذیری دو لایه دارد: کلید `billing_period` روی فاکتور بررسی می‌شود و
 * ایندکس یکتا `(student_id, course_id, billing_period)` هم اجرای هم‌زمان دو
 * proses را متوقف می‌کند. اجرای دوم همین command هیچ فاکتور تکراریی نسازد.
 *
 * ماه‌ها و تاریخ‌ها شمسی‌اند (R1): «ماهانه» یعنی روزاول هر ماهِ شمسی، نه
 * روزاول ماه میلادی.
 */
class TuitionBilling
{
    /** @return array{created: int, skipped: int} */
    public function run(?string $on = null, ?User $by = null): array
    {
        $today = $on !== null ? Carbon::parse($on)->startOfDay() : today();
        $created = 0;
        $skipped = 0;

        $enrollments = CourseEnrollment::query()
            ->where('status', EnrollmentStatus::Confirmed->value)
            ->whereHas('course', fn ($query) => $query
                ->whereNotNull('billing_cycle')
                ->where('base_fee', '>', 0))
            ->with(['student', 'course'])
            ->orderBy('id')
            ->get();

        foreach ($enrollments as $enrollment) {
            $course = $enrollment->course;
            $start = Carbon::parse($enrollment->enrolled_at)->startOfDay();

            if ($start->gt($today)) {
                continue;
            }

            foreach ($this->periods($enrollment, $today) as $period) {
                $exists = Invoice::query()
                    ->where('student_id', $enrollment->student_id)
                    ->where('course_id', $course->id)
                    ->where('billing_period', $period['key'])
                    ->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                try {
                    $invoice = Invoice::issue(
                        $enrollment->student,
                        $course,
                        $period['amount'],
                        dueAt: $period['due'],
                        notes: $period['notes'],
                        billingPeriod: $period['key'],
                    );
                } catch (UniqueConstraintViolationException) {
                    // دو اجرای هم‌زمان: برنده یکی بود، دیگری رد شد
                    $skipped++;

                    continue;
                }

                $created++;

                // دورهٔ «یک‌بار» که قسطی است یک فاکتور کامل با برنامهٔ اقساط دارد؛
                // در دو الگوی دیگر هر دورهٔ شهریه خودش یک فاکتور مستقل است
                if ($period['installments'] > 1) {
                    $shamsiStart = Jalalian::fromCarbon($start);

                    $dueDates = collect(range(1, $period['installments']))
                        ->map(fn (int $step) => $shamsiStart->addMonths($step)->toCarbon()->toDateString())
                        ->all();

                    Installment::plan($invoice, $dueDates, $by);
                }
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * فهرست دوره‌های شهریهٔ سررسیدشده تا تاریخ $on.
     *
     * @return array<int, array{key: string, due: string, amount: int, notes: string, installments: int}>
     */
    private function periods(CourseEnrollment $enrollment, Carbon $on): array
    {
        $course = $enrollment->course;
        $count = $course->billingPeriods();
        $start = Carbon::parse($enrollment->enrolled_at)->startOfDay();
        $shamsiStart = Jalalian::fromCarbon($start);

        if ($course->billing_cycle === BillingCycle::Once) {
            return [[
                'key' => 'once:'.$shamsiStart->format('Y/m'),
                'due' => $start->toDateString(),
                'amount' => (int) $course->base_fee,
                'notes' => 'شهریهٔ یک‌بارهٔ دوره',
                'installments' => $count,
            ]];
        }

        $amounts = $this->splitAmount((int) $course->base_fee, $count);
        $periods = [];

        for ($i = 0; $i < $count; $i++) {
            if ($course->billing_cycle === BillingCycle::Monthly) {
                $month = $i === 0 ? $shamsiStart : $shamsiStart->addMonths($i);
                $due = Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/01', $month->getYear(), $month->getMonth()))
                    ->toCarbon()
                    ->toDateString();
                $key = 'monthly:'.$month->format('Y/m');
                $notes = 'شهریهٔ '.jalali_month_name($month->getMonth()).' '.to_persian_digits($month->getYear());
            } else {
                $due = (clone $start)->addDays(7 * $i)->toDateString();
                $key = 'session:'.($i + 1);
                $notes = 'شهریهٔ جلسهٔ '.to_persian_digits($i + 1);
            }

            // دوره‌های آینده نباید زودتر از موعد صادر شوند
            if (Carbon::parse($due)->gt($on)) {
                break;
            }

            $periods[] = [
                'key' => $key,
                'due' => $due,
                'amount' => $amounts[$i],
                'notes' => $notes,
                'installments' => 1,
            ];
        }

        return $periods;
    }

    /** تقسیم مبلغ با باقی‌مانده در آخرین قسط، همان قرارداد Installment::plan. */
    private function splitAmount(int $amount, int $count): array
    {
        $share = intdiv($amount, $count);
        $remainder = $amount % $count;
        $parts = [];

        for ($i = 0; $i < $count; $i++) {
            $parts[] = $share + ($i === $count - 1 ? $remainder : 0);
        }

        return $parts;
    }
}
