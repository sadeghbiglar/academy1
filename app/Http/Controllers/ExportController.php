<?php

namespace App\Http\Controllers;

use App\Models\Discipline;
use App\Models\Student;
use App\Services\AcademicReport;
use App\Services\BalanceReport;
use App\Services\CashFlow;
use App\Services\ExportService;
use App\Services\ProfitAndLoss;
use App\Services\TeacherHours;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * خروجی گزارش‌ها: Excel برای کار داده‌ای، PDF برای چاپ (شماره 60).
 *
 * مجوزِ هر مسیر خروجی دقیقاً همان مجوزِ صفحهٔ همان گزارش است. اینجا جدا
 * نوشته شده چون دادهٔ فایل با دادهٔ صفحه فرق دارد: صفحه شیء می‌خواهد،
 * فایل متنِ آمادهٔ نمایش می‌خواهد. تکرارِ همان کوئری‌ها ارزان‌تر از
 * خراب‌کدنِ شکلِ صفحه است.
 *
 * بازه همیشه شمسی از کاربر می‌آید (یا ISO از صفحه‌های Livewire) و پیش از
 * اعمال، میلادی می‌شود؛ تبدیلِ جامانده یعنی گزارشِ بی‌صداِ غلط.
 */
class ExportController extends Controller
{
    public function __construct(
        private readonly ExportService $exports,
        private readonly BalanceReport $balances,
        private readonly AcademicReport $academic,
        private readonly ProfitAndLoss $pnl,
        private readonly CashFlow $cashFlow,
        private readonly TeacherHours $hours,
    ) {}

    /** گزارش وصولی و بدهکاران. */
    public function balances(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        $rows = $this->balances->build(
            Student::query()->orderBy('id')->get(),
            $from,
            $to,
        );

        if ($request->boolean('only_debtors')) {
            $rows = $rows->filter(fn (array $row) => $row['outstanding'] > 0)->values();
        }

        return $this->respond(
            $request,
            'balances',
            'گزارش وصولی و بدهکاران',
            ['دانش‌آموز', 'کد ملی', 'جمع فاکتور', 'پرداخت‌شده', 'مانده', 'آخرین پرداخت', 'وضعیت'],
            $rows->map(fn (array $row) => [
                $row['student']->full_name,
                $row['student']->national_code,
                $row['total'],
                $row['paid'],
                $row['outstanding'],
                $row['last_paid_at'],
                $row['status'],
            ])->all(),
        );
    }

    /** گزارش‌های آموزشی: حضور و میانگین نمره. */
    public function academic(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        $rows = Student::query()->orderBy('id')->get()->map(function (Student $student) use ($from, $to) {
            $attendance = $this->academic->attendanceFor($student, $from, $to);

            return [
                $student->full_name,
                $student->national_code,
                $attendance['rate'],
                $attendance['present'],
                $attendance['absent'],
                $attendance['excused'],
                $this->academic->rawAverage($student, $from, $to),
            ];
        });

        return $this->respond(
            $request,
            'academic',
            'گزارش‌های آموزشی',
            ['دانش‌آموز', 'کد ملی', 'درصد حضور', 'حاضر', 'غایب', 'موجه', 'میانگین نمره'],
            $rows->all(),
        );
    }

    /** درآمد، هزینه و سود به تفکیک ماه شمسی. */
    public function profitAndLoss(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        $rows = $this->pnl->monthly($from, $to)->map(fn (array $row) => [
            $row['label'],
            $row['income'],
            $row['expenses'],
            $row['profit'],
        ])->all();

        return $this->respond(
            $request,
            'profit-and-loss',
            'صورت سود و زیان',
            ['ماه (شمسی)', 'درآمد', 'هزینه', 'سود/زیان'],
            $rows,
        );
    }

    /** ترازنامهٔ جریان نقدی به تفکیک ماه شمسی. */
    public function cashFlow(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        $rows = $this->cashFlow->monthly($from, $to)->map(fn (array $row) => [
            $row['label'],
            $row['inflow'],
            $row['refunds'],
            $row['outflow'],
            $row['net'],
            $row['balance'],
        ])->all();

        return $this->respond(
            $request,
            'cash-flow',
            'ترازنامهٔ جریان نقدی',
            ['ماه (شمسی)', 'ورودی نقدی', 'برگشتی', 'خروجی', 'خالص جریان', 'ماندهٔ انباشته در بازه'],
            $rows,
        );
    }

    /** ساعت کارکرد اساتید — مبنای حقوق. */
    public function teacherHours(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        $rows = $this->hours->byTeacher($from, $to)->map(fn (array $row) => [
            $row['teacher']->full_name,
            $row['sessions'],
            $row['minutes'],
            $row['hours'],
            $row['attended_sessions'],
            $row['attended_hours'],
        ])->all();

        return $this->respond(
            $request,
            'teacher-hours',
            'ساعت کارکرد اساتید',
            ['استاد', 'جلسات برگزارشده', 'دقیقه', 'ساعت تدریس‌شده', 'جلسات حاضر', 'ساعت حاضر'],
            $rows,
        );
    }

    /** رخدادهای انضباطی در بازه. */
    public function discipline(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        $rows = Discipline::query()
            ->with(['student', 'user'])
            ->inRange($from, $to)
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Discipline $record) => [
                $record->student?->full_name ?? '—',
                $record->typeLabel(),
                $record->description,
                $record->occurredOnJalali(),
                $record->user?->display_name ?? '—',
            ])
            ->all();

        return $this->respond(
            $request,
            'discipline',
            'گزارش انضباط دانش‌آموزان',
            ['دانش‌آموز', 'نوع', 'شرح', 'تاریخ (شمسی)', 'ثبت‌کننده'],
            $rows,
        );
    }

    /**
     * فرمت خواسته‌شده را می‌سازد و به عنوان دانلود برمی‌گرداند.
     *
     * فرمتِ ناشناخته به Excel می‌افتد، نه خطا: دکمه‌ها هر دو را می‌دهند و
     * یک پارامترِ خراب نباید گزارش را از دسترس خارج کند.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array>  $rows
     */
    private function respond(Request $request, string $slug, string $title, array $headers, array $rows): Response
    {
        $name = $slug.'-'.jalali_date(now(), 'Ymd');

        if ($request->query('format') === 'pdf') {
            $path = $this->exports->tablePdf($name, $title, $headers, $rows);

            return response()->download($path, $name.'.pdf', ['Content-Type' => 'application/pdf']);
        }

        // CSV برای کسی است که می‌خواهد در ابزار دیگری (R، پایتون، اکسل)
        // کار کند؛ سرستون‌ها و تاریخ‌ها همان قرارداد Excel را دارند
        if ($request->query('format') === 'csv') {
            $path = $this->exports->csv($name, $headers, $rows);

            return response()->download($path, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $path = $this->exports->excel($name, $headers, $rows);

        return response()->download($path, $name.'.xlsx');
    }

    /**
     * بازهٔ تاریخ: شمسی از فرم‌های متنی، ISO از صفحه‌های Livewire.
     *
     * @return array{0: ?string, 1: ?string} میلادی ISO
     */
    private function range(Request $request): array
    {
        return [$this->toMiladi($request->query('from')), $this->toMiladi($request->query('to'))];
    }

    private function toMiladi(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        // از قبل میلادی ISO است — همان را نگه می‌دار
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }

        try {
            return miladi_date($value);
        } catch (\InvalidArgumentException) {
            // تاریخ نامعتبر یعنی بازهٔ خالی، نه خطای مرگبار؛ ولی نباید بی‌صدا
            // به کل تاریخ‌ها تبدیل شود، پس مقدار خالی می‌ماند
            return null;
        }
    }
}
