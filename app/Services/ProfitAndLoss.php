<?php

namespace App\Services;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * صورت سود و زیان یک بازه.
 *
 * درآمد اینجا «وصولی» است، نه «فاکتور صادرشده». سودِ فروشِ نسخه‌ای که هنوز
 * پرداخت نشده سود نیست؛ این عدد همان است که حساب آموزشگاه را نشان می‌دهد و
 * همان چیزی است که مالیات و اجاره باید سنجیده شود با آن.
 */
class ProfitAndLoss
{
    /** وصولی یک بازه. */
    public function income(?string $from = null, ?string $to = null): int
    {
        return (int) $this->payments($from, $to)->sum('amount');
    }

    /** هزینه یک بازه. */
    public function expenses(?string $from = null, ?string $to = null): int
    {
        return (int) $this->expenseRows($from, $to)->sum('amount');
    }

    /** سود یا زیان خالص. منفی یعنی زیان. */
    public function profit(?string $from = null, ?string $to = null): int
    {
        return $this->income($from, $to) - $this->expenses($from, $to);
    }

    public function isProfit(?string $from = null, ?string $to = null): bool
    {
        return $this->profit($from, $to) >= 0;
    }

    /**
     * هزینه‌ها به تفکیک دسته، بزرگ‌ترین اول.
     *
     * @return Collection<int, array{category: ExpenseCategory|null, label: string, total: int}>
     */
    public function byCategory(?string $from = null, ?string $to = null): Collection
    {
        return $this->expenseRows($from, $to)
            ->groupBy(fn (Expense $expense) => $expense->category?->value)
            ->map(function (Collection $rows, string $key) {
                $category = ExpenseCategory::tryFrom($key);

                return [
                    'category' => $category,
                    'label' => $category?->label() ?? 'نامشخص',
                    'total' => (int) $rows->sum('amount'),
                ];
            })
            ->sortByDesc('total')
            ->values();
    }

    /** تفکیک هزینه‌های ثابت از متغیر — ساختار سود به آن وابسته است. */
    public function fixedVsVariable(?string $from = null, ?string $to = null): array
    {
        $rows = $this->expenseRows($from, $to);

        $fixed = (int) $rows->filter(fn (Expense $e) => $e->category?->isFixed())->sum('amount');
        $variable = (int) $rows->reject(fn (Expense $e) => $e->category?->isFixed())->sum('amount');

        return ['fixed' => $fixed, 'variable' => $variable];
    }

    /**
     * درآمد و هزینهٔ هر ماه شمسی در یک بازه — برای نمودار.
     *
     * ماه‌های بدون فعالیت هم برگردانده می‌شوند با صفر. حذف ماه خالی یعنی نمودار
     * فاصلهٔ زمانی را پنهان می‌کند و «رشد» را بزرگ‌تر نشان می‌دهد.
     *
     * @return Collection<int, array{month: string, label: string, income: int, expenses: int, profit: int}>
     */
    public function monthly(?string $from = null, ?string $to = null): Collection
    {
        $months = $this->monthKeys($from, $to);

        $incomeByMonth = $this->payments($from, $to)
            ->groupBy(fn (Payment $payment) => jalali_date($payment->paid_at, 'Y/m'))
            ->map(fn (Collection $rows) => (int) $rows->sum('amount'));

        $expensesByMonth = $this->expenseRows($from, $to)
            ->groupBy(fn (Expense $expense) => jalali_date($expense->spent_at, 'Y/m'))
            ->map(fn (Collection $rows) => (int) $rows->sum('amount'));

        return $months->map(function (string $month) use ($incomeByMonth, $expensesByMonth) {
            $income = (int) ($incomeByMonth[$month] ?? 0);
            $expenses = (int) ($expensesByMonth[$month] ?? 0);

            return [
                'month' => $month,
                'label' => to_persian_digits($month),
                'income' => $income,
                'expenses' => $expenses,
                'profit' => $income - $expenses,
            ];
        });
    }

    /**
     * فهرست ماه‌های شمسی بین دو تاریخ میلادی.
     *
     * @return Collection<int, string>
     */
    /** فهرست ماه‌های شمسیِ بازه؛ سرویس‌های دیگر هم از همین محاسبه استفاده می‌کنند. */
    public function monthKeys(?string $from, ?string $to): Collection
    {
        $start = $from ? Carbon::parse($from)->startOfDay() : null;
        $end = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();

        // بدون تاریخ شروع، از اولین رکورد شروع می‌کنیم وگرنه نمودار شش ماه
        // عقب را خالی نشان می‌دهد
        $firstExpense = $this->expenseRows(null, null)->min('spent_at');
        $firstPayment = $this->payments(null, null)->min('paid_at');

        $earliest = collect([$firstExpense, $firstPayment])
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->startOfDay())
            ->sort()
            ->first();

        $start = $start ?? $earliest;

        if ($start === null) {
            // هیچ داده‌ای نیست: فقط ماه جاری
            return collect([jalali_date(now(), 'Y/m')]);
        }

        // فهرست ماه‌های شمسیِ بازه را مستقیم روی شمارهٔ ماه شمسی می‌شماریم.
        // پیمودن ماه‌های میلادی یک ماه شمسی را از قلم می‌انداخت: مثلاً دی از
        // ۲۲ دسامبر شروع می‌شود و ۱ ژانویه (که هنوز دی است) ماهِ بعدی را
        // می‌ساخت، پس بازهٔ «تا ۵ دی» اصلاً سطر دی نداشت. حساب صحیح بالا هم
        // به روزِ Jalalian نیاز ندارد؛ فقط سال و ماه.
        $first = jalali_date($start, 'Y/m');
        $last = jalali_date($end, 'Y/m');

        [$year, $month] = array_map('intval', explode('/', $first));
        [$lastYear, $lastMonth] = array_map('intval', explode('/', $last));

        $months = collect();

        while ($year < $lastYear || ($year === $lastYear && $month <= $lastMonth)) {
            $months->push(sprintf('%04d/%02d', $year, $month));

            if (++$month > 12) {
                $month = 1;
                $year++;
            }
        }

        return $months;
    }

    /** @return Collection<int, Payment> */
    private function payments(?string $from, ?string $to): Collection
    {
        return Payment::query()
            ->when($from, fn ($q) => $q->whereDate('paid_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('paid_at', '<=', $to))
            ->get();
    }

    /** @return Collection<int, Expense> */
    private function expenseRows(?string $from, ?string $to): Collection
    {
        return Expense::query()
            ->when($from, fn ($q) => $q->whereDate('spent_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('spent_at', '<=', $to))
            ->get();
    }
}
