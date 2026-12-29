<?php

use App\Enums\Gender;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Rules\IranianNationalCode;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * مدیریت اساتید: فهرست، ایجاد، ویرایش، حذف و جزئیات (#5 تا #8).
 *
 * تا امروز این صفحه فقط فهرست و جستجو داشت و هیچ راهی برای ثبت استاد از
 * داخل سامانه نبود؛ استاد فقط از seeder یا factory می‌آمد.
 *
 * تاریخ‌ها از jalali-date-picker می‌آیند و ISO می‌مانند (R1/R2)؛ تبدیل
 * شمسی/میلادی کار خود picker است، نه فرم.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithPagination;

    public string $title = 'اساتید آموزشگاه';

    public string $search = '';

    // ── فرم ایجاد/ویرایش (#5، #6) ───────────────────────────

    public bool $showFormModal = false;

    /** null یعنی ایجاد؛ مقدار یعنی ویرایش همان استاد. */
    public ?int $editingTeacherId = null;

    public string $first_name = '';

    public string $last_name = '';

    public string $national_code = '';

    public string $father_name = '';

    /** میلادی ISO از انتخابگر شمسی. */
    public string $birth_date = '';

    public string $gender = '';

    public string $mobile = '';

    public string $phone = '';

    public string $email = '';

    public string $subject = '';

    /** میلادی ISO از انتخابگر شمسی. */
    public string $hire_date = '';

    // ── جزئیات (#8) ─────────────────────────────────────────

    public bool $showViewModal = false;

    public ?int $viewingTeacherId = null;

    // ── حذف (#7) ────────────────────────────────────────────

    public bool $showDeleteModal = false;

    public ?int $deletingTeacherId = null;

    public array $headers = [
        ['key' => 'row_number', 'label' => '#'],
        ['key' => 'full_name', 'label' => 'نام و نام خانوادگی'],
        ['key' => 'national_code', 'label' => 'کد ملی'],
        ['key' => 'gender', 'label' => 'جنسیت'],
        ['key' => 'mobile', 'label' => 'موبایل'],
        ['key' => 'subject', 'label' => 'رشته'],
        ['key' => 'hire_date', 'label' => 'تاریخ استخدام'],
    ];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    // ── ایجاد و ویرایش ──────────────────────────────────────

    public function openCreate(): void
    {
        $this->resetForm();
        $this->resetValidation();
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        $teacher = Teacher::findOrFail($id);

        $this->editingTeacherId = $teacher->id;
        $this->first_name = $teacher->first_name;
        $this->last_name = $teacher->last_name;
        $this->national_code = $teacher->national_code ?? '';
        $this->father_name = $teacher->father_name ?? '';
        $this->birth_date = $teacher->birth_date?->toDateString() ?? '';
        // مقدار enum باید اسکالر شود؛ پراپرتی Livewire از نوع string است
        $this->gender = $teacher->gender?->value ?? '';
        $this->mobile = $teacher->mobile;
        $this->phone = $teacher->phone ?? '';
        $this->email = $teacher->email ?? '';
        $this->subject = $teacher->subject ?? '';
        $this->hire_date = $teacher->hire_date?->toDateString() ?? '';

        $this->resetValidation();
        $this->showFormModal = true;
    }

    public function saveTeacher(): void
    {
        // ارقامی که با کیبورد فارسی تایپ می‌شوند پیش از اعتبارسنجی عادی شوند،
        // وگرنه «۰۹۱۲…» با regex موبایل نمی‌خواند
        $this->national_code = to_english_digits(trim($this->national_code));
        $this->mobile = to_english_digits(trim($this->mobile));
        $this->phone = to_english_digits(trim($this->phone));

        // رشتهٔ خالی نباید به ستون date برود
        $data = collect($this->validate($this->rules()))
            ->map(fn ($value) => $value === '' ? null : $value)
            ->all();

        if ($this->editingTeacherId !== null) {
            Teacher::findOrFail($this->editingTeacherId)->update($data);
            $message = 'اطلاعات استاد به‌روزرسانی شد.';
        } else {
            Teacher::create($data);
            $message = 'استاد جدید ثبت شد.';
        }

        $this->showFormModal = false;
        $this->resetForm();
        $this->success($message, position: 'toast-bottom');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        $ignore = $this->editingTeacherId;

        return [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'national_code' => [
                'required',
                'string',
                'size:10',
                new IranianNationalCode,
                // یک کد ملی دو استاد نمی‌سازد
                Rule::unique('teachers', 'national_code')->ignore($ignore),
            ],
            'father_name' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date_format:Y-m-d'],
            'gender' => ['required', Gender::rule()],
            'mobile' => [
                'required',
                'string',
                'regex:/^09\d{9}$/',
                Rule::unique('teachers', 'mobile')->ignore($ignore),
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'subject' => ['nullable', 'string', 'max:80'],
            'hire_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    private function resetForm(): void
    {
        $this->reset([
            'first_name', 'last_name', 'national_code', 'father_name', 'birth_date',
            'gender', 'mobile', 'phone', 'email', 'subject', 'hire_date',
        ]);

        $this->editingTeacherId = null;
    }

    // ── جزئیات ──────────────────────────────────────────────

    public function viewTeacher(int $id): void
    {
        $this->viewingTeacherId = $id;
        $this->showViewModal = true;
    }

    #[Computed]
    public function viewedTeacher(): ?Teacher
    {
        if ($this->viewingTeacherId === null) {
            return null;
        }

        return Teacher::with(['profile', 'subjects', 'experiences'])
            ->find($this->viewingTeacherId);
    }

    /**
     * خلاصهٔ حضور و غیاب استادِ در حال مشاهده (شماره 67).
     *
     * @return array{recorded: int, attended: int, hours: float}
     */
    #[Computed]
    public function viewedTeacherAttendance(): array
    {
        return TeacherAttendance::summaryFor(Teacher::find($this->viewingTeacherId));
    }

    /**
     * تاریخچهٔ ارزیابی عملکرد استادِ در حال مشاهده (شماره 68).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\TeacherEvaluation>
     */
    #[Computed]
    public function viewedTeacherEvaluations()
    {
        if ($this->viewingTeacherId === null) {
            return collect();
        }

        return \App\Models\TeacherEvaluation::query()
            ->where('teacher_id', $this->viewingTeacherId)
            ->with(['evaluator', 'items'])
            ->latestFirst()
            ->get();
    }

    // ── حذف ─────────────────────────────────────────────────

    public function confirmDelete(int $id): void
    {
        $this->deletingTeacherId = $id;
        $this->showDeleteModal = true;
    }

    #[Computed]
    public function deletingTeacher(): ?Teacher
    {
        return $this->deletingTeacherId === null
            ? null
            : Teacher::find($this->deletingTeacherId);
    }

    public function deleteTeacher(): void
    {
        abort_if($this->deletingTeacherId === null, 404);

        $teacher = Teacher::findOrFail($this->deletingTeacherId);
        $name = $teacher->full_name;

        $teacher->delete();

        $this->showDeleteModal = false;
        $this->deletingTeacherId = null;

        $this->success("استاد «{$name}» حذف شد.", position: 'toast-bottom');
    }

    #[Computed]
    public function teachers()
    {
        $teachers = Teacher::query()
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query
                        ->where('first_name', 'like', '%'.$this->search.'%')
                        ->orWhere('last_name', 'like', '%'.$this->search.'%')
                        ->orWhere('mobile', 'like', '%'.$this->search.'%')
                        ->orWhere('national_code', 'like', '%'.$this->search.'%');
                });
            })
            // Without a deterministic order MySQL may return rows in any
            // order, which makes paginate() repeat or skip rows across pages.
            ->orderByDesc('id')
            ->paginate(10);

        $teachers->getCollection()->transform(
            function ($teacher, $index) use ($teachers) {
                $teacher->row_number = $teachers->firstItem() + $index;

                $teacher->full_name = "{$teacher->first_name} {$teacher->last_name}";

                return $teacher;
            }
        );

        return $teachers;
    }
};

?>

<div class="p-6">

    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">

        <div>
            <h1 class="text-2xl font-bold">
                {{ $title }}
            </h1>

            <p class="text-sm opacity-60 mt-1">
                مدیریت اطلاعات اساتید آموزشگاه
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <x-button label="حضور و غیاب اساتید" icon="o-check-badge" class="btn-outline"
                      :link="route('teachers.attendance')" />

            <x-button
                label="استاد جدید"
                icon="o-plus"
                class="btn-primary"
                wire:click="openCreate" />
        </div>

    </div>

    <div class="mb-6">

        <x-input label="جستجوی استاد" placeholder="نام، نام خانوادگی، موبایل یا کد ملی..." icon="o-magnifying-glass"
            wire:model.live="search" />

    </div>

    <div class="bg-base-100 rounded-box shadow">

        @if ($this->teachers->isEmpty())
        <div class="bg-base-100 rounded-box shadow p-10 text-center">
            <div class="flex justify-center mb-4">
                <x-icon
                    name="o-magnifying-glass"
                    class="w-12 h-12 opacity-30" />
            </div>

            <h3 class="text-lg font-bold">
                استادی پیدا نشد
            </h3>

            <p class="text-sm opacity-60 mt-2">
                @if ($search)
                استادی با عبارت «{{ $search }}» پیدا نشد.
                @else
                هنوز هیچ استادی ثبت نشده است.
                @endif
            </p>

            @if ($search)
            <x-button
                label="پاک کردن جستجو"
                icon="o-x-mark"
                class="btn-sm mt-4"
                wire:click="$set('search', '')" />
            @else
            <x-button
                label="ثبت اولین استاد"
                icon="o-plus"
                class="btn-sm btn-primary mt-4"
                wire:click="openCreate" />
            @endif
        </div>
        @else
        <div class="bg-base-100 rounded-box shadow overflow-hidden">
            <div class="overflow-x-auto">
                <x-table
                    :headers="$headers"
                    :rows="$this->teachers"
                    striped
                    hover>

                    @scope('cell_gender', $teacher)
                    {{ $teacher->genderLabel() }}
                    @endscope

                    @scope('cell_hire_date', $teacher)
                    {{ $teacher->hire_date ? to_persian_digits(jalali_date($teacher->hire_date)) : '—' }}
                    @endscope

                    @scope('actions', $teacher)
                    <div class="flex items-center gap-1">
                        <x-button
                            icon="o-eye"
                            class="btn-sm btn-ghost"
                            wire:click="viewTeacher({{ $teacher->id }})"
                            aria-label="مشاهده" />

                        <x-button
                            icon="o-pencil"
                            class="btn-sm btn-ghost"
                            wire:click="openEdit({{ $teacher->id }})"
                            aria-label="ویرایش" />

                        <x-button
                            icon="o-trash"
                            class="btn-sm btn-ghost text-error"
                            wire:click="confirmDelete({{ $teacher->id }})"
                            aria-label="حذف" />
                    </div>
                    @endscope

                </x-table>
            </div>
        </div>

        <div class="mt-4">
            {{ $this->teachers->links() }}
        </div>
        @endif

    </div>

    {{-- ── فرم ایجاد/ویرایش ─────────────────────────────────── --}}
    <x-modal wire:model="showFormModal" title="{{ $editingTeacherId ? 'ویرایش استاد' : 'ثبت استاد جدید' }}" separator>
        <div class="space-y-6">

            <div>
                <h3 class="text-base font-bold mb-4">
                    اطلاعات هویتی
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                    <x-input label="نام" wire:model="first_name" placeholder="مثلاً علی" error="first_name" />

                    <x-input label="نام خانوادگی" wire:model="last_name" placeholder="مثلاً رضایی" error="last_name" />

                    <x-input label="کد ملی" wire:model="national_code" placeholder="۱۰ رقم" error="national_code" />

                    <x-input label="نام پدر" wire:model="father_name" placeholder="مثلاً محمد" error="father_name" />

                    <livewire:jalali-date-picker wire:model.live="birth_date" label="تاریخ تولد (شمسی)" />

                    <x-select
                        label="جنسیت"
                        wire:model="gender"
                        :options="Gender::options()"
                        option-value="id"
                        option-label="name"
                        placeholder="انتخاب جنسیت"
                        error="gender" />

                </div>
            </div>

            <div>
                <h3 class="text-base font-bold mb-4">
                    اطلاعات تماس
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                    <x-input label="موبایل" wire:model="mobile" placeholder="۰۹۱۲۳۴۵۶۷۸۹" error="mobile" />

                    <x-input label="تلفن ثابت" wire:model="phone" placeholder="۰۲۴۱۲۳۴۵۶۷۸" error="phone" />

                    <x-input label="ایمیل" wire:model="email" placeholder="example@academy.ir" error="email" />

                    <x-input label="رشتهٔ تدریس" wire:model="subject" placeholder="مثلاً ریاضی" error="subject" />

                </div>
            </div>

            <div>
                <h3 class="text-base font-bold mb-4">
                    اطلاعات شغلی
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                    <livewire:jalali-date-picker wire:model.live="hire_date" label="تاریخ استخدام (شمسی)" />

                </div>
            </div>

        </div>

        <x-slot:actions>

            <x-button label="انصراف" wire:click="$set('showFormModal', false)" />

            <x-button
                label="{{ $editingTeacherId ? 'ذخیرهٔ تغییرات' : 'ثبت استاد' }}"
                icon="o-check"
                class="btn-primary"
                wire:click="saveTeacher"
                wire:loading.attr="disabled"
                wire:target="saveTeacher" />

        </x-slot:actions>

    </x-modal>

    {{-- ── جزئیات استاد ─────────────────────────────────────── --}}
    <x-modal wire:model="showViewModal" title="جزئیات استاد" separator>

        @if ($teacher = $this->viewedTeacher)
            <div class="space-y-4">

                <dl class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="opacity-60">نام و نام خانوادگی</dt>
                        <dd class="font-bold">{{ $teacher->full_name }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">کد ملی</dt>
                        <dd>{{ $teacher->national_code ? to_persian_digits($teacher->national_code) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">جنسیت</dt>
                        <dd>{{ $teacher->genderLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">نام پدر</dt>
                        <dd>{{ $teacher->father_name ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">تاریخ تولد</dt>
                        <dd>{{ $teacher->birth_date ? to_persian_digits(jalali_date($teacher->birth_date)) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">تاریخ استخدام</dt>
                        <dd>{{ $teacher->hire_date ? to_persian_digits(jalali_date($teacher->hire_date)) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">موبایل</dt>
                        <dd>{{ to_persian_digits($teacher->mobile) }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">ایمیل</dt>
                        <dd>{{ $teacher->email ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">رشتهٔ تدریس</dt>
                        <dd>{{ $teacher->subject ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">تخصص‌ها</dt>
                        <dd>{{ $teacher->specialtyLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">سوابق</dt>
                        <dd>{{ $teacher->experiencesLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">وضعیت پرونده</dt>
                        <dd>{{ $teacher->profile ? $teacher->statusLabel() : 'پرونده تنظیم نشده' }}</dd>
                    </div>
                </dl>

                <p class="text-xs opacity-60">
                    دوره‌های این استاد: {{ to_persian_digits($teacher->courses()->count()) }}
                </p>

                {{-- حضور و غیاب خود استاد (شماره 67): هر سه عدد از یک جدول
                     می‌آیند تا «حاضر» هیچ‌وقت از «ثبت‌شده» بیشتر نشود. --}}
                <div class="text-sm border-t border-base-200 pt-3">
                    <div class="opacity-60 mb-1">حضور و غیاب</div>

                    <div class="flex flex-wrap gap-x-6 gap-y-1">
                        <span>جلسات ثبت‌شده: {{ to_persian_digits($this->viewedTeacherAttendance['recorded']) }}</span>
                        <span>جلسات حاضر: {{ to_persian_digits($this->viewedTeacherAttendance['attended']) }}</span>
                        <span class="font-bold">
                            ساعت حاضر: {{ to_persian_digits(number_format($this->viewedTeacherAttendance['hours'], 2)) }}
                        </span>
                    </div>
                </div>

                {{-- ارزیابی عملکرد (شماره 68): تاریخچه و میانگین --}}
                <div class="text-sm border-t border-base-200 pt-3">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <span class="opacity-60">ارزیابی عملکرد</span>
                        <span class="flex gap-1">
                            <a href="{{ route('teachers.evaluations', ['teacher' => $teacher->id]) }}" class="btn btn-xs btn-ghost">تاریخچه</a>
                            <a href="{{ route('teachers.evaluations', ['teacher' => $teacher->id]) }}" class="btn btn-xs btn-outline">ثبت ارزیابی</a>
                        </span>
                    </div>

                    @php($teacherEvaluations = $this->viewedTeacherEvaluations)
                    @if ($teacherEvaluations->isEmpty())
                        <p class="opacity-60 text-xs">هنوز ارزیابی‌ای برای این استاد ثبت نشده است.</p>
                    @else
                        <p class="mb-2">
                            میانگین کل:
                            <span class="font-bold">{{ $teacher->averageEvaluationScore() === null ? '—' : to_persian_digits(number_format($teacher->averageEvaluationScore(), 2)) }} از ۵</span>
                            <span class="opacity-60">({{ to_persian_digits($teacherEvaluations->count()) }} ارزیابی)</span>
                        </p>
                        <ul class="space-y-1">
                            @foreach ($teacherEvaluations as $evaluation)
                                <li class="flex flex-wrap items-center gap-2 border-b border-base-200 last:border-0 py-1">
                                    <span class="badge badge-sm">{{ to_persian_digits(number_format((float) $evaluation->overall_score, 2)) }}</span>
                                    <span>{{ to_persian_digits($evaluation->dateJalali()) }}</span>
                                    <span class="opacity-60 text-xs">ارزیاب: {{ $evaluation->evaluatorName() }}</span>
                                    @if ($evaluation->summary)
                                        <span class="opacity-60 text-xs">— {{ \Illuminate\Support\Str::limit($evaluation->summary, 60) }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

            </div>
        @endif

        <x-slot:actions>
            <a href="{{ route('teachers.evaluations', ['teacher' => $viewingTeacherId]) }}" class="btn btn-sm btn-outline">تاریخچهٔ ارزیابی‌ها</a>
            <x-button
                label="ویرایش"
                icon="o-pencil"
                wire:click="openEdit({{ $viewingTeacherId }}); $set('showViewModal', false)" />
            <x-button label="بستن" wire:click="$set('showViewModal', false)" />
        </x-slot:actions>

    </x-modal>

    {{-- ── تأیید حذف ────────────────────────────────────────── --}}
    <x-modal wire:model="showDeleteModal" title="حذف استاد" separator>

        @if ($teacher = $this->deletingTeacher)
            <p class="text-sm">
                استاد «{{ $teacher->full_name }}» حذف شود؟
                این عملیات قابل بازگشت نیست.
            </p>

            @if ($teacher->courses()->exists())
                <p class="text-xs text-warning mt-2">
                    این استاد {{ to_persian_digits($teacher->courses()->count()) }} دوره دارد؛
                    دوره‌ها باقی می‌مانند و فقط استادشان خالی می‌شود.
                </p>
            @endif
        @endif

        <x-slot:actions>
            <x-button label="انصراف" wire:click="$set('showDeleteModal', false)" />
            <x-button
                label="حذف"
                icon="o-trash"
                class="btn-error"
                wire:click="deleteTeacher"
                wire:loading.attr="disabled"
                wire:target="deleteTeacher" />
        </x-slot:actions>

    </x-modal>

</div>
