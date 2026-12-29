<?php

use App\Enums\EvaluationCriterion;
use App\Models\Teacher;
use App\Models\TeacherEvaluation;
use App\Rules\ValidJalaliDate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * ارزیابی عملکرد استاد (شماره 68).
 *
 * فرم با پنج معیار و نمرهٔ ۱ تا ۵، تاریخ شمسی و ارزیابِ ورودکرده. تاریخ
 * شمسی در ورودی و جدول دیده می‌شود و میلادی ذخیره می‌شود؛ تاریخ آینده رد
 * می‌شود. فیلتر استاد تاریخچهٔ همان استاد را نشان می‌دهد.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithPagination;

    public string $title = 'ارزیابی اساتید';

    public string $teacherFilter = '';

    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $evaluation_teacher_id = '';

    public string $evaluation_date = '';

    public array $scores = [];

    public string $summary = '';

    public bool $showDetailsModal = false;

    public ?int $detailsId = null;

    public bool $showDeleteModal = false;

    public ?int $deletingId = null;

    public string $deletingLabel = '';

    public function mount(): void
    {
        $teacher = request('teacher');

        if ($teacher !== null && Teacher::query()->whereKey($teacher)->exists()) {
            $this->teacherFilter = (string) (int) $teacher;
        }
    }

    public function updatedTeacherFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function teacherOptions(): array
    {
        return Teacher::query()->orderBy('last_name')->orderBy('first_name')->get()
            ->map(fn (Teacher $teacher) => ['id' => (string) $teacher->id, 'name' => $teacher->full_name])
            ->all();
    }

    #[Computed]
    public function evaluations()
    {
        return TeacherEvaluation::query()
            ->with(['teacher', 'evaluator', 'items'])
            ->when($this->teacherFilter !== '', fn ($query) => $query->where('teacher_id', (int) $this->teacherFilter))
            ->latestFirst()
            ->paginate(10);
    }

    #[Computed]
    public function filteredStats(): array
    {
        $query = TeacherEvaluation::query()
            ->when($this->teacherFilter !== '', fn ($q) => $q->where('teacher_id', (int) $this->teacherFilter));

        return [
            'count' => (clone $query)->count(),
            'average' => (clone $query)->avg('overall_score'),
        ];
    }

    /** آخرین ارزیابی هر استاد در فهرست، برای پرچم «بدون ارزیابی». */
    #[Computed]
    public function unassessedTeachers(): int
    {
        return Teacher::query()->whereDoesntHave('evaluations')->count();
    }

    #[Computed]
    public function criteria(): array
    {
        return EvaluationCriterion::options();
    }

    #[Computed]
    public function scoreOptions(): array
    {
        return EvaluationCriterion::scoreOptions();
    }

    #[Computed]
    public function details(): ?TeacherEvaluation
    {
        if ($this->detailsId === null) {
            return null;
        }

        return TeacherEvaluation::query()->with(['teacher', 'evaluator', 'items'])->find($this->detailsId);
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->editingId = null;
        $this->evaluation_teacher_id = $this->teacherFilter;
        $this->evaluation_date = jalali_date(today());
        $this->scores = array_fill_keys(array_map(fn (EvaluationCriterion $criterion) => $criterion->value, EvaluationCriterion::cases()), '');
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        $evaluation = TeacherEvaluation::query()->with('items')->findOrFail($id);

        $this->resetForm();
        $this->editingId = $evaluation->id;
        $this->evaluation_teacher_id = (string) $evaluation->teacher_id;
        $this->evaluation_date = $evaluation->dateJalali();
        $this->summary = (string) $evaluation->summary;

        foreach (EvaluationCriterion::cases() as $criterion) {
            $score = $evaluation->items->firstWhere('criterion', $criterion)?->score;
            $this->scores[$criterion->value] = $score === null ? '' : (string) $score;
        }

        $this->showFormModal = true;
    }

    public function saveEvaluation(): void
    {
        $rules = [
            'evaluation_teacher_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('teachers', 'id')],
            'evaluation_date' => ['required', 'string'],
            'summary' => ['nullable', 'string', 'max:2000'],
        ];

        foreach (EvaluationCriterion::cases() as $criterion) {
            $rules['scores.'.$criterion->value] = ['required', 'integer', 'min:1', 'max:5'];
        }

        $labels = ['evaluation_teacher_id' => 'استاد', 'evaluation_date' => 'تاریخ ارزیابی', 'summary' => 'خلاصه/بازخورد'];

        foreach (EvaluationCriterion::cases() as $criterion) {
            $labels['scores.'.$criterion->value] = 'نمرهٔ '.$criterion->label();
        }

        $this->validate($rules, [], $labels);

        if (! ValidJalaliDate::passes($this->evaluation_date)) {
            $this->addError('evaluation_date', 'تاریخ باید شمسی معتبر باشد؛ مثل ۱۴۰۵/۰۷/۰۱.');

            return;
        }

        $miladi = miladi_date($this->evaluation_date);

        if (Carbon::parse($miladi)->gt(today())) {
            $this->addError('evaluation_date', 'تاریخ ارزیابی نمی‌تواند در آینده باشد.');

            return;
        }

        $teacher = Teacher::query()->findOrFail((int) $this->evaluation_teacher_id);
        $existing = $this->editingId === null ? null : TeacherEvaluation::query()->findOrFail($this->editingId);

        if ($existing !== null && (int) $existing->teacher_id !== $teacher->id) {
            $this->addError('evaluation_teacher_id', 'استادِ ارزیابی قابل تغییر نیست؛ ارزیابی تازه ثبت کنید.');

            return;
        }

        $values = [];

        foreach (EvaluationCriterion::cases() as $criterion) {
            $values[$criterion->value] = (int) $this->scores[$criterion->value];
        }

        try {
            TeacherEvaluation::record(
                $teacher,
                $miladi,
                $values,
                $this->summary === '' ? null : $this->summary,
                auth()->user(),
                $existing,
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key === 'score' ? 'scores' : $key, $messages[0]);
            }

            return;
        }

        $this->showFormModal = false;
        unset($this->evaluations, $this->filteredStats, $this->unassessedTeachers);

        $existing === null
            ? $this->success('ارزیابی ثبت شد', 'میانگین نمرهٔ معیارها در فهرست دیده می‌شود.')
            : $this->info('ذخیره شد', 'نمره‌ها و میانگین ارزیابی به‌روز شد.');
    }

    public function openDetails(int $id): void
    {
        $this->detailsId = $id;
        $this->showDetailsModal = true;
    }

    public function confirmDelete(int $id): void
    {
        $evaluation = TeacherEvaluation::query()->with('teacher')->findOrFail($id);

        $this->deletingId = $evaluation->id;
        $this->deletingLabel = ($evaluation->teacher?->full_name ?? '—').' — '.to_persian_digits($evaluation->dateJalali());
        $this->showDeleteModal = true;
    }

    public function deleteEvaluation(): void
    {
        if ($this->deletingId === null) {
            return;
        }

        TeacherEvaluation::query()->findOrFail($this->deletingId)->delete();

        $this->showDeleteModal = false;
        $this->deletingId = null;
        unset($this->evaluations, $this->filteredStats, $this->unassessedTeachers);

        $this->warning('حذف شد', 'ارزیابی و نمره‌های معیارهایش پاک شدند.');
    }

    public function clearFilter(): void
    {
        $this->reset(['teacherFilter']);
        $this->resetPage();
    }

    private function resetForm(): void
    {
        $this->evaluation_teacher_id = '';
        $this->evaluation_date = '';
        $this->scores = [];
        $this->summary = '';
        $this->resetValidation();
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="{{ route('teachers.index') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به اساتید</a>
            <h1 class="text-2xl font-bold mt-1">ارزیابی اساتید</h1>
        </div>
        <button type="button" class="btn btn-sm btn-primary" wire:click="openCreate">ارزیابی تازه</button>
    </div>

    <div class="stats stats-vertical sm:stats-horizontal shadow w-full">
        <div class="stat">
            <div class="stat-title">تعداد ارزیابی</div>
            <div class="stat-value text-lg">{{ to_persian_digits($this->filteredStats['count']) }}</div>
            <div class="stat-desc">{{ $teacherFilter === '' ? 'همهٔ اساتید' : 'فیلترشده' }}</div>
        </div>
        <div class="stat">
            <div class="stat-title">میانگین نمره</div>
            <div class="stat-value text-lg">
                {{ $this->filteredStats['average'] === null ? '—' : to_persian_digits(number_format((float) $this->filteredStats['average'], 2)) }}
            </div>
            <div class="stat-desc">از ۵</div>
        </div>
        <div class="stat">
            <div class="stat-title">اساتید بدون ارزیابی</div>
            <div class="stat-value text-lg">{{ to_persian_digits($this->unassessedTeachers) }}</div>
            <div class="stat-desc">تا امروز</div>
        </div>
    </div>

    <div class="flex flex-wrap items-end gap-2">
        <x-select label="استاد" wire:model.live="teacherFilter" class="w-64"
                  :options="$this->teacherOptions" option-value="id" option-label="name"
                  placeholder="همهٔ اساتید" />
        @if ($teacherFilter !== '')
            <button type="button" class="btn btn-sm btn-ghost" wire:click="clearFilter">حذف فیلتر</button>
        @endif
    </div>

    <div class="card bg-base-100 shadow-sm">
        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>استاد</th>
                        <th>تاریخ ارزیابی</th>
                        <th>میانگین</th>
                        <th>ارزیاب</th>
                        <th>خلاصه</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->evaluations as $index => $evaluation)
                        <tr wire:key="evaluation-{{ $evaluation->id }}">
                            <td>{{ to_persian_digits($this->evaluations->firstItem() + $index) }}</td>
                            <td>{{ $evaluation->teacher?->full_name ?? '—' }}</td>
                            <td>{{ to_persian_digits($evaluation->dateJalali()) }}</td>
                            <td>
                                <span class="badge badge-sm {{ $evaluation->overall_score >= 4 ? 'badge-success' : ($evaluation->overall_score >= 3 ? 'badge-warning' : 'badge-error') }}">
                                    {{ to_persian_digits(number_format((float) $evaluation->overall_score, 2)) }}
                                </span>
                            </td>
                            <td>{{ $evaluation->evaluatorName() }}</td>
                            <td class="max-w-56 truncate opacity-70">{{ $evaluation->summary ?: '—' }}</td>
                            <td class="text-left whitespace-nowrap">
                                <button type="button" class="btn btn-xs btn-ghost" wire:click="openDetails({{ $evaluation->id }})">جزئیات</button>
                                <button type="button" class="btn btn-xs btn-ghost" wire:click="openEdit({{ $evaluation->id }})">ویرایش</button>
                                <button type="button" class="btn btn-xs btn-outline btn-error" wire:click="confirmDelete({{ $evaluation->id }})">حذف</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center opacity-60 py-8">ارزیابی‌ای با این فیلتر ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3 border-t border-base-200">
            {{ $this->evaluations->links() }}
        </div>
    </div>

    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-xl max-h-[90vh] overflow-y-auto">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">{{ $editingId === null ? 'ارزیابی تازه' : 'ویرایش ارزیابی' }}</h2>

                    <div class="grid gap-3 md:grid-cols-2">
                        @if ($editingId === null)
                            <x-select label="استاد" wire:model="evaluation_teacher_id" :options="$this->teacherOptions"
                                      option-value="id" option-label="name" error="evaluation_teacher_id" placeholder="انتخاب استاد" />
                        @else
                            <x-input label="استاد" wire:model="evaluation_teacher_id" disabled error="evaluation_teacher_id" />
                        @endif
                        <x-input label="تاریخ ارزیابی (شمسی)" dir="ltr" placeholder="۱۴۰۵/۰۷/۰۱"
                                 wire:model="evaluation_date" error="evaluation_date" />
                    </div>

                    @foreach ($this->criteria as $criterion)
                        <div class="border border-base-200 rounded-box p-2">
                            <x-select :label="$criterion['name']" wire:model="scores.{{ $criterion['id'] }}"
                                      :options="$this->scoreOptions" option-value="id" option-label="name"
                                      :error="'scores.'.$criterion['id']" placeholder="نمره (۱ تا ۵)" />
                        </div>
                    @endforeach

                    <x-input label="خلاصه/بازخورد (اختیاری)" wire:model="summary" error="summary" />

                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showFormModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveEvaluation">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showDetailsModal && ($evaluation = $this->details))
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">جزئیات ارزیابی «{{ $evaluation->teacherName() }}»</h2>
                    <p class="text-sm opacity-70">
                        تاریخ {{ to_persian_digits($evaluation->dateJalali()) }} · ارزیاب {{ $evaluation->evaluatorName() }} ·
                        میانگین {{ $evaluation->overallLabel() }}
                    </p>
                    <table class="table table-sm">
                        <tbody>
                            @foreach ($evaluation->items as $item)
                                <tr wire:key="item-{{ $item->id }}">
                                    <td>{{ $item->criterionLabel() }}</td>
                                    <td class="text-left">
                                        {{ to_persian_digits($item->score) }} — {{ \App\Enums\EvaluationCriterion::scoreLabel($item->score) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($evaluation->summary)
                        <p class="text-sm border-t border-base-200 pt-2 whitespace-pre-line">{{ $evaluation->summary }}</p>
                    @endif
                    <div class="flex justify-end">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showDetailsModal', false)">بستن</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-sm">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">حذف ارزیابی؟</h2>
                    <p class="text-sm opacity-70">ارزیابی «{{ $deletingLabel }}» و همهٔ نمره‌های معیارهایش حذف می‌شود.</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showDeleteModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-error" wire:click="deleteEvaluation">حذف کن</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
