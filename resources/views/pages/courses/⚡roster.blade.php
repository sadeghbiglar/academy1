<?php

use App\Enums\Section;
use App\Models\Course;
use App\Models\User;
use App\Services\CourseRoster;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * لیست کلاسی دوره/روستر (شماره 93).
 *
 * دبیر فقط دورهٔ خودش را می‌بیند؛ بررسی در mount و در CourseRoster::authorize
 * انجام می‌شود تا پنهان‌کردن لینک جای مجوز را نگیرد (R7). خروجی CSV/چاپ/PDF هم
 * از همین سرویس و همین فیلترها می‌آید تا اعداد سه خروجی یکی باشند.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    public Course $course;

    public string $status = 'confirmed';

    public string $search = '';

    public function mount(Course $course, CourseRoster $roster): void
    {
        abort_unless(
            auth()->user()?->canSee(Section::Courses) || auth()->user()?->canSee(Section::MyCourses),
            403,
        );

        $roster->authorize(auth()->user(), $course);

        $this->course = $course;
    }

    #[Computed]
    public function rows()
    {
        return app(CourseRoster::class)->rows($this->course, $this->status, $this->search ?: null);
    }

    #[Computed]
    public function statusOptions(): array
    {
        return app(CourseRoster::class)->statusOptions();
    }

    /** آدرس خروجی‌ها با همان فیلترهای فعلی صفحه. */
    public function exportUrl(string $route): string
    {
        return route($route, array_filter([
            'course' => $this->course,
            'status' => $this->status,
            'search' => $this->search,
        ], fn ($value) => $value !== null && $value !== ''));
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <a href="{{ route('courses.index') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به دوره‌ها</a>
            <h1 class="text-2xl font-bold mt-1">لیست کلاسی: {{ $course->title }}</h1>
            <p class="text-xs opacity-60 mt-1">
                {{ $course->subject?->name ?? 'بدون درس' }}
                · دبیر: {{ $course->teacher?->full_name ?? '—' }}
                · {{ to_persian_digits($course->session_count) }} جلسه
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ $this->exportUrl('courses.roster.csv') }}" class="btn btn-sm btn-outline">خروجی CSV</a>
            <a href="{{ $this->exportUrl('courses.roster.print') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline">نمای چاپ</a>
            <a href="{{ $this->exportUrl('courses.roster.pdf') }}" class="btn btn-sm btn-outline">دانلود PDF</a>
        </div>
    </div>

    <div class="bg-base-100 rounded-box shadow p-4">
        <div class="flex flex-wrap items-end gap-3">
            <x-input label="جست‌وجو (نام، کد ملی، موبایل، سرپرست)" wire:model.live.debounce.300ms="search" class="w-72"
                     placeholder="مثلاً احمدی یا ۰۹۱۲..." />
            <x-select label="وضعیت ثبت‌نام" wire:model.live="status" class="w-52"
                      :options="$this->statusOptions" option-value="id" option-label="name" />
            <div class="badge badge-outline mr-auto">
                {{ to_persian_digits($this->rows->count()) }} دانش‌آموز
            </div>
        </div>
    </div>

    <div class="bg-base-100 rounded-box shadow overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th class="w-10">#</th>
                    <th>نام دانش‌آموز</th>
                    <th>کد ملی</th>
                    <th>موبایل</th>
                    <th>سرپرست</th>
                    <th>موبایل سرپرست</th>
                    <th>وضعیت</th>
                    <th>درصد حضور</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->rows as $row)
                    <tr wire:key="roster-{{ $row['student_id'] }}">
                        <td>{{ to_persian_digits($loop->iteration) }}</td>
                        <td class="font-bold">{{ $row['name'] }}</td>
                        <td dir="ltr">{{ to_persian_digits($row['national_code'] ?? '—') }}</td>
                        <td dir="ltr">{{ to_persian_digits($row['mobile'] ?? '—') }}</td>
                        <td>{{ $row['guardian'] ?? '—' }}</td>
                        <td dir="ltr">{{ to_persian_digits($row['guardian_mobile'] ?? '—') }}</td>
                        <td><span class="badge badge-sm {{ $row['status']->color() }}">{{ $row['status_label'] }}</span></td>
                        <td>{{ $row['attendance_label'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center opacity-60 py-6">دانش‌آموزی با این فیلترها پیدا نشد.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
