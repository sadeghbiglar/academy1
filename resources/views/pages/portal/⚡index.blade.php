<?php

use App\Enums\EnrollmentStatus;
use App\Models\ClassSession;
use App\Models\Student;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * پرتال دانش‌آموز (شماره 86).
 *
 * امنیت صفحه روی «وصل بودن به پروندهٔ دانش‌آموزی» است: تمام پرس‌وجوها از
 * student_idِ حسابِ ورود می‌آیند و هیچ student_id از ورودی کاربر خوانده
 * نمی‌شود. یک URL دستی یا payload دستکاری‌شده دادهٔ دیگری را نشان نمی‌دهد.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    public string $title = 'پرتال من';

    public function mount(): void
    {
        abort_if(auth()->user()->student === null, 403, 'حساب شما به پروندهٔ دانش‌آموزی وصل نیست.');
    }

    #[Computed]
    public function student(): Student
    {
        return auth()->user()->student;
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\Grade> */
    #[Computed]
    public function grades()
    {
        return $this->student->grades()->with('course')->orderByDesc('graded_at')->get()->take(20);
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\Attendance> */
    #[Computed]
    public function attendances()
    {
        return $this->allAttendance()->take(20);
    }

    #[Computed]
    public function attendanceTotal(): int
    {
        return $this->allAttendance()->count();
    }

    #[Computed]
    public function attendanceRate(): ?float
    {
        $all = $this->allAttendance();

        return $all->isEmpty()
            ? null
            : round($all->filter(fn ($row) => $row->attended())->count() * 100 / $all->count(), 1);
    }

    #[Computed]
    public function averageGrade(): ?float
    {
        $all = $this->student->grades()->get();

        return $all->isEmpty()
            ? null
            : round((float) $all->avg(fn ($grade) => $grade->percentage()), 1);
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\Invoice> */
    #[Computed]
    public function invoices()
    {
        return $this->student->invoices()->with('course')->orderByDesc('id')->get();
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\Payment> */
    #[Computed]
    public function payments()
    {
        return $this->student->payments()->orderByDesc('paid_at')->limit(10)->get();
    }

    #[Computed]
    public function outstanding(): int
    {
        return $this->student->outstanding();
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\CourseEnrollment> */
    #[Computed]
    public function enrollments()
    {
        return $this->student->enrollments()
            ->with('course.teacher')
            ->whereNotIn('status', [EnrollmentStatus::Cancelled->value])
            ->orderByDesc('id')
            ->get();
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\ClassSession> */
    #[Computed]
    public function sessions()
    {
        $courseIds = $this->enrollments()->pluck('course_id')->filter()->values();

        return $courseIds->isEmpty()
            ? collect()
            : ClassSession::query()
                ->whereIn('course_id', $courseIds)
                ->with('course')
                ->orderBy('week_day')
                ->orderBy('start_minute')
                ->get();
    }

    private function allAttendance()
    {
        return $this->student->attendances()
            ->with('classSession.course')
            ->orderByDesc('id')
            ->get();
    }
}
?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold">پرتال دانش‌آموز</h1>
        <p class="text-sm opacity-60 mt-1">
            {{ $this->student->full_name }} — نمرات، حضور، مالی و برنامهٔ دوره‌های خودتان
        </p>
    </div>

    <div class="stats stats-vertical sm:stats-horizontal shadow w-full">
        <div class="stat">
            <div class="stat-title">ماندهٔ قابل پرداخت</div>
            <div class="stat-value text-lg {{ $this->outstanding > 0 ? 'text-error' : 'text-success' }}">
                {{ to_persian_digits(number_format($this->outstanding)) }}
            </div>
            <div class="stat-desc">تومان</div>
        </div>
        <div class="stat">
            <div class="stat-title">نرخ حضور</div>
            <div class="stat-value text-lg">
                {{ $this->attendanceRate === null ? '—' : to_persian_digits(number_format($this->attendanceRate, 1)).'٪' }}
            </div>
            <div class="stat-desc">از {{ to_persian_digits($this->attendanceTotal) }} جلسه</div>
        </div>
        <div class="stat">
            <div class="stat-title">میانگین نمرات</div>
            <div class="stat-value text-lg">
                {{ $this->averageGrade === null ? '—' : to_persian_digits(number_format($this->averageGrade, 1)) }}
            </div>
            <div class="stat-desc">درصد</div>
        </div>
    </div>

    <div class="card bg-base-100 shadow">
        <div class="card-body">
            <h2 class="card-title text-base">دوره‌ها و برنامهٔ هفتگی</h2>

            @if ($this->enrollments->isEmpty())
                <p class="text-sm opacity-60">هنوز ثبت‌نام فعالی برای شما ثبت نشده است.</p>
            @else
                <div class="grid gap-2 md:grid-cols-2">
                    @foreach ($this->enrollments as $enrollment)
                        <div class="border border-base-200 rounded-box p-3">
                            <p class="font-semibold">{{ $enrollment->course?->title ?? '—' }}</p>
                            <p class="text-xs opacity-60">
                                استاد: {{ $enrollment->course?->teacher?->full_name ?? '—' }}
                            </p>
                        </div>
                    @endforeach
                </div>

                @if ($this->sessions->isNotEmpty())
                    <div class="overflow-x-auto mt-3">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>روز</th>
                                    <th>دوره</th>
                                    <th>ساعت</th>
                                    <th>اتاق</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->sessions as $session)
                                    <tr>
                                        <td>{{ $session->dayLabel() }}</td>
                                        <td>{{ $session->course?->title ?? '—' }}</td>
                                        <td>{{ to_persian_digits($session->timeRangeLabel()) }}</td>
                                        <td>{{ $session->room ? to_persian_digits($session->room) : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <h2 class="card-title text-base">نمرات من</h2>
                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>دوره</th>
                                <th>عنوان</th>
                                <th>نوع</th>
                                <th>نمره</th>
                                <th>تاریخ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->grades as $grade)
                                <tr>
                                    <td>{{ $grade->course?->title ?? '—' }}</td>
                                    <td>{{ $grade->title }}</td>
                                    <td>{{ $grade->typeLabel() }}</td>
                                    <td>{{ to_persian_digits($grade->scoreLabel()) }}</td>
                                    <td>{{ $grade->gradedAtJalali() ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center opacity-60 py-6">نمره‌ای ثبت نشده است.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <h2 class="card-title text-base">حضور و غیاب من</h2>
                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>تاریخ جلسه</th>
                                <th>دوره</th>
                                <th>وضعیت</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->attendances as $attendance)
                                <tr>
                                    <td>
                                        @if ($attendance->classSession?->session_date)
                                            {{ jalali_date($attendance->classSession->session_date) }}
                                        @else
                                            {{ $attendance->classSession?->week_day?->label() ?? '—' }}
                                        @endif
                                    </td>
                                    <td>{{ $attendance->classSession?->course?->title ?? '—' }}</td>
                                    <td>{{ $attendance->statusLabel() }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center opacity-60 py-6">رکورد حضور و غیابی ثبت نشده است.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <h2 class="card-title text-base">فاکتورها</h2>
                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>شماره</th>
                                <th>مبلغ</th>
                                <th>پرداخت‌شده</th>
                                <th>وضعیت</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->invoices as $invoice)
                                <tr>
                                    <td>{{ to_persian_digits($invoice->number) }}</td>
                                    <td>{{ to_persian_digits(number_format($invoice->amount)) }}</td>
                                    <td>{{ to_persian_digits(number_format($invoice->paidAmount())) }}</td>
                                    <td>{{ $invoice->status?->label() ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center opacity-60 py-6">فاکتوری ثبت نشده است.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <h2 class="card-title text-base">پرداخت‌های من</h2>
                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>تاریخ</th>
                                <th>مبلغ</th>
                                <th>روش</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->payments as $payment)
                                <tr>
                                    <td>{{ $payment->paidAtJalali() ?? '—' }}</td>
                                    <td>{{ to_persian_digits(number_format($payment->amount)) }}</td>
                                    <td>{{ $payment->methodLabel() }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center opacity-60 py-6">پرداختی ثبت نشده است.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
