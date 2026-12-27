<?php

use App\Enums\DiscountType;
use App\Models\Course;
use App\Models\Discount;
use App\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * صفحهٔ مدیریت تخفیف‌ها (شماره 81).
 *
 * تخفیف «قاعده» است نه تخفیف اعمال‌شده؛ فاکتورهای قدیمی مبلغ تخفیف خودشان را
 * نگه می‌دارند. قواعد مقدار/درصد/بازه در Discount::booted() است و این‌جا فقط
 * ورودی شمسی به میلادی تبدیل و خطای مدل به فرم برگردانده می‌شود.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithPagination;

    public string $title = 'تخفیف‌ها';

    public string $search = '';

    public string $statusFilter = '';

    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $discount_title = '';

    public string $type = '';

    public string $value = '';

    public string $starts_at = '';

    public string $expires_at = '';

    public string $course_id = '';

    public string $student_id = '';

    public string $reason = '';

    public bool $showDeleteModal = false;

    public ?int $deletingId = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function typeOptions(): array
    {
        return DiscountType::options();
    }

    #[Computed]
    public function statusOptions(): array
    {
        return [
            ['id' => 'active', 'name' => 'در حال اعتبار'],
            ['id' => 'scheduled', 'name' => 'هنوز شروع نشده'],
            ['id' => 'expired', 'name' => 'منقضی'],
        ];
    }

    #[Computed]
    public function courseOptions(): array
    {
        return Course::query()->orderBy('title')->get()
            ->map(fn (Course $course) => ['id' => $course->id, 'name' => $course->title])
            ->all();
    }

    #[Computed]
    public function studentOptions(): array
    {
        return Student::query()->orderBy('id')->limit(200)->get()
            ->map(fn (Student $student) => ['id' => $student->id, 'name' => $student->full_name.' — #'.to_persian_digits($student->id)])
            ->all();
    }

    #[Computed]
    public function discounts()
    {
        $today = today()->toDateString();

        return Discount::query()
            ->with(['course', 'student'])
            ->when($this->statusFilter === 'active', fn ($query) => $query->active($today))
            ->when($this->statusFilter === 'scheduled', fn ($query) => $query->whereDate('starts_at', '>', $today))
            ->when($this->statusFilter === 'expired', fn ($query) => $query->whereDate('expires_at', '<', $today))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('title', 'like', '%'.trim($this->search).'%')
                ->orWhere('reason', 'like', '%'.trim($this->search).'%')))
            ->orderByDesc('id')
            ->paginate(15);
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->editingId = null;
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        $discount = Discount::findOrFail($id);

        $this->resetForm();
        $this->editingId = $discount->id;
        $this->discount_title = $discount->title;
        $this->type = $discount->type?->value ?? '';
        $this->value = (string) $discount->value;
        $this->starts_at = $discount->starts_at ? to_persian_digits(jalali_date($discount->starts_at, 'Y/m/d')) : '';
        $this->expires_at = $discount->expires_at ? to_persian_digits(jalali_date($discount->expires_at, 'Y/m/d')) : '';
        $this->course_id = (string) ($discount->course_id ?? '');
        $this->student_id = (string) ($discount->student_id ?? '');
        $this->reason = (string) $discount->reason;
        $this->showFormModal = true;
    }

    public function saveDiscount(): void
    {
        $data = $this->validate([
            'discount_title' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:'.implode(',', array_column(DiscountType::options(), 'id'))],
            'value' => ['required'],
            'starts_at' => ['nullable', 'string', new \App\Rules\ValidJalaliDate],
            'expires_at' => ['nullable', 'string', new \App\Rules\ValidJalaliDate],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'discount_title.required' => 'عنوان تخفیف را بنویسید.',
            'type.required' => 'نوع تخفیف را انتخاب کنید.',
            'value.required' => 'مقدار تخفیف را وارد کنید.',
        ]);

        $value = parse_integer($data['value']);

        if ($value === null || $value <= 0) {
            $this->addError('value', 'مقدار تخفیف باید عددی بیشتر از صفر باشد.');

            return;
        }

        $startsAt = $this->starts_at !== '' ? miladi_date(normalize_jalali_input($this->starts_at)) : null;
        $expiresAt = $this->expires_at !== '' ? miladi_date(normalize_jalali_input($this->expires_at)) : null;

        if (($this->starts_at !== '' && $startsAt === null) || ($this->expires_at !== '' && $expiresAt === null)) {
            $this->addError('expires_at', 'تاریخ‌ها باید شمسی معتبر باشند.');

            return;
        }

        $attributes = [
            'title' => trim($this->discount_title),
            'type' => $this->type,
            'value' => $value,
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
            'course_id' => $this->course_id !== '' ? (int) $this->course_id : null,
            'student_id' => $this->student_id !== '' ? (int) $this->student_id : null,
            'reason' => $this->reason !== '' ? trim($this->reason) : null,
        ];

        try {
            if ($this->editingId === null) {
                Discount::create($attributes);
            } else {
                Discount::findOrFail($this->editingId)->update($attributes);
            }
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->showFormModal = false;
        unset($this->discounts);

        $this->success('ذخیره شد', 'قاعدهٔ تخفیف ثبت شد.');
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
        $this->showDeleteModal = true;
    }

    public function deleteDiscount(): void
    {
        if ($this->deletingId === null) {
            return;
        }

        Discount::findOrFail($this->deletingId)->delete();

        $this->showDeleteModal = false;
        $this->deletingId = null;
        unset($this->discounts);

        $this->warning('حذف شد', 'قاعدهٔ تخفیف پاک شد؛ فاکتورهای قبلی تخفیف خودشان را نگه می‌دارند.');
    }

    private function resetForm(): void
    {
        $this->discount_title = '';
        $this->type = '';
        $this->value = '';
        $this->starts_at = '';
        $this->expires_at = '';
        $this->course_id = '';
        $this->student_id = '';
        $this->reason = '';
        $this->resetValidation();
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-2xl font-bold">تخفیف‌ها</h1>
        <div class="flex gap-2">
            <a href="{{ route('expenses.index') }}" class="btn btn-sm btn-ghost">هزینه‌ها</a>
            <button type="button" class="btn btn-sm btn-primary" wire:click="openCreate">تخفیف تازه</button>
        </div>
    </div>

    <div class="flex flex-wrap gap-2 items-end">
        <x-input label="جست‌وجو" placeholder="عنوان یا دلیل" wire:model.live.debounce.300ms="search" class="w-56" />
        <x-select label="وضعیت" wire:model.live="statusFilter" :options="$this->statusOptions"
            option-value="id" option-label="name" placeholder="همه" class="w-48" />
    </div>

    <div class="card bg-base-100 shadow">
        <div class="card-body p-0">
            <div class="overflow-x-auto">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>عنوان</th>
                            <th>نوع</th>
                            <th>مقدار</th>
                            <th>دامنه</th>
                            <th>بازهٔ اعتبار</th>
                            <th>وضعیت</th>
                            <th class="text-left">اقدام</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->discounts as $index => $discount)
                            <tr>
                                <td>{{ to_persian_digits($this->discounts->firstItem() + $index) }}</td>
                                <td>
                                    {{ $discount->title }}
                                    @if ($discount->reason)
                                        <div class="text-xs opacity-60">{{ $discount->reason }}</div>
                                    @endif
                                </td>
                                <td>{{ $discount->type?->label() ?? '—' }}</td>
                                <td>{{ $discount->valueLabel() }}</td>
                                <td>
                                    {{ $discount->scopeLabel() }}
                                    @if ($discount->course)
                                        <div class="text-xs opacity-60">{{ $discount->course->title }}</div>
                                    @endif
                                    @if ($discount->student)
                                        <div class="text-xs opacity-60">{{ $discount->student->full_name }}</div>
                                    @endif
                                </td>
                                <td class="text-xs">
                                    {{ $discount->starts_at ? to_persian_digits(jalali_date($discount->starts_at)) : '—' }}
                                    تا
                                    {{ $discount->expires_at ? to_persian_digits(jalali_date($discount->expires_at)) : '—' }}
                                </td>
                                <td>
                                    @if ($discount->isScheduled())
                                        <span class="badge badge-sm badge-info">هنوز شروع نشده</span>
                                    @elseif ($discount->isActive())
                                        <span class="badge badge-sm badge-success">فعال</span>
                                    @else
                                        <span class="badge badge-sm badge-ghost">منقضی</span>
                                    @endif
                                </td>
                                <td class="text-left">
                                    <button type="button" class="btn btn-xs btn-ghost" wire:click="openEdit({{ $discount->id }})">ویرایش</button>
                                    <button type="button" class="btn btn-xs btn-outline btn-error" wire:click="confirmDelete({{ $discount->id }})">حذف</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center opacity-60 py-8">تخفیفی با این فیلترها ثبت نشده است.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-3 border-t border-base-200">
                {{ $this->discounts->links() }}
            </div>
        </div>
    </div>

    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">{{ $editingId === null ? 'تخفیف تازه' : 'ویرایش تخفیف' }}</h2>

                    <x-input label="عنوان" wire:model="discount_title" error="discount_title" />
                    <x-select label="نوع" wire:model="type" :options="$this->typeOptions"
                        option-value="id" option-label="name" error="type" />
                    <x-input label="مقدار (درصد یا تومان)" dir="ltr" wire:model="value" error="value" />
                    <x-input label="شروع اعتبار (شمسی، اختیاری)" placeholder="۱۴۰۵/۰۷/۰۱" dir="ltr" wire:model="starts_at" error="starts_at" />
                    <x-input label="انقضای اعتبار (شمسی، اختیاری)" placeholder="۱۴۰۵/۰۹/۳۰" dir="ltr" wire:model="expires_at" error="expires_at" />
                    <x-select label="دوره (اختیاری)" wire:model="course_id" :options="$this->courseOptions"
                        option-value="id" option-label="name" placeholder="همهٔ دوره‌ها" error="course_id" />
                    <x-select label="دانش‌آموز (اختیاری)" wire:model="student_id" :options="$this->studentOptions"
                        option-value="id" option-label="name" placeholder="همهٔ دانش‌آموزان" error="student_id" />
                    <x-input label="دلیل (اختیاری)" wire:model="reason" error="reason" />

                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showFormModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveDiscount">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-sm">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">حذف قاعدهٔ تخفیف؟</h2>
                    <p class="text-sm opacity-70">فاکتورهای قبلی تخفیف اعمال‌شدهٔ خودشان را نگه می‌دارند.</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showDeleteModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-error" wire:click="deleteDiscount">حذف کن</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
