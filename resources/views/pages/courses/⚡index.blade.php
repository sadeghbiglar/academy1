<?php

use App\Enums\BillingCycle;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\GradeLevel;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

new #[Layout('layouts::academy')]
class extends Component {
    use Toast;
    use WithPagination;

    public string $title = 'دوره‌ها';

    public string $search = '';

    public string $statusFilter = '';

    public string $gradeLevelFilter = '';

    public bool $showCreateModal = false;

    // فرم ایجاد. رشته‌ها نگه داشته می‌شوند چون کاربر تایپ می‌کند؛ تبدیل عدد در
    // مرحلهٔ validate انجام می‌شود، چون parse_number('') مقدار null می‌دهد نه صفر
    public string $new_title = '';
    public string $new_code = '';
    public string $new_subject_id = '';

    /** پایهٔ تحصیلی دوره (شماره 94)؛ خالی یعنی از پایهٔ درس ارث می‌برد. */
    public string $new_grade_level_id = '';
    public string $new_teacher_id = '';
    public string $new_capacity = '';
    public string $new_session_count = '';
    public string $new_session_duration = '';
    public string $new_base_fee = '';

    /** صدور خودکار شهریه (شماره 83): خالی یعنی فاکتور دستی. */
    public string $new_billing_cycle = '';

    public string $new_billing_installments = '1';

    /** تاریخ شروع: مقدار این property همیشه میلادی ISO است. */
    public string $new_starts_at = '';

    public array $headers = [
        ['key' => 'row_number', 'label' => '#'],
        ['key' => 'title', 'label' => 'عنوان'],
        ['key' => 'subject', 'label' => 'درس'],
        ['key' => 'grade_level', 'label' => 'پایه'],
        ['key' => 'teacher', 'label' => 'استاد'],
        ['key' => 'capacity', 'label' => 'ظرفیت'],
        ['key' => 'base_fee', 'label' => 'شهریه'],
        ['key' => 'status', 'label' => 'وضعیت'],
        ['key' => 'starts_at', 'label' => 'شروع'],
    ];

    /** جست‌وجو و فیلتر باید صفحه را برگردانند، وگرنه کاربر روی صفحهٔ خالی گیر می‌کند. */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedGradeLevelFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'gradeLevelFilter']);
    }

    public function createCourse(): void
    {
        $this->validate(
            [
                'new_title' => ['required', 'string', 'min:3', 'max:255'],
                'new_code' => ['nullable', 'string', 'max:30', Rule::unique('courses', 'code')],
                'new_subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
                'new_grade_level_id' => ['nullable', 'integer', Rule::exists('grade_levels', 'id')],
                'new_teacher_id' => ['nullable', 'integer', Rule::exists('teachers', 'id')],
                'new_capacity' => ['required', 'integer', 'min:0', 'max:1000'],
                'new_session_count' => ['required', 'integer', 'min:0', 'max:500'],
                'new_session_duration' => ['required', 'integer', 'min:15', 'max:480'],
                'new_base_fee' => ['required', 'integer', 'min:0'],
                'new_billing_cycle' => ['nullable', 'in:'.implode(',', array_column(BillingCycle::options(), 'id'))],
                'new_billing_installments' => ['required', 'integer', 'min:1', 'max:60'],
                'new_starts_at' => ['nullable', 'date_format:Y-m-d'],
            ],
            [],
            [
                'new_title' => 'عنوان',
                'new_code' => 'کد دوره',
                'new_subject_id' => 'درس',
                'new_grade_level_id' => 'پایه',
                'new_teacher_id' => 'استاد',
                'new_capacity' => 'ظرفیت',
                'new_session_count' => 'تعداد جلسات',
                'new_session_duration' => 'مدت هر جلسه',
                'new_base_fee' => 'شهریه',
                'new_billing_cycle' => 'الگوی شهریه',
                'new_billing_installments' => 'تعداد دفعات',
                'new_starts_at' => 'تاریخ شروع',
            ],
        );

        // ظرفیت ۰ یعنی نامحدود و ذخیره‌سازی باید عدد باشد نه رشتهٔ خالی؛
        // parse_number('') مقدار null می‌دهد، نه صفر
        Course::create([
            'title' => $this->new_title,
            'code' => $this->new_code === '' ? null : $this->new_code,
            'subject_id' => (int) $this->new_subject_id,
            'grade_level_id' => $this->new_grade_level_id === '' ? null : (int) $this->new_grade_level_id,
            'teacher_id' => $this->new_teacher_id === '' ? null : (int) $this->new_teacher_id,

            'capacity' => (int) $this->new_capacity,
            'session_count' => (int) $this->new_session_count,
            'session_duration' => (int) $this->new_session_duration,
            'base_fee' => (int) $this->new_base_fee,
            'billing_cycle' => $this->new_billing_cycle === '' ? null : $this->new_billing_cycle,
            'billing_installments' => (int) $this->new_billing_installments,

            'starts_at' => $this->new_starts_at === '' ? null : $this->new_starts_at,
            'status' => CourseStatus::Open,
        ]);

        $this->resetCreateForm();
        $this->showCreateModal = false;
        $this->resetPage();

        $this->success('ایجاد شد', 'دورهٔ جدید ثبت شد.');
    }

    public function resetCreateForm(): void
    {
        $this->reset([
            'new_title', 'new_code', 'new_subject_id', 'new_grade_level_id', 'new_teacher_id',
            'new_capacity', 'new_session_count', 'new_session_duration',
            'new_base_fee', 'new_starts_at', 'new_billing_cycle', 'new_billing_installments',
        ]);
    }

    public ?int $viewingCourseId = null;

    public bool $showViewModal = false;

    /**
     * جزئیات دوره، همراه با آمار ثبت‌نام.
     *
     * خود مدل به view داده می‌شود تا همهٔ فیلدهای ذخیره‌شده دیده شوند؛ فهرست
     * دستی فیلدها بعداً با افزودن ستون فراموش می‌شود.
     */
    public function viewCourse(int $id): void
    {
        $this->viewingCourseId = Course::findOrFail($id)->id;

        $this->showViewModal = true;
    }

    public function closeView(): void
    {
        $this->showViewModal = false;
        $this->viewingCourseId = null;
    }

    #[Computed]
    public function viewedCourse()
    {
        if ($this->viewingCourseId === null) {
            return null;
        }

        return Course::query()
            ->with(['subject', 'teacher', 'enrollments.student', 'chapters.resources', 'resources'])
            ->find($this->viewingCourseId);
    }

    public ?int $deletingCourseId = null;

    public bool $showDeleteModal = false;

    /** عنوان دوره‌ای که قرار است حذف شود، تا کاربر بداند چه چیزی را تأیید می‌کند. */
    public string $deletingCourseTitle = '';

    public ?int $deletingCourseEnrollments = null;

    public function confirmDelete(int $id): void
    {
        $course = Course::findOrFail($id);

        $this->deletingCourseId = $course->id;
        $this->deletingCourseTitle = $course->title;
        $this->deletingCourseEnrollments = $course->confirmedEnrollmentsCount();

        $this->resetValidation();

        $this->showDeleteModal = true;
    }

    public function deleteCourse(): void
    {
        $course = Course::findOrFail($this->deletingCourseId);

        // بررسی دوباره در لحظهٔ حذف، نه فقط وقتی مودال باز شد: بین باز شدن
        // مودال و تأیید، ممکن است ثبت‌نام قطعی اضافه شده باشد
        if (! $course->isDeletable()) {
            $this->showDeleteModal = false;

            throw ValidationException::withMessages([
                'delete' => 'این دوره ثبت‌نام قطعی دارد و حذف نمی‌شود. آن را بایگانی کنید.',
            ]);
        }

        $course->delete();

        $this->cancelDelete();

        $this->success('حذف شد', 'دورهٔ «'.$course->title.'» حذف شد.');
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->deletingCourseId = null;
        $this->deletingCourseTitle = '';
        $this->deletingCourseEnrollments = null;
        $this->resetValidation();
    }

    public ?int $editingCourseId = null;

    public bool $showEditModal = false;

    /** فرم ویرایش با همان نام‌های فرم ایجاد پر می‌شود تا یک منطق اعتبارسنجی داشته باشیم. */
    public function editCourse(int $id): void
    {
        $course = Course::find($id);

        // شناسهٔ ناموجود نباید استثنا بدهد: کلیک روی لینک کهنه یا شناسهٔ حذف‌شده
        // باید بی‌صدا فرم را بسته نگه دارد، نه صفحه را با 404 یا خطا بکشد.
        if ($course === null) {
            return;
        }

        $this->editingCourseId = $course->id;

        $this->new_title = $course->title;
        $this->new_code = $course->code ?? '';
        $this->new_subject_id = (string) $course->subject_id;
        $this->new_grade_level_id = $course->grade_level_id ? (string) $course->grade_level_id : '';
        $this->new_teacher_id = $course->teacher_id ? (string) $course->teacher_id : '';
        $this->new_capacity = (string) $course->capacity;
        $this->new_session_count = (string) $course->session_count;
        $this->new_session_duration = (string) $course->session_duration;
        $this->new_base_fee = (string) $course->base_fee;
        $this->new_billing_cycle = $course->billing_cycle?->value ?? '';
        $this->new_billing_installments = (string) $course->billingPeriods();

        // میلادی ISO؛ خود JalaliDatePicker نمایش شمسی را از این می‌سازد
        $this->new_starts_at = $course->starts_at?->format('Y-m-d') ?? '';

        $this->resetValidation();

        $this->showEditModal = true;
    }

    public function updateCourse(): void
    {
        abort_if($this->editingCourseId === null, 404);

        $this->validate(
            [
                'new_title' => ['required', 'string', 'min:3', 'max:255'],
                'new_code' => [
                    'nullable', 'string', 'max:30',
                    // کد خودِ همین رکورد نباید با خودش تکراری حساب شود
                    Rule::unique('courses', 'code')->ignore($this->editingCourseId),
                ],
                'new_subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
                'new_grade_level_id' => ['nullable', 'integer', Rule::exists('grade_levels', 'id')],
                'new_teacher_id' => ['nullable', 'integer', Rule::exists('teachers', 'id')],
                'new_capacity' => ['required', 'integer', 'min:0', 'max:1000'],
                'new_session_count' => ['required', 'integer', 'min:0', 'max:500'],
                'new_session_duration' => ['required', 'integer', 'min:15', 'max:480'],
                'new_base_fee' => ['required', 'integer', 'min:0'],
                'new_billing_cycle' => ['nullable', 'in:'.implode(',', array_column(BillingCycle::options(), 'id'))],
                'new_billing_installments' => ['required', 'integer', 'min:1', 'max:60'],
                'new_starts_at' => ['nullable', 'date_format:Y-m-d'],
            ],
            [],
            [
                'new_title' => 'عنوان',
                'new_code' => 'کد دوره',
                'new_subject_id' => 'درس',
                'new_grade_level_id' => 'پایه',
                'new_teacher_id' => 'استاد',
                'new_capacity' => 'ظرفیت',
                'new_session_count' => 'تعداد جلسات',
                'new_session_duration' => 'مدت هر جلسه',
                'new_base_fee' => 'شهریه',
                'new_billing_cycle' => 'الگوی شهریه',
                'new_billing_installments' => 'تعداد دفعات',
                'new_starts_at' => 'تاریخ شروع',
            ],
        );

        Course::findOrFail($this->editingCourseId)->update([
            'title' => $this->new_title,
            'code' => $this->new_code === '' ? null : $this->new_code,
            'subject_id' => (int) $this->new_subject_id,
            'grade_level_id' => $this->new_grade_level_id === '' ? null : (int) $this->new_grade_level_id,
            'teacher_id' => $this->new_teacher_id === '' ? null : (int) $this->new_teacher_id,
            'capacity' => (int) $this->new_capacity,
            'session_count' => (int) $this->new_session_count,
            'session_duration' => (int) $this->new_session_duration,
            'base_fee' => (int) $this->new_base_fee,
            'billing_cycle' => $this->new_billing_cycle === '' ? null : $this->new_billing_cycle,
            'billing_installments' => (int) $this->new_billing_installments,
            'starts_at' => $this->new_starts_at === '' ? null : $this->new_starts_at,
        ]);

        $this->resetCreateForm();
        $this->editingCourseId = null;
        $this->showEditModal = false;

        $this->success('ذخیره شد', 'تغییرات دوره ثبت شد.');
    }

    public function cancelEdit(): void
    {
        $this->editingCourseId = null;
        $this->showEditModal = false;
        $this->resetCreateForm();
        $this->resetValidation();
    }

    #[Computed]
    public function subjectOptions(): array
    {
        return Subject::query()->active()->orderBy('grade_level')->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Subject $s) => ['id' => $s->id, 'name' => $s->name])
            ->all();
    }

    #[Computed]
    public function gradeLevelOptions(): array
    {
        return GradeLevel::query()->active()->ordered()
            ->get(['id', 'name'])
            ->map(fn (GradeLevel $level) => ['id' => $level->id, 'name' => $level->name])
            ->all();
    }

    #[Computed]
    public function teacherOptions(): array
    {
        return Teacher::query()->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn (Teacher $t) => ['id' => $t->id, 'name' => $t->first_name.' '.$t->last_name])
            ->all();
    }

    #[Computed]
    public function courses()
    {
        $courses = Course::query()
            ->with(['subject.gradeLevel', 'gradeLevel', 'teacher'])
            ->when($this->search !== '', function ($query) {
                // نام درس و استاد هم قابل جست‌وجوست، از راه رابطه — وگرنه عنوانی که
                // کاربر می‌زند در خودِ ردیف دوره نیست
                $term = '%'.$this->search.'%';

                $query->where(function ($query) use ($term) {
                    $query->where('title', 'like', $term)
                        ->orWhereHas('subject', fn ($q) => $q->where('name', 'like', $term))
                        ->orWhereHas('teacher', fn ($q) => $q
                            ->where('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term));
                });
            })
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->gradeLevelFilter !== '', function ($query) {
                $levelId = (int) $this->gradeLevelFilter;

                // پایهٔ خود دوره، یا اگر تعیین نشده پایهٔ درسش؛ چون نمایش هم همین
                // ترتیب را دارد، فیلتر با چیزی که کاربر می‌بیند یکی است
                $query->where(function ($inner) use ($levelId) {
                    $inner->where('grade_level_id', $levelId)
                        ->orWhere(function ($fallback) use ($levelId) {
                            $fallback->whereNull('grade_level_id')
                                ->whereHas('subject', fn ($subject) => $subject->where('grade_level_id', $levelId));
                        });
                });
            })

            // ترتیب قطعی. بدون orderBy، MySQL ردیف‌ها را به هر ترتیبی برمی‌گرداند و
            // صفحه‌بندی تکرار یا رد می‌کند.
            ->orderByDesc('id')
            ->paginate(15);

        // شمارهٔ ردیف روی خود مدل می‌نشیند، چون scope جدول آرگومان شماره را
        // دریافت نمی‌کند و باید از خود صفحه شروع شماره را بداند
        $courses->getCollection()->each(
            fn (Course $course, int $index) => $course->row_number = $courses->firstItem() + $index
        );

        return $courses;
    }

    /**
     * تعداد ثبت‌نام‌های قطعی برای همهٔ دوره‌ها در یک کوئری.
     *
     * یک کوئری به‌ازای هر ردیفِ جدول یعنی ۱۵ کوئری اضافه برای یک صفحه.
     *
     * کلیدها با array_map به int تبدیل می‌شوند: pluck روی بعضی درایورها کلید را
     * رشته می‌دهد و `$counts[$course->id]` با کلید عددی بی‌صدا به null می‌رسد —
     * یعنی ستون ظرفیت همیشه خالی نشان داده می‌شود، بدون هیچ خطایی.
     */
    #[Computed]
    public function confirmedCounts(): array
    {
        $counts = CourseEnrollment::query()
            ->where('status', EnrollmentStatus::Confirmed->value)
            ->selectRaw('course_id, count(*) as total')
            ->groupBy('course_id')
            ->pluck('total', 'course_id')
            ->all();

        return array_map('intval', $counts);
    }

    public function render()
    {
        return view('pages.courses.index', [
            'statusOptions' => CourseStatus::options(),
            'billingCycleOptions' => BillingCycle::options(),
        ]);
    }
}
?>
