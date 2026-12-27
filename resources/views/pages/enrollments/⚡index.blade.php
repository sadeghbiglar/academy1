<?php

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseEnrollment;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * صفحهٔ ثبت‌نام‌ها و لیست انتظار (شماره 92).
 *
 * ثبت‌نام‌ها تا الان فقط داخل صفحهٔ دوره‌ها دیده می‌شدند. این صفحه یک صف
 * کاری برای پذیرش/کارمند است: درخواست‌های در انتظار، صف انتظار و لغوشده‌ها،
 * با تأیید که خود مدل انجام می‌دهد (ظرفیت و تداخل زمانی دوباره چک می‌شود).
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithPagination;

    public string $title = 'ثبت‌نام‌ها';

    public string $search = '';

    public string $statusFilter = '';

    public string $courseFilter = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCourseFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function statusOptions(): array
    {
        return EnrollmentStatus::options();
    }

    #[Computed]
    public function courseOptions(): array
    {
        return Course::query()
            ->orderBy('title')
            ->get()
            ->map(fn (Course $course) => ['id' => $course->id, 'name' => $course->title])
            ->all();
    }

    /** شمارش هر وضعیت برای نوار خلاصهٔ بالای صفحه. */
    #[Computed]
    public function counts(): array
    {
        $rows = CourseEnrollment::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $counts = [];

        foreach (EnrollmentStatus::cases() as $status) {
            $counts[$status->value] = (int) ($rows[$status->value] ?? 0);
        }

        return $counts;
    }

    #[Computed]
    public function enrollments()
    {
        return CourseEnrollment::query()
            ->with(['student', 'course'])
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->courseFilter !== '', fn ($query) => $query->where('course_id', $this->courseFilter))
            ->when($this->search !== '', function ($query) {
                $term = trim($this->search);

                $query->whereHas('student', fn ($inner) => $inner
                    ->where('first_name', 'like', '%'.$term.'%')
                    ->orWhere('last_name', 'like', '%'.$term.'%')
                    ->orWhere('national_code', 'like', '%'.$term.'%'));
            })
            ->orderByDesc('id')
            ->paginate(15);
    }

    /** تأیید ثبت‌نام: ظرفیت و تداخل زمانی داخل مدل بررسی می‌شود. */
    public function confirmEnrollment(int $id): void
    {
        $enrollment = CourseEnrollment::findOrFail($id);

        if ($enrollment->status === EnrollmentStatus::Confirmed) {
            return;
        }

        if ($enrollment->status === EnrollmentStatus::Cancelled) {
            $this->warning('ثبت‌نام لغوشده را نمی‌توان تأیید کرد.');

            return;
        }

        try {
            $enrollment->confirm();
        } catch (ValidationException $exception) {
            $this->warning(collect($exception->errors())->flatten()->first() ?: 'تأیید ثبت‌نام ممکن نشد.');

            return;
        }

        unset($this->counts, $this->enrollments);

        $this->success('ثبت‌نام قطعی شد', $enrollment->student?->full_name.' در '.$enrollment->course?->title);
    }

    /** لغو ثبت‌نام با ثبت زمان لغو؛ رکورد پاک نمی‌شود. */
    public function cancelEnrollment(int $id): void
    {
        $enrollment = CourseEnrollment::findOrFail($id);

        if ($enrollment->status === EnrollmentStatus::Cancelled) {
            return;
        }

        $enrollment->cancel();

        unset($this->counts, $this->enrollments);

        $this->warning('ثبت‌نام لغو شد', $enrollment->student?->full_name.' در '.$enrollment->course?->title);
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-2xl font-bold">ثبت‌نام‌ها</h1>
        <p class="text-xs opacity-60">تأیید و لغو ثبت‌نام دانش‌آموزان در دوره‌ها</p>
    </div>

    <div class="stats stats-vertical sm:stats-horizontal shadow w-full">
        @foreach ($this->statusOptions as $status)
            <div class="stat">
                <div class="stat-title">{{ $status['name'] }}</div>
                <div class="stat-value text-lg">{{ to_persian_digits($this->counts[$status['id']] ?? 0) }}</div>
            </div>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-2 items-end">
        <x-input label="جست‌وجو" placeholder="نام یا کد ملی دانش‌آموز" wire:model.live.debounce.300ms="search" class="w-56" />
        <x-select label="وضعیت" wire:model.live="statusFilter" :options="$this->statusOptions"
            option-value="id" option-label="name" placeholder="همه" class="w-44" />
        <x-select label="دوره" wire:model.live="courseFilter" :options="$this->courseOptions"
            option-value="id" option-label="name" placeholder="همه" class="w-56" />
    </div>

    <div class="card bg-base-100 shadow">
        <div class="card-body p-0">
            <div class="overflow-x-auto">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>دانش‌آموز</th>
                            <th>دوره</th>
                            <th>شهریهٔ نهایی</th>
                            <th>تاریخ ثبت‌نام</th>
                            <th>وضعیت</th>
                            <th class="text-left">اقدام</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->enrollments as $index => $enrollment)
                            <tr>
                                <td>{{ to_persian_digits($this->enrollments->firstItem() + $index) }}</td>
                                <td>{{ $enrollment->student?->full_name ?? '—' }}</td>
                                <td>{{ $enrollment->course?->title ?? '—' }}</td>
                                <td>{{ to_persian_digits(number_format($enrollment->finalFee())) }}</td>
                                <td>{{ $enrollment->enrolledAtJalali() ?? '—' }}</td>
                                <td>
                                    <span class="badge badge-sm {{ $enrollment->status?->color() }}">
                                        {{ $enrollment->statusLabel() }}
                                    </span>
                                </td>
                                <td class="text-left">
                                    @if ($enrollment->status === \App\Enums\EnrollmentStatus::Pending || $enrollment->status === \App\Enums\EnrollmentStatus::Waitlisted)
                                        <button type="button" class="btn btn-xs btn-success"
                                            wire:click="confirmEnrollment({{ $enrollment->id }})"
                                            wire:loading.attr="disabled">
                                            تأیید
                                        </button>
                                    @endif

                                    @if ($enrollment->status !== \App\Enums\EnrollmentStatus::Cancelled)
                                        <button type="button" class="btn btn-xs btn-outline btn-error"
                                            wire:click="cancelEnrollment({{ $enrollment->id }})"
                                            wire:confirm="ثبت‌نام این دانش‌آموز لغو شود؟"
                                            wire:loading.attr="disabled">
                                            لغو
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center opacity-60 py-8">ثبت‌نامی با این فیلترها پیدا نشد.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-3 border-t border-base-200">
                {{ $this->enrollments->links() }}
            </div>
        </div>
    </div>
</div>
