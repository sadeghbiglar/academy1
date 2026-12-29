<?php

use App\Enums\AttendanceStatus;
use App\Models\ClassSession;
use App\Models\TeacherAttendance;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * ورقهٔ حضور و غیاب اساتید، به تفکیک جلسه و تاریخ شمسی (شماره 67).
 *
 * مستقل از ورقهٔ حضور دانش‌آموزان: همان جلسه، مدرکِ دیگر، پیگیری دیگر.
 * تاریخ فقط از jalali-date-picker می‌آید و ISO می‌ماند تا `whereDate`
 * روی ستون میلادی درست اجرا شود (R1/R2).
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;

    public string $title = 'حضور و غیاب اساتید';

    /** میلادی ISO از انتخابگر شمسی. */
    public string $date = '';

    /** شناسهٔ جلسه => یکی از مقادیر AttendanceStatus. */
    public array $statuses = [];

    public function mount(): void
    {
        // روزِ جاری پیش‌فرض: ورقهٔ خالی معنایی ندارد و کاربر همیشه امروز را
        // می‌خواهد؛ انتخابِ دستیِ تاریخِ دیگر بعداً همین property را عوض می‌کند
        $this->date = now()->toDateString();
        $this->loadExisting();
    }

    public function updatedDate(): void
    {
        // روز عوض شد: وضعیت‌های روزِ قبل نباید به جلسه‌های روزِ بعد بچسبند
        $this->loadExisting();
    }

    /** «همه حاضر» — حالت رایج، بدون زدن تک‌تک سلکت‌ها. */
    public function markAllPresent(): void
    {
        foreach ($this->sessions() as $session) {
            $this->statuses[$session->id] = AttendanceStatus::Present->value;
        }
    }

    public function save(): void
    {
        $this->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'statuses' => ['array'],
            'statuses.*' => ['string', Rule::in(array_map(
                fn (AttendanceStatus $status) => $status->value,
                AttendanceStatus::cases(),
            ))],
        ]);

        // updateOrCreate روی یکتایی (جلسه، استاد): زدن دوبارهٔ «ذخیره» نباید
        // ردیف دوم بسازد، چون یکتایی در پایگاه داده هست و درج دوم می‌شکند
        foreach ($this->sessions() as $session) {
            $status = $this->statuses[$session->id] ?? AttendanceStatus::Present->value;

            TeacherAttendance::recordFor($session, [
                'teacher_id' => $session->course->teacher_id,
                'status' => $status,
            ]);
        }

        $this->success('حضور و غیاب اساتید ثبت شد.');
    }

    /**
     * جلسه‌های همین روز که استاد دارند.
     *
     * دورهٔ بدون استاد نمی‌آید: کسی نیست که حضورش ثبت شود و ردیفِ بی‌نام
     * فقط گیج‌کننده است. الگوی هفتگی هم نمی‌آید چون `session_date` ندارد.
     *
     * @return \Illuminate\Support\Collection<int, ClassSession>
     */
    public function sessions()
    {
        if ($this->date === '') {
            return collect();
        }

        return ClassSession::query()
            ->whereDate('session_date', $this->date)
            ->whereHas('course', fn ($query) => $query->whereNotNull('teacher_id'))
            ->with(['course:id,title,teacher_id', 'course.teacher:id,first_name,last_name'])
            ->orderBy('start_minute')
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function statusOptions(): array
    {
        return AttendanceStatus::options();
    }

    /**
     * ثبت‌های موجود را روی فرم می‌نشاند تا ویرایش از صفر شروع نشود.
     *
     * جلسهٔ بدون ثبت، «حاضر» می‌گیرد — همان قاعدهٔ ورقهٔ دانش‌آموزان: حالت
     * رایج پیش‌فرض باشد و اپراتور فقط استثناها را عوض کند.
     */
    private function loadExisting(): void
    {
        $this->statuses = [];

        $sessions = $this->sessions();

        if ($sessions->isEmpty()) {
            return;
        }

        $recorded = TeacherAttendance::query()
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->get()
            ->mapWithKeys(fn (TeacherAttendance $row) => [
                $row->class_session_id => $row->status->value,
            ]);

        foreach ($sessions as $session) {
            $this->statuses[$session->id] = $recorded->get($session->id)
                ?? AttendanceStatus::Present->value;
        }
    }
}
?>
<div>
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold">
                {{ $title }}
            </h1>

            <p class="text-sm opacity-60 mt-1">
                حاضر/غایب استاد در هر جلسه — مبنای «ساعت حاضر» در گزارش کارکرد
            </p>
        </div>

        <x-button label="فهرست اساتید" icon="o-arrow-right" class="btn-ghost"
                  :link="route('teachers.index')" />
    </div>

    <div class="bg-base-100 rounded-box shadow p-4 mb-6">
        <livewire:jalali-date-picker wire:model.live="date" label="تاریخ جلسه (شمسی)" />
    </div>

    @if ($date !== '')
        <x-card title="جلسه‌های این روز">
            @if ($this->sessions()->isEmpty())
                <div class="p-6 text-center">
                    <p class="text-sm opacity-60">
                        در تاریخ {{ to_persian_digits(jalali_date($date)) }} جلسهٔ با استاد ثبت نشده است.
                    </p>
                </div>
            @else
                <div class="mb-4">
                    <x-button label="همه حاضر" class="btn-sm btn-outline" wire:click="markAllPresent" />
                </div>

                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>ساعت</th>
                                <th>دوره</th>
                                <th>استاد</th>
                                <th>وضعیت</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->sessions() as $index => $session)
                                <tr>
                                    <td>{{ to_persian_digits($index + 1) }}</td>
                                    <td>{{ $session->timeRangeLabel() }}</td>
                                    <td>
                                        {{ $session->course->title }}
                                        @if ($session->is_makeup)
                                            <span class="badge badge-sm badge-info">جبرانی</span>
                                        @endif
                                    </td>
                                    <td>{{ $session->course->teacher->full_name }}</td>
                                    <td>
                                        <x-select :options="$this->statusOptions"
                                                  wire:model="statuses.{{ $session->id }}"
                                                  option-value="id" option-label="name" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <x-button label="ذخیرهٔ حضور و غیاب" class="btn-primary" wire:click="save"
                              wire:loading.attr="disabled" wire:target="save" />
                </div>
            @endif
        </x-card>
    @else
        <p class="text-sm opacity-60">
            تاریخ را از تقویم شمسی انتخاب کنید.
        </p>
    @endif
</div>
