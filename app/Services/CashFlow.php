<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Payment;
use Illuminate\Support\Collection;

/**
 * ترازنامهٔ جریان نقدی به تفکیک ماه شمسی (شماره 79).
 *
 * صورت سود و زیان «درآمد» را با جمع خالص پرداخت‌ها حساب می‌کند؛ در جریان
 * نقدی ورودی و برگشتی و خروجی جدا می‌شوند تا معکوس‌شدن یک پرداخت اشتباه
 * پنهان نشود. «ماندهٔ انباشته» تنها داخل بازهٔ انتخاب‌شده محاسبه می‌شود،
 * چون موجودی افتتاحیه در سامانه ثبت نمی‌شود — نباید آن را موجودی
 * واقعی حساب بانکی پنداشت.
 */
class CashFlow
{
    public function __construct(private readonly ProfitAndLoss $pnl) {}

    /**
     * @return Collection<int, array{month: string, label: string, inflow: int, refunds: int, outflow: int, net: int, balance: int}>
     */
    public function monthly(?string $from = null, ?string $to = null): Collection
    {
        $payments = Payment::query()
            ->when($from, fn ($q) => $q->whereDate('paid_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('paid_at', '<=', $to))
            ->get();

        $expenses = Expense::query()
            ->when($from, fn ($q) => $q->whereDate('spent_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('spent_at', '<=', $to))
            ->get();

        $inflow = $this->byMonth($payments->filter(fn (Payment $p) => $p->amount > 0), 'paid_at');
        $refunds = $this->byMonth($payments->filter(fn (Payment $p) => $p->amount < 0), 'paid_at');
        $outflow = $this->byMonth($expenses, 'spent_at');

        $balance = 0;

        return $this->pnl->monthKeys($from, $to)->map(function (string $month) use ($inflow, $refunds, $outflow, &$balance) {
            $in = (int) ($inflow[$month] ?? 0);
            $refund = abs((int) ($refunds[$month] ?? 0));
            $out = (int) ($outflow[$month] ?? 0);
            $net = $in - $refund - $out;
            $balance += $net;

            return [
                'month' => $month,
                'label' => to_persian_digits($month),
                'inflow' => $in,
                'refunds' => $refund,
                'outflow' => $out,
                'net' => $net,
                'balance' => $balance,
            ];
        })->values();
    }

    /** @return array{inflow: int, refunds: int, outflow: int, net: int, balance: int} */
    public function totals(Collection $rows): array
    {
        return [
            'inflow' => (int) $rows->sum('inflow'),
            'refunds' => (int) $rows->sum('refunds'),
            'outflow' => (int) $rows->sum('outflow'),
            'net' => (int) $rows->sum('net'),
            'balance' => (int) ($rows->last()['balance'] ?? 0),
        ];
    }

    /**
     * @param  Collection<int, Payment|Expense>  $rows
     * @return array<string, int>
     */
    private function byMonth(Collection $rows, string $column): array
    {
        return $rows
            ->groupBy(fn ($row) => jalali_date($row->{$column}, 'Y/m'))
            ->map(fn (Collection $group) => (int) $group->sum('amount'))
            ->all();
    }
}
