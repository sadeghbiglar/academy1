<?php

use App\Enums\Role;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Room;
use App\Services\SessionScheduler;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * مدیریت جلسه‌ها، جلسهٔ جبرانی، تغییر اتاق/زمان و اتاق‌ها (شماره 70).
 *
 * دبیر فقط دوره‌های خودش را می‌بیند و فقط جلسه‌های آن‌ها را تغییر می‌دهد؛
 * مدیر و معاون همه‌چیز را. مدیریت اتاق‌ها (ساخت/ویرایش/غیرفعال‌کردن) فقط
 * مدیر/معاون است. مجوز در اکشن‌ها چک می‌شود نه با پنهان‌کردن دکمه (R7).
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;

    public string $title = 'جلسه‌ها و اتاق‌ها';

    public string $courseFilter = '';

    public bool $showMakeupModal = false;

    public string $makeup_date = '';

    public string $makeup_start = '09:00';

    public string $makeup_end = '10:30';

    public string $makeup_room_id = '';

    public string $makeup_reason = '';

    public bool $showRoomChangeModal = false;

    public ?int $roomChangeSessionId = null;

    public string $new_room_id = '';

    public string $room_change_reason = '';

    public bool $showRescheduleModal = false;

    public ?int $rescheduleSessionId = null;

    public string $reschedule_date = '';

    public string $reschedule_start = '09:00';

    public string $reschedule_end = '10:30';

    public string $reschedule_room_id = '';

    public string $reschedule_reason = '';

    public bool $showRoomModal = false;

    public ?int $editingRoomId = null;

    public string $room_name = '';

    public string $room_capacity = '0';

    public string $room_location = '';

    public string $room_notes = '';

    /** خطای عمومی فرم‌هایی که اعتبارسنجی‌شان در سرویس است. */
    public string $formError = '';

    public function updatedCourseFilter(): void
    {
        $this->closeModals();
    }

    #[Computed]
    public function isAdmin(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->role->isPrivileged() || $user->role === Role::Deputy);
    }

    #[Computed]
    public function courses()
    {
        $user = auth()->user();

        return Course::query()
            ->when($this->teacherScope() !== null, fn ($query) => $query->where('teacher_id', $this->teacherScope()))
            ->orderBy('title')
            ->get(['id', 'title', 'teacher_id']);
    }

    #[Computed]
    public function selectedCourse(): ?Course
    {
        if ($this->courseFilter === '') {
            return null;
        }

        return $this->courses->firstWhere('id', (int) $this->courseFilter);
    }

    private function teacherScope(): ?int
    {
        $user = auth()->user();

        if ($user?->role === Role::Teacher) {
            return $user->teacher_id ?? 0;
        }

        return null;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, ClassSession> */
    #[Computed]
    public function sessions()
    {
        $course = $this->selectedCourse;

        if ($course === null) {
            return collect();
        }

        return ClassSession::query()
            ->where('course_id', $course->id)
            ->with(['roomRecord', 'changes.changedBy'])
            ->orderByRaw('session_date IS NULL')
            ->orderBy('session_date')
            ->orderBy('week_day')
            ->orderBy('start_minute')
            ->get();
    }

    #[Computed]
    public function rooms()
    {
        return Room::query()->orderBy('name')->get();
    }

    #[Computed]
    public function activeRooms(): array
    {
        return Room::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Room $room) => ['id' => (string) $room->id, 'name' => $room->name.' ('.$room->capacityLabel().')'])
            ->prepend(['id' => '', 'name' => 'بدون اتاق'])
            ->values()
            ->all();
    }

    private function ensureCourseSelected(): Course
    {
        $course = $this->selectedCourse;

        abort_if($course === null, 403, 'نخست دوره را انتخاب کنید.');

        return $course;
    }

    private function ensureRoomManager(): void
    {
        abort_unless($this->isAdmin, 403, 'مدیریت اتاق‌ها فقط با مدیر یا معاون است.');
    }

    public function openMakeup(): void
    {
        $this->ensureCourseSelected();
        $this->resetFormError();
        $this->makeup_date = '';
        $this->makeup_start = '09:00';
        $this->makeup_end = '10:30';
        $this->makeup_room_id = '';
        $this->makeup_reason = '';
        $this->showMakeupModal = true;
    }

    public function saveMakeup(): void
    {
        $course = $this->ensureCourseSelected();
        $this->resetFormError();

        $this->validate([
            'makeup_date' => ['required', 'string'],
            'makeup_start' => ['required', 'string'],
            'makeup_end' => ['required', 'string'],
            'makeup_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $room = $this->makeup_room_id === '' ? null : Room::find($this->makeup_room_id);

        try {
            app(SessionScheduler::class)->makeup(
                $course,
                $this->makeup_date,
                $this->makeup_start,
                $this->makeup_end,
                $room,
                $this->makeup_reason === '' ? null : $this->makeup_reason,
                auth()->user(),
            );
        } catch (ValidationException $exception) {
            $this->formError = collect($exception->errors())->flatten()->first() ?? 'خطا در ثبت جلسه.';

            return;
        }

        $this->showMakeupModal = false;
        unset($this->sessions);
        $this->success('جلسهٔ جبرانی ثبت شد', 'با تاریخ شمسی به همین دوره گره خورد و در تاریخچه ثبت شد.');
    }

    public function openRoomChange(int $sessionId): void
    {
        $this->ensureSessionInSelectedCourse($sessionId);

        $this->resetFormError();
        $this->roomChangeSessionId = $sessionId;
        $this->new_room_id = '';
        $this->room_change_reason = '';
        $this->showRoomChangeModal = true;
    }

    public function saveRoomChange(): void
    {
        $this->ensureCourseSelected();

        $session = $this->ensureSessionInSelectedCourse($this->roomChangeSessionId);
        $this->resetFormError();

        $this->validate([
            'new_room_id' => ['required', 'integer'],
            'room_change_reason' => ['required', 'string', 'min:2', 'max:255'],
        ], [], [
            'new_room_id' => 'اتاق تازه',
            'room_change_reason' => 'دلیل تغییر',
        ]);

        $room = Room::findOrFail($this->new_room_id);

        try {
            app(SessionScheduler::class)->changeRoom($session, $room, $this->room_change_reason, auth()->user());
        } catch (ValidationException $exception) {
            $this->formError = collect($exception->errors())->flatten()->first() ?? 'خطا در تغییر اتاق.';

            return;
        }

        $this->showRoomChangeModal = false;
        unset($this->sessions);
        $this->info('اتاق عوض شد', 'تغییر با اتاق قبلی و جدید در تاریخچه ثبت شد.');
    }

    public function openReschedule(int $sessionId): void
    {
        $session = $this->ensureSessionInSelectedCourse($sessionId);

        if ($session->session_date === null) {
            $this->warning('فقط جلسهٔ تاریخ‌دار', 'الگوی هفتگی تاریخ مشخص ندارد؛ اگر این هفته برگزار نشد، جلسهٔ جبرانی بسازید.');

            return;
        }

        $this->resetFormError();
        $this->rescheduleSessionId = $sessionId;
        $this->reschedule_date = jalali_date($session->session_date);
        $this->reschedule_start = sprintf('%02d:%02d', intdiv($session->start_minute, 60), $session->start_minute % 60);
        $this->reschedule_end = sprintf('%02d:%02d', intdiv($session->end_minute, 60), $session->end_minute % 60);
        $this->reschedule_room_id = $session->room_id === null ? '' : (string) $session->room_id;
        $this->reschedule_reason = '';
        $this->showRescheduleModal = true;
    }

    public function saveReschedule(): void
    {
        $this->ensureCourseSelected();

        $session = $this->ensureSessionInSelectedCourse($this->rescheduleSessionId);
        $this->resetFormError();

        $this->validate([
            'reschedule_date' => ['required', 'string'],
            'reschedule_start' => ['required', 'string'],
            'reschedule_end' => ['required', 'string'],
            'reschedule_reason' => ['required', 'string', 'min:2', 'max:255'],
        ], [], [
            'reschedule_date' => 'تاریخ',
            'reschedule_reason' => 'دلیل جابه‌جایی',
        ]);

        $room = $this->reschedule_room_id === '' ? null : Room::find($this->reschedule_room_id);

        try {
            app(SessionScheduler::class)->reschedule(
                $session,
                $this->reschedule_date,
                $this->reschedule_start,
                $this->reschedule_end,
                $room,
                $this->reschedule_reason,
                auth()->user(),
            );
        } catch (ValidationException $exception) {
            $this->formError = collect($exception->errors())->flatten()->first() ?? 'خطا در جابه‌جایی.';

            return;
        }

        $this->showRescheduleModal = false;
        unset($this->sessions);
        $this->info('جابه‌جا شد', 'تاریخ/ساعت جدید با مقدار قبلی در تاریخچه ثبت شد.');
    }

    public function openRoomModal(?int $roomId = null): void
    {
        $this->ensureRoomManager();
        $this->resetFormError();
        $this->editingRoomId = $roomId;

        if ($roomId !== null) {
            $room = Room::findOrFail($roomId);
            $this->room_name = $room->name;
            $this->room_capacity = (string) $room->capacity;
            $this->room_location = (string) $room->location;
            $this->room_notes = (string) $room->notes;
        } else {
            $this->room_name = '';
            $this->room_capacity = '0';
            $this->room_location = '';
            $this->room_notes = '';
        }

        $this->showRoomModal = true;
    }

    public function saveRoom(): void
    {
        $this->ensureRoomManager();
        $this->resetFormError();

        $roomId = $this->editingRoomId;

        $this->validate([
            'room_name' => ['required', 'string', 'min:2', 'max:255', \Illuminate\Validation\Rule::unique('rooms', 'name')->ignore($roomId)],
            'room_capacity' => ['required', 'integer', 'min:0', 'max:1000'],
            'room_location' => ['nullable', 'string', 'max:255'],
            'room_notes' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'room_name' => 'نام اتاق',
            'room_capacity' => 'گنجایش',
        ]);

        $data = [
            'name' => $this->room_name,
            'capacity' => (int) $this->room_capacity,
            'location' => $this->room_location === '' ? null : $this->room_location,
            'notes' => $this->room_notes === '' ? null : $this->room_notes,
        ];

        if ($roomId === null) {
            Room::create($data);
            $this->success('اتاق ساخته شد', 'حالا در فهرست اتاق‌ها برای جلسه‌ها قابل انتخاب است.');
        } else {
            Room::findOrFail($roomId)->update($data);
            $this->info('ذخیره شد', 'مشخصات اتاق به‌روز شد.');
        }

        $this->showRoomModal = false;
        unset($this->rooms, $this->activeRooms);
    }

    public function toggleRoom(int $roomId): void
    {
        $this->ensureRoomManager();

        $room = Room::findOrFail($roomId);
        $room->update(['is_active' => ! $room->is_active]);

        unset($this->rooms, $this->activeRooms);
        $this->info($room->is_active ? 'اتاق فعال شد' : 'اتاق غیرفعال شد', 'اتاق‌های غیرفعال در انتخاب جلسهٔ تازه نمی‌آیند.');
    }

    private function ensureSessionInSelectedCourse(?int $sessionId): ClassSession
    {
        $course = $this->ensureCourseSelected();

        return ClassSession::query()
            ->where('course_id', $course->id)
            ->with(['roomRecord', 'changes.changedBy'])
            ->findOrFail($sessionId);
    }

    private function resetFormError(): void
    {
        $this->formError = '';
        $this->resetValidation();
    }

    private function closeModals(): void
    {
        $this->showMakeupModal = false;
        $this->showRoomChangeModal = false;
        $this->showRescheduleModal = false;
        $this->formError = '';
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="{{ route('schedule.index') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به تقویم</a>
            <h1 class="text-2xl font-bold mt-1">جلسه‌ها و اتاق‌ها</h1>
        </div>
        <div class="flex items-end gap-2">
            <x-select label="دوره" wire:model.live="courseFilter" class="w-64"
                      :options="$this->courses->map(fn ($course) => ['id' => (string) $course->id, 'name' => $course->title])->all()"
                      option-value="id" option-label="name" placeholder="انتخاب دوره" />
            @if ($this->isAdmin)
                <button type="button" class="btn btn-sm btn-outline" wire:click="openRoomModal()">اتاق تازه</button>
            @endif
        </div>
    </div>

    {{-- اتاق‌ها --}}
    <div class="card bg-base-100 shadow-sm">
        <div class="card-body">
            <h2 class="card-title text-base">اتاق‌ها و فضاها</h2>
            @forelse ($this->rooms as $room)
                <div class="flex items-center justify-between gap-2 border-b border-base-200 last:border-0 py-2 text-sm" wire:key="room-{{ $room->id }}">
                    <div>
                        <span class="font-medium">{{ $room->name }}</span>
                        <span class="opacity-60 text-xs">· گنجایش: {{ $room->capacityLabel() }}</span>
                        @if ($room->location)<span class="opacity-60 text-xs">· {{ $room->location }}</span>@endif
                        @unless ($room->is_active)<span class="badge badge-ghost badge-xs">غیرفعال</span>@endunless
                    </div>
                    @if ($this->isAdmin)
                        <div class="flex gap-1">
                            <button type="button" class="btn btn-xs btn-ghost" wire:click="openRoomModal({{ $room->id }})">ویرایش</button>
                            <button type="button" class="btn btn-xs btn-outline" wire:click="toggleRoom({{ $room->id }})">
                                {{ $room->is_active ? 'غیرفعال کن' : 'فعال کن' }}
                            </button>
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-sm opacity-60">هنوز اتاقی ثبت نشده است.</p>
            @endforelse
        </div>
    </div>

    {{-- جلسه‌های دوره --}}
    @if ($course = $this->selectedCourse)
        <div class="card bg-base-100 shadow-sm">
            <div class="card-body">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="card-title text-base">جلسه‌های «{{ $course->title }}»</h2>
                    <button type="button" class="btn btn-sm btn-primary" wire:click="openMakeup">جلسهٔ جبرانی تازه</button>
                </div>

                @forelse ($this->sessions as $session)
                    <div class="border border-base-200 rounded-box p-3 mt-2" wire:key="session-{{ $session->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="text-sm">
                                @if ($session->is_makeup)
                                    <span class="badge badge-success badge-sm">جبرانی</span>
                                @else
                                    <span class="badge badge-ghost badge-sm">هفتگی</span>
                                @endif
                                @if ($session->session_date)
                                    <span class="font-medium">{{ to_persian_digits(jalali_date($session->session_date)) }}</span>
                                @else
                                    <span class="font-medium">{{ $session->dayLabel() }}‌ها (هفتهٔ {{ to_persian_digits($session->week_number) }})</span>
                                @endif
                                <span class="opacity-70">{{ to_persian_digits($session->timeRangeLabel()) }}</span>
                                @if ($session->roomName())
                                    <span class="opacity-60">· اتاق {{ $session->roomName() }}</span>
                                @else
                                    <span class="opacity-60">· بدون اتاق</span>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-1">
                                <button type="button" class="btn btn-xs btn-ghost" wire:click="openRoomChange({{ $session->id }})">تغییر اتاق</button>
                                @if ($session->session_date)
                                    <button type="button" class="btn btn-xs btn-ghost" wire:click="openReschedule({{ $session->id }})">تغییر زمان</button>
                                @endif
                            </div>
                        </div>

                        @if ($session->changes->isNotEmpty())
                            <ul class="mt-2 space-y-1 border-t border-base-200 pt-2">
                                @foreach ($session->changes as $change)
                                    <li class="text-xs opacity-80" wire:key="change-{{ $change->id }}">
                                        <span class="badge badge-xs {{ $change->type?->color() }}">{{ $change->type?->label() }}</span>
                                        @if ($change->type?->value === 'room_change')
                                            از «{{ $change->from_room ?? 'بدون اتاق' }}» به «{{ $change->to_room ?? 'بدون اتاق' }}»
                                        @else
                                            @if ($change->from_date)
                                                از {{ to_persian_digits(jalali_date($change->from_date)) }} {{ $change->fromTimeLabel() }} ←
                                            @endif
                                            {{ to_persian_digits(jalali_date($change->to_date)) }} {{ $change->toTimeLabel() }}
                                            @if ($change->to_room) (اتاق {{ $change->to_room }}) @endif
                                        @endif
                                        @if ($change->reason)
                                            · دلیل: {{ $change->reason }}
                                        @endif
                                        @if ($change->changedBy)
                                            · {{ $change->changedBy->full_name ?? $change->changedBy->name }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @empty
                    <p class="text-sm opacity-60 mt-2">برای این دوره جلسه‌ای ثبت نشده است.</p>
                @endforelse
            </div>
        </div>
    @else
        <div class="card bg-base-100 shadow-sm">
            <div class="card-body text-sm opacity-60">برای دیدن جلسه‌ها و ثبت جبرانی، یک دوره انتخاب کنید.</div>
        </div>
    @endif

    @if ($formError !== '')
        <div class="alert alert-error text-sm">{{ $formError }}</div>
    @endif

    {{-- مودال جلسهٔ جبرانی --}}
    @if ($showMakeupModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">جلسهٔ جبرانی تازه</h2>
                    <div class="grid gap-3 md:grid-cols-3">
                        <x-input label="تاریخ (شمسی)" placeholder="۱۴۰۵/۰۷/۰۱" dir="ltr" wire:model="makeup_date" error="makeup_date" />
                        <x-input label="از ساعت" placeholder="09:00" dir="ltr" wire:model="makeup_start" error="makeup_start" />
                        <x-input label="تا ساعت" placeholder="10:30" dir="ltr" wire:model="makeup_end" error="makeup_end" />
                    </div>
                    <x-select label="اتاق" wire:model="makeup_room_id" :options="$this->activeRooms"
                              option-value="id" option-label="name" error="makeup_room_id" />
                    <x-input label="یادداشت/دلیل (اختیاری)" wire:model="makeup_reason" error="makeup_reason" />
                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showMakeupModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveMakeup">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- مودال تغییر اتاق --}}
    @if ($showRoomChangeModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">تغییر اتاق جلسه</h2>
                    <x-select label="اتاق تازه" wire:model="new_room_id" :options="$this->activeRooms"
                              option-value="id" option-label="name" error="new_room_id" placeholder="انتخاب اتاق" />
                    <x-input label="دلیل تغییر" wire:model="room_change_reason" error="room_change_reason" />
                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showRoomChangeModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveRoomChange">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- مودال تغییر زمان --}}
    @if ($showRescheduleModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">تغییر زمان جلسه</h2>
                    <div class="grid gap-3 md:grid-cols-3">
                        <x-input label="تاریخ تازه (شمسی)" dir="ltr" wire:model="reschedule_date" error="reschedule_date" />
                        <x-input label="از ساعت" dir="ltr" wire:model="reschedule_start" error="reschedule_start" />
                        <x-input label="تا ساعت" dir="ltr" wire:model="reschedule_end" error="reschedule_end" />
                    </div>
                    <x-select label="اتاق" wire:model="reschedule_room_id" :options="$this->activeRooms"
                              option-value="id" option-label="name" error="reschedule_room_id" />
                    <x-input label="دلیل جابه‌جایی" wire:model="reschedule_reason" error="reschedule_reason" />
                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showRescheduleModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveReschedule">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- مودال اتاق --}}
    @if ($showRoomModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">{{ $editingRoomId === null ? 'اتاق تازه' : 'ویرایش اتاق' }}</h2>
                    <x-input label="نام اتاق" wire:model="room_name" error="room_name" />
                    <div class="grid gap-3 md:grid-cols-2">
                        <x-input label="گنجایش (نفر؛ ۰ = نامحدود)" type="number" wire:model="room_capacity" error="room_capacity" />
                        <x-input label="موقعیت (اختیاری)" wire:model="room_location" error="room_location" />
                    </div>
                    <x-input label="توضیح (اختیاری)" wire:model="room_notes" error="room_notes" />
                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showRoomModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveRoom">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
