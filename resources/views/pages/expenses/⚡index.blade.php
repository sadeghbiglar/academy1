<?php

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * صفحهٔ مدیریت هزینه‌ها (شماره 81).
 *
 * تا قبل از این صفحه، هزینه‌ها فقط با tinker/seeder وارد می‌شدند در حالی که
 * صورت سود و زیان به آن‌ها وابسته است. تاریخ اخراج (spent_at) شمسی از کاربر
 * گرفته و پیش از ذخیره میلادی می‌شود؛ اعتبارسنجی با قواعد خود Expense انجام
 * می‌شود تا قانونی دوباره نوشته نشود.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithPagination;

    public string $title = 'هزینه‌ها';

    public string $search = '';

    public string $categoryFilter = '';

    public string $from = '';

    public string $to = '';

    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $expense_title = '';

    public string $category = '';

    public string $amount = '';

    public string $spent_at = '';

    public string $notes = '';

    public bool $showDeleteModal = false;

    public ?int $deletingId = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function categoryOptions(): array
    {
        return ExpenseCategory::options();
    }

    #[Computed]
    public function expenses()
    {
        $from = $this->from !== '' ? miladi_date($this->from) : null;
        $to = $this->to !== '' ? miladi_date($this->to) : null;

        return Expense::query()
            ->with('user')
            ->when($this->categoryFilter !== '', fn ($query) => $query->where('category', $this->categoryFilter))
            ->when($from !== null, fn ($query) => $query->whereDate('spent_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('spent_at', '<=', $to))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('title', 'like', '%'.trim($this->search).'%')
                ->orWhere('notes', 'like', '%'.trim($this->search).'%')))
            ->orderByDesc('spent_at')
            ->orderByDesc('id')
            ->paginate(15);
    }

    #[Computed]
    public function totalAmount(): int
    {
        return (int) Expense::query()
            ->when($this->categoryFilter !== '', fn ($query) => $query->where('category', $this->categoryFilter))
            ->when($this->from !== '' && miladi_date($this->from), fn ($query) => $query->whereDate('spent_at', '>=', miladi_date($this->from)))
            ->when($this->to !== '' && miladi_date($this->to), fn ($query) => $query->whereDate('spent_at', '<=', miladi_date($this->to)))
            ->sum('amount');
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->editingId = null;
        $this->spent_at = to_persian_digits(jalali_date(now(), 'Y/m/d'));
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        $expense = Expense::findOrFail($id);

        $this->resetForm();
        $this->editingId = $expense->id;
        $this->expense_title = $expense->title;
        $this->category = $expense->category?->value ?? '';
        $this->amount = (string) $expense->amount;
        $this->spent_at = to_persian_digits(jalali_date($expense->spent_at, 'Y/m/d'));
        $this->notes = (string) $expense->notes;
        $this->showFormModal = true;
    }

    public function saveExpense(): void
    {
        $data = $this->validate([
            'expense_title' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:'.implode(',', array_column(ExpenseCategory::options(), 'id'))],
            'amount' => ['required'],
            'spent_at' => ['required', new \App\Rules\ValidJalaliDate],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'expense_title.required' => 'عنوان هزینه را بنویسید.',
            'category.required' => 'دستهٔ هزینه را انتخاب کنید.',
            'amount.required' => 'مبلغ هزینه را وارد کنید.',
            'spent_at.required' => 'تاریخ خرج را وارد کنید.',
        ]);

        $amount = parse_integer($data['amount']);

        if ($amount === null || $amount <= 0) {
            $this->addError('amount', 'مبلغ هزینه باید عددی بیشتر از صفر باشد.');

            return;
        }

        $spentAt = miladi_date(normalize_jalali_input($this->spent_at));

        if ($spentAt === null) {
            $this->addError('spent_at', 'تاریخ خرج باید شمسی معتبر باشد؛ مثل ۱۴۰۵/۰۷/۰۱.');

            return;
        }

        try {
            if ($this->editingId === null) {
                Expense::record(
                    ExpenseCategory::from($this->category),
                    trim($this->expense_title),
                    $amount,
                    $spentAt,
                    auth()->user(),
                    $this->notes !== '' ? trim($this->notes) : null,
                );
            } else {
                Expense::findOrFail($this->editingId)->update([
                    'title' => trim($this->expense_title),
                    'category' => $this->category,
                    'amount' => $amount,
                    'spent_at' => $spentAt,
                    'notes' => $this->notes !== '' ? trim($this->notes) : null,
                ]);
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
        unset($this->expenses, $this->totalAmount);

        $this->success('ذخیره شد', 'هزینه ثبت شد.');
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
        $this->showDeleteModal = true;
    }

    public function deleteExpense(): void
    {
        if ($this->deletingId === null) {
            return;
        }

        $expense = Expense::findOrFail($this->deletingId);
        $expense->delete();

        $this->showDeleteModal = false;
        $this->deletingId = null;
        unset($this->expenses, $this->totalAmount);

        $this->warning('حذف شد', 'هزینه پاک شد؛ گزارش سود و زیان از این به بعد بدون آن است.');
    }

    private function resetForm(): void
    {
        $this->expense_title = '';
        $this->category = '';
        $this->amount = '';
        $this->spent_at = '';
        $this->notes = '';
        $this->resetValidation();
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-2xl font-bold">هزینه‌ها</h1>
        <div class="flex gap-2">
            <a href="{{ route('discounts.index') }}" class="btn btn-sm btn-ghost">تخفیف‌ها</a>
            <button type="button" class="btn btn-sm btn-primary" wire:click="openCreate">هزینهٔ تازه</button>
        </div>
    </div>

    <div class="stats stats-vertical sm:stats-horizontal shadow w-full">
        <div class="stat">
            <div class="stat-title">جمع هزینهٔ فیلترها</div>
            <div class="stat-value text-lg text-error">{{ to_persian_digits(number_format($this->totalAmount)) }}</div>
            <div class="stat-desc">تومان</div>
        </div>
        <div class="stat">
            <div class="stat-title">تعداد</div>
            <div class="stat-value text-lg">{{ to_persian_digits($this->expenses->total()) }}</div>
            <div class="stat-desc">هزینه</div>
        </div>
    </div>

    <div class="flex flex-wrap gap-2 items-end">
        <x-input label="جست‌وجو" placeholder="عنوان یا توضیح" wire:model.live.debounce.300ms="search" class="w-52" />
        <x-select label="دسته" wire:model.live="categoryFilter" :options="$this->categoryOptions"
            option-value="id" option-label="name" placeholder="همه" class="w-48" />
        <x-input label="از تاریخ (شمسی)" placeholder="۱۴۰۵/۰۱/۰۱" wire:model.live.debounce.300ms="from" class="w-40" />
        <x-input label="تا تاریخ (شمسی)" placeholder="۱۴۰۵/۱۲/۲۹" wire:model.live.debounce.300ms="to" class="w-40" />
    </div>

    <div class="card bg-base-100 shadow">
        <div class="card-body p-0">
            <div class="overflow-x-auto">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>عنوان</th>
                            <th>دسته</th>
                            <th>مبلغ (تومان)</th>
                            <th>تاریخ خرج</th>
                            <th>ثبت‌کننده</th>
                            <th class="text-left">اقدام</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->expenses as $index => $expense)
                            <tr>
                                <td>{{ to_persian_digits($this->expenses->firstItem() + $index) }}</td>
                                <td>
                                    {{ $expense->title }}
                                    @if ($expense->notes)
                                        <div class="text-xs opacity-60">{{ $expense->notes }}</div>
                                    @endif
                                </td>
                                <td><span class="badge badge-sm {{ $expense->category?->color() }}">{{ $expense->categoryLabel() }}</span></td>
                                <td>{{ to_persian_digits(number_format($expense->amount)) }}</td>
                                <td>{{ to_persian_digits($expense->spentAtJalali()) }}</td>
                                <td>{{ $expense->user?->full_name ?? '—' }}</td>
                                <td class="text-left">
                                    <button type="button" class="btn btn-xs btn-ghost" wire:click="openEdit({{ $expense->id }})">ویرایش</button>
                                    <button type="button" class="btn btn-xs btn-outline btn-error" wire:click="confirmDelete({{ $expense->id }})">حذف</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center opacity-60 py-8">هزینه‌ای با این فیلترها ثبت نشده است.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-3 border-t border-base-200">
                {{ $this->expenses->links() }}
            </div>
        </div>
    </div>

    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:keydown.escape="showFormModal = false">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">{{ $editingId === null ? 'هزینهٔ تازه' : 'ویرایش هزینه' }}</h2>

                    <x-input label="عنوان" wire:model="expense_title" error="expense_title" />
                    <x-select label="دسته" wire:model="category" :options="$this->categoryOptions"
                        option-value="id" option-label="name" error="category" />
                    <x-input label="مبلغ (تومان)" dir="ltr" wire:model="amount" error="amount" />
                    <x-input label="تاریخ خرج (شمسی)" placeholder="۱۴۰۵/۰۷/۰۱" dir="ltr" wire:model="spent_at" error="spent_at" />
                    <x-input label="توضیح (اختیاری)" wire:model="notes" error="notes" />

                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showFormModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveExpense">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-sm">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">حذف هزینه؟</h2>
                    <p class="text-sm opacity-70">این هزینه از گزارش سود و زیان هم کم می‌شود و برگشت‌پذیر نیست.</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showDeleteModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-error" wire:click="deleteExpense">حذف کن</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
