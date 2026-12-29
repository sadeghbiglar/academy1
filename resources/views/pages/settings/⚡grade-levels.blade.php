<?php

use App\Enums\Section;
use App\Models\GradeLevel;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * مدیریت پایه‌ها و مقاطع تحصیلی (شماره 94).
 *
 * فقط مدیر: نام، کد یکتا، ترتیب نمایش و فعال/غیرفعال. پایه‌ای که به درس یا
 * دوره وصل است حذف نمی‌شود تا اتصال‌ها بی‌صدا null نشوند.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;

    public string $title = 'پایه‌ها و مقاطع تحصیلی';

    public string $name = '';

    public string $code = '';

    public string $sortOrder = '0';

    public bool $isActive = true;

    public ?int $editingId = null;

    public string $formMessage = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);
    }

    #[Computed]
    public function levels()
    {
        return GradeLevel::query()->ordered()->get();
    }

    public function edit(int $id): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        $level = GradeLevel::findOrFail($id);
        $this->editingId = $level->id;
        $this->name = $level->name;
        $this->code = $level->code;
        $this->sortOrder = (string) $level->sort_order;
        $this->isActive = (bool) $level->is_active;
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->reset(['name', 'code', 'editingId', 'formMessage']);
        $this->sortOrder = '0';
        $this->isActive = true;
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        $this->name = trim($this->name);
        $this->code = trim($this->code);
        $editingId = $this->editingId;

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('grade_levels', 'name')->ignore($editingId)],
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('grade_levels', 'code')->ignore($editingId)],
            'sortOrder' => ['required', 'integer', 'min:0', 'max:999'],
        ], [], [
            'name' => 'نام پایه',
            'code' => 'کد',
            'sortOrder' => 'ترتیب نمایش',
        ]);

        $data = [
            'name' => $this->name,
            'code' => $this->code,
            'sort_order' => (int) $this->sortOrder,
            'is_active' => $this->isActive,
        ];

        if ($editingId) {
            GradeLevel::findOrFail($editingId)->update($data);
            $this->success('ویرایش شد', 'پایه به‌روزرسانی شد.');
        } else {
            GradeLevel::create($data);
            $this->success('ثبت شد', 'پایهٔ تازه اضافه شد.');
        }

        $this->resetForm();
        unset($this->levels);
    }

    public function toggleActive(int $id): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        $level = GradeLevel::findOrFail($id);
        $level->update(['is_active' => ! $level->is_active]);
        unset($this->levels);

        $this->success('ذخیره شد', $level->is_active ? 'پایه فعال شد.' : 'پایه غیرفعال شد.');
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        $level = GradeLevel::findOrFail($id);

        if ($level->subjects()->exists() || $level->courses()->exists()) {
            $this->formMessage = 'حذف نشد: این پایه به درس یا دوره وصل است؛ به‌جای حذف، غیرفعالش کنید.';
            $this->warning('حذف نشد', $this->formMessage);

            return;
        }

        $this->formMessage = '';

        $level->delete();
        unset($this->levels);

        if ($this->editingId === $id) {
            $this->resetForm();
        }

        $this->success('حذف شد', 'پایه حذف شد.');
    }
}
?>

<div class="space-y-4">
    @if ($formMessage)
        <div class="alert alert-warning text-sm">{{ $formMessage }}</div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="{{ route('settings.index') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به تنظیمات</a>
            <h1 class="text-2xl font-bold mt-1">{{ $this->title }}</h1>
        </div>
        <div class="badge badge-outline">{{ to_persian_digits($this->levels->count()) }} پایه</div>
    </div>

    <div class="card bg-base-100 shadow-sm">
        <div class="card-body space-y-3">
            <h2 class="card-title text-base">{{ $editingId ? 'ویرایش پایه' : 'پایهٔ جدید' }}</h2>
            <div class="grid gap-3 md:grid-cols-4">
                <x-input label="نام پایه" wire:model="name" error="name" placeholder="مثلاً دهم" />
                <x-input label="کد یکتا" dir="ltr" wire:model="code" error="code" placeholder="10" />
                <x-input label="ترتیب نمایش" dir="ltr" wire:model="sortOrder" error="sortOrder" />
                <label class="flex items-center gap-2 cursor-pointer self-end pb-2">
                    <input type="checkbox" wire:model="isActive" class="checkbox checkbox-sm" />
                    <span class="text-sm">فعال</span>
                </label>
            </div>
            <div class="flex justify-end gap-2">
                @if ($editingId)
                    <button type="button" class="btn btn-sm btn-ghost" wire:click="cancelEdit">انصراف</button>
                @endif
                <button type="button" class="btn btn-sm btn-primary" wire:click="save">
                    {{ $editingId ? 'ذخیرهٔ ویرایش' : 'افزودن پایه' }}
                </button>
            </div>
        </div>
    </div>

    <div class="bg-base-100 rounded-box shadow overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th class="w-10">#</th>
                    <th>نام</th>
                    <th>کد</th>
                    <th>ترتیب</th>
                    <th>وضعیت</th>
                    <th class="w-48">عملیات</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->levels as $level)
                    <tr wire:key="grade-level-{{ $level->id }}">
                        <td>{{ to_persian_digits($loop->iteration) }}</td>
                        <td class="font-bold">{{ $level->name }}</td>
                        <td dir="ltr">{{ $level->code }}</td>
                        <td>{{ to_persian_digits($level->sort_order) }}</td>
                        <td>
                            <span class="badge badge-sm {{ $level->is_active ? 'badge-success' : 'badge-ghost' }}">
                                {{ $level->is_active ? 'فعال' : 'غیرفعال' }}
                            </span>
                        </td>
                        <td>
                            <div class="flex flex-wrap gap-1">
                                <button type="button" class="btn btn-xs btn-outline" wire:click="edit({{ $level->id }})">ویرایش</button>
                                <button type="button" class="btn btn-xs btn-outline" wire:click="toggleActive({{ $level->id }})">
                                    {{ $level->is_active ? 'غیرفعال‌سازی' : 'فعال‌سازی' }}
                                </button>
                                <button type="button" class="btn btn-xs btn-error btn-outline" wire:click="delete({{ $level->id }})">حذف</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center opacity-60 py-6">هنوز پایه‌ای ثبت نشده است.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
