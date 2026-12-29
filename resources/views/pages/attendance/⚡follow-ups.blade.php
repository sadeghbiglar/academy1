<?php

use App\Enums\FollowUpAction;
use App\Enums\Section;
use App\Models\AttendanceFollowUp;
use App\Models\Course;
use App\Models\Student;
use App\Rules\ValidJalaliDate;
use App\Services\AttendanceFollowUpService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * پیگیری غیبت‌های زیر آستانه (شماره 95).
 *
 * فهرست از AttendanceFollowUpService می‌آید تا آستانهٔ تنظیمات و محدودیت دبیر
 * در کوئری اعمال شود. ثبت اقدام هم در سرویس دوباره مجوز دبیر را چک می‌کند.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;

    public string $title = 'پیگیری غیبت‌ها';

    public ?int $courseId = null;

    public string $search = '';

    public bool $showFormModal = false;

    public ?int $studentId = null;

    public ?int $formCourseId = null;

    public string $actionType = 'call';

    public string $followedUp = '';

    public string $note = '';

    public bool $showHistoryModal = false;

    public ?int $historyStudentId = null;

    public ?int $historyCourseId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->canSee(Section::Attendance), 403);
    }

    #[Computed]
    public function rows()
    {
        return app(AttendanceFollowUpService::class)->attentionList(auth()->user(), $this->courseId, $this->search);
    }

    #[Computed]
    public function courses()
    {
        return app(AttendanceFollowUpService::class)->courses(auth()->user());
    }

    #[Computed]
    public function actionOptions(): array
    {
        return FollowUpAction::options();
    }

    #[Computed]
    public function forFormStudent(): ?Student
    {
        return $this->studentId ? Student::find($this->studentId) : null;
    }

    #[Computed]
    public function forFormCourse(): ?Course
    {
        return $this->formCourseId ? Course::find($this->formCourseId) : null;
    }

    #[Computed]
    public function history()
    {
        if (! $this->showHistoryModal || ! $this->historyStudentId) {
            return collect();
        }

        return app(AttendanceFollowUpService::class)->history(
            Student::findOrFail($this->historyStudentId),
            $this->historyCourseId ? Course::find($this->historyCourseId) : null,
        );
    }

    #[Computed]
    public function historyStudent(): ?Student
    {
        return $this->historyStudentId ? Student::find($this->historyStudentId) : null;
    }

    public function openFollowUp(int $studentId, ?int $courseId = null): void
    {
        $this->resetValidation();
        $this->studentId = $studentId;
        $this->formCourseId = $courseId;
        $this->actionType = FollowUpAction::Call->value;
        $this->followedUp = to_persian_digits(jalali_date(today()));
        $this->note = '';
        $this->showFormModal = true;
    }

    public function saveFollowUp(): void
    {
        $this->validate([
            'studentId' => ['required', 'integer', 'exists:students,id'],
            'formCourseId' => ['nullable', 'integer', 'exists:courses,id'],
            'actionType' => ['required', 'in:'.implode(',', FollowUpAction::values())],
            'followedUp' => ['required', new ValidJalaliDate],
            'note' => ['required', 'string', 'min:3', 'max:2000'],
        ], [], [
            'studentId' => 'دانش‌آموز',
            'formCourseId' => 'دوره',
            'actionType' => 'نوع اقدام',
            'followedUp' => 'تاریخ اقدام',
            'note' => 'یادداشت',
        ]);

        $service = app(AttendanceFollowUpService::class);

        $service->record(
            Student::findOrFail($this->studentId),
            $this->formCourseId ? Course::findOrFail($this->formCourseId) : null,
            FollowUpAction::from($this->actionType),
            $this->note,
            miladi_date(normalize_jalali_input($this->followedUp)),
            auth()->user(),
        );

        $this->showFormModal = false;
        $this->studentId = null;
        $this->formCourseId = null;
        $this->note = '';
        unset($this->rows);

        $this->success('اقدام ثبت شد', 'در تاریخچهٔ پیگیری دانش‌آموز ثبت شد.');
    }

    public function openHistory(int $studentId, ?int $courseId = null): void
    {
        $this->historyStudentId = $studentId;
        $this->historyCourseId = $courseId;
        $this->showHistoryModal = true;
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <a href="{{ route('attendance.index') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به حضور و غیاب روزانه</a>
            <h1 class="text-2xl font-bold mt-1">{{ $this->title }}</h1>
            <p class="text-xs opacity-60 mt-1">دانش‌آموزانی که درصد حضورشان زیر آستانهٔ آموزشگاه است.</p>
        </div>
        <div class="badge badge-outline">{{ to_persian_digits($this->rows->count()) }} مورد نیازمند پیگیری</div>
    </div>

    <div class="bg-base-100 rounded-box shadow p-4">
        <div class="flex flex-wrap items-end gap-3">
            <x-select label="دوره" wire:model.live="courseId" class="w-64" placeholder="همهٔ دوره‌ها"
                      :options="$this->courses->map(fn ($c) => ['id' => $c->id, 'name' => $c->title])->all()"
                      option-value="id" option-label="name" />
            <x-input label="جست‌وجوی دانش‌آموز" wire:model.live.debounce.300ms="search" class="w-64"
                     placeholder="نام یا کد ملی" />
        </div>
    </div>

    <div class="bg-base-100 rounded-box shadow overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th class="w-10">#</th>
                    <th>دانش‌آموز</th>
                    <th>دوره</th>
                    <th>درصد حضور</th>
                    <th>غیبت</th>
                    <th>وضعیت</th>
                    <th>آخرین اقدام</th>
                    <th class="w-44">عملیات</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->rows as $row)
                    <tr wire:key="follow-{{ $row['student']->id }}-{{ $row['course']->id }}">
                        <td>{{ to_persian_digits($loop->iteration) }}</td>
                        <td class="font-bold">{{ $row['student']->full_name }}</td>
                        <td>{{ $row['course']->title }}</td>
                        <td>{{ to_persian_digits(number_format($row['rate'], 0)) }}٪</td>
                        <td>{{ to_persian_digits($row['absences']) }} جلسه</td>
                        <td><span class="badge badge-sm {{ $row['level_color'] }}">{{ $row['level_label'] }}</span></td>
                        <td class="text-xs">
                            @if ($row['last_action'])
                                <span class="badge badge-sm {{ $row['last_action']->actionColor() }}">{{ $row['last_action']->actionLabel() }}</span>
                                <div class="opacity-60 mt-1">{{ to_persian_digits($row['last_action']->followedAtJalali()) }}</div>
                            @else
                                <span class="opacity-50">بدون اقدام</span>
                            @endif
                        </td>
                        <td>
                            <div class="flex gap-1">
                                <button type="button" class="btn btn-xs btn-primary" wire:click="openFollowUp({{ $row['student']->id }}, {{ $row['course']->id }})">ثبت اقدام</button>
                                <button type="button" class="btn btn-xs btn-outline" wire:click="openHistory({{ $row['student']->id }}, {{ $row['course']->id }})">
                                    تاریخچه ({{ to_persian_digits($row['actions_count']) }})
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center opacity-60 py-6">
                            دانش‌آموزی با این فیلترها زیر آستانهٔ حضور نیست.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-modal wire:model="showFormModal" title="ثبت اقدام پیگیری" separator>
        <div class="space-y-3">
            <div class="text-sm">
                دانش‌آموز: <b>{{ $this->forFormStudent?->full_name ?? '—' }}</b>
                @if ($this->forFormCourse)
                    · دوره: {{ $this->forFormCourse->title }}
                @endif
            </div>

            <x-select label="نوع اقدام" wire:model="actionType" :options="$this->actionOptions"
                      option-value="id" option-label="name" error="actionType" />

            <x-input label="تاریخ اقدام (شمسی)" placeholder="۱۴۰۵/۰۷/۰۱" wire:model="followedUp" error="followedUp" />

            <x-textarea label="یادداشت" wire:model="note" rows="3" error="note"
                        placeholder="مثلاً: با مادر دانش‌آموز تماس گرفته شد، قرار شد از هفتهٔ آینده مرتب حاضر شود." />
        </div>

        <x-slot:actions>
            <x-button label="انصراف" class="btn-ghost" wire:click="$set('showFormModal', false)" />
            <x-button label="ثبت اقدام" class="btn-primary" wire:click="saveFollowUp" />
        </x-slot:actions>
    </x-modal>

    <x-modal wire:model="showHistoryModal" title="تاریخچهٔ اقدام‌های {{ $this->historyStudent?->full_name }}" separator>
        <div class="space-y-2">
            @forelse ($this->history as $action)
                <div class="border border-base-200 rounded-box p-2 text-xs" wire:key="history-{{ $action->id }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge badge-sm {{ $action->actionColor() }}">{{ $action->actionLabel() }}</span>
                        <span>{{ to_persian_digits($action->followedAtJalali()) }}</span>
                        @if ($action->course)
                            <span class="opacity-60">· {{ $action->course->title }}</span>
                        @else
                            <span class="opacity-60">· عمومی</span>
                        @endif
                        @if ($action->createdBy)
                            <span class="opacity-60">· {{ $action->createdBy->display_name }}</span>
                        @endif
                    </div>
                    <p class="mt-1 leading-6">{{ $action->note }}</p>
                </div>
            @empty
                <p class="text-sm opacity-60">هنوز اقدامی برای این دانش‌آموز ثبت نشده است.</p>
            @endforelse
        </div>
        <x-slot:actions>
            <x-button label="بستن" class="btn-ghost" wire:click="$set('showHistoryModal', false)" />
        </x-slot:actions>
    </x-modal>
</div>
