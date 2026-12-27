<?php

use App\Enums\Role;
use App\Models\Student;
use App\Models\User;
use App\Support\TempPassword;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * مدیریت حساب‌های کاربری و نقش‌ها (#84) و صدور رمز موقت (#77).
 *
 * جای دموی maryUI («Mary»، «Giovanna»…) نشست. فقط مدیر به این مسیر می‌رسد
 * (role:admin)، ولی عملیات حساس هم canSee(Section::Users) را چک می‌کند تا
 * فراخوانی مستقیم Livewire هم در امان بماند.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = '';

    // ── فرم ایجاد/ویرایش ────────────────────────────────────

    public bool $showFormModal = false;

    public ?int $editingUserId = null;

    public string $name = '';

    public string $first_name = '';

    public string $last_name = '';

    public string $email = '';

    public string $mobile = '';

    public string $role = Role::Reception->value;

    public ?int $student_id = null;

    public bool $is_active = true;

    /** خالی یعنی صدور رمز موقت (شماره 77). */
    public string $password = '';

    // ── نمایش یک‌بارهٔ رمز موقت ─────────────────────────────

    public bool $showIssuedModal = false;

    public string $issuedEmail = '';

    public string $issuedPassword = '';

    public bool $issuedWasTemporary = false;

    // ── حذف ────────────────────────────────────────────────

    public bool $showDeleteModal = false;

    public ?int $deletingUserId = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'roleFilter', 'statusFilter']);
        $this->resetPage();
    }

    #[Computed]
    public function roleOptions(): array
    {
        $actor = auth()->user();

        // نقش‌های مدیریتی (ادمین/سوپر ادمین) فقط در دسترس سوپر ادمین است؛
        // مدیر عادی نباید حتی گزینه‌اش را در فهرست ببیند
        return collect(Role::cases())
            ->filter(fn (Role $role) => $actor?->isSuperAdmin() || ! $role->isPrivileged())
            ->map(fn (Role $role) => ['id' => $role->value, 'name' => $role->label()])
            ->values()
            ->all();
    }

    /** پرونده‌های دانش‌آموزی برای اتصال حسابِ نقش «دانش‌آموز». */
    #[Computed]
    public function studentOptions(): array
    {
        return Student::query()
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->map(fn (Student $student) => [
                'id' => $student->id,
                'name' => $student->full_name.' — #'.to_persian_digits($student->id),
            ])
            ->all();
    }

    public function openCreate(): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Users), 403);

        $this->resetForm();
        $this->resetValidation();
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Users), 403);

        $user = User::findOrFail($id);

        if ($user->id !== auth()->id()
            && $user->role?->isPrivileged()
            && ! auth()->user()->isSuperAdmin()) {
            $this->warning('ویرایش حساب مدیر فقط با سوپر ادمین ممکن است.', position: 'toast-bottom');

            return;
        }

        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->first_name = $user->first_name ?? '';
        $this->last_name = $user->last_name ?? '';
        $this->email = $user->email;
        $this->mobile = $user->mobile ?? '';
        $this->role = $user->role?->value ?? Role::Reception->value;
        $this->student_id = $user->student_id;
        $this->is_active = (bool) $user->is_active;
        $this->password = '';

        $this->resetValidation();
        $this->showFormModal = true;
    }

    public function saveUser(): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Users), 403);

        $this->mobile = to_english_digits(trim($this->mobile));
        $this->email = trim($this->email);

        $data = $this->validate($this->rules());

        if ($data['role'] !== Role::Student->value) {
            $data['student_id'] = null;
        }

        $actor = auth()->user();
        $chosenRole = Role::tryFrom($data['role']);

        // ساخت حساب مدیریتی فقط در اختیار سوپر ادمین است
        if ($this->editingUserId === null && $chosenRole?->isPrivileged() && ! $actor->isSuperAdmin()) {
            $this->addError('role', 'ساخت حساب مدیر فقط با سوپر ادمین ممکن است.');

            return;
        }

        if ($this->editingUserId !== null) {
            $user = User::findOrFail($this->editingUserId);

            // مدیر عادی نمی‌تواند حساب مدیریتی دیگری را ویرایش یا نقشی را به
            // مدیریتی ارتقا دهد؛ ویرایش حساب خودش آزاد است
            if ($user->id !== $actor->id
                && $user->role?->isPrivileged()
                && ! $actor->isSuperAdmin()) {
                $this->addError('role', 'ویرایش حساب مدیر فقط با سوپر ادمین ممکن است.');

                return;
            }

            if ($user->id !== $actor->id
                && $chosenRole?->isPrivileged()
                && $chosenRole !== $user->role
                && ! $actor->isSuperAdmin()) {
                $this->addError('role', 'ارتقا به نقش مدیریتی فقط با سوپر ادمین ممکن است.');

                return;
            }

            $leavesPrivileged = $user->role?->isPrivileged()
                && (! $chosenRole?->isPrivileged() || ! $data['is_active']);

            // آخرین حساب مدیر نباید غیرفعال یا غیرمدیر شود؛ سامانه بی‌مدیر می‌ماند
            if ($leavesPrivileged
                && User::query()->whereIn('role', [Role::Admin->value, Role::SuperAdmin->value])->count() <= 1) {
                $this->addError('role', 'نمی‌توان آخرین حساب مدیر را غیرفعال یا تغییر نقش داد.');

                return;
            }

            // آخرین سوپر ادمین هم نباید بی‌سوپر ادمین بماند
            if ($user->role === Role::SuperAdmin
                && $chosenRole !== Role::SuperAdmin
                && User::query()->where('role', Role::SuperAdmin->value)->count() <= 1) {
                $this->addError('role', 'آخرین سوپر ادمین را نمی‌توان تغییر نقش داد.');

                return;
            }

            $data = collect($data)->except('password')->all();

            if ($this->password !== '') {
                $data['password'] = $this->password;
            }

            $user->update($data);

            $this->showFormModal = false;
            $this->resetForm();
            $this->success('اطلاعات کاربر به‌روزرسانی شد.', position: 'toast-bottom');

            return;
        }

        [$user, $plain, $temporary] = TempPassword::createUser($data);

        $this->showFormModal = false;
        $this->resetForm();

        // رمز موقت فقط همین‌جا یک بار دیده می‌شود و برای همیشه از حافظه می‌رود
        // رمز کاربری که خودش تعیین کرده هرگز وارد پراپرتی عمومی و snapshot
        // Livewire نمی‌شود؛ فقط رمز موقت یک بار به مدیر نشان داده می‌شود
        $this->issuedEmail = $temporary ? $user->email : '';
        $this->issuedPassword = $temporary ? $plain : '';
        $this->issuedWasTemporary = $temporary;
        $this->showIssuedModal = $temporary;

        $this->success(
            $temporary ? 'کاربر ساخته شد و رمز موقت صادر گردید.' : 'کاربر ساخته شد.',
            position: 'toast-bottom',
        );
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(): array
    {
        $ignore = $this->editingUserId;
        $roles = implode(',', array_column(Role::cases(), 'value'));

        return [
            'name' => ['required', 'string', 'max:120'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($ignore)],
            'mobile' => ['nullable', 'regex:/^09\d{9}$/'],
            'role' => ['required', 'in:'.$roles],
            'student_id' => ['nullable', 'integer', 'exists:students,id', 'required_if:role,'.Role::Student->value],
            'is_active' => ['boolean'],
            'password' => ['nullable', 'string', new \App\Rules\StrongPassword],
        ];
    }

    private function resetForm(): void
    {
        $this->reset([
            'name', 'first_name', 'last_name', 'email', 'mobile', 'password', 'student_id',
        ]);

        $this->editingUserId = null;
        $this->role = Role::Reception->value;
        $this->is_active = true;
    }

    public function issueTempPassword(int $id): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Users), 403);

        $user = User::findOrFail($id);

        if ($user->role?->isPrivileged() && ! auth()->user()->isSuperAdmin()) {
            $this->warning('صدور رمز موقت برای حساب مدیر فقط با سوپر ادمین ممکن است.', position: 'toast-bottom');

            return;
        }

        if ($user->is_admin && $user->id === auth()->id()) {
            $this->warning('نمی‌توانید رمز موقتِ حساب خودتان را صادر کنید.', position: 'toast-bottom');

            return;
        }

        $plain = TempPassword::reset($user);

        $this->issuedEmail = $user->email;
        $this->issuedPassword = $plain;
        $this->issuedWasTemporary = true;
        $this->showIssuedModal = true;
    }

    public function toggleActive(int $id): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Users), 403);

        $user = User::findOrFail($id);

        if ($user->role?->isPrivileged() && ! auth()->user()->isSuperAdmin()) {
            $this->warning('تغییر وضعیت حساب مدیر فقط با سوپر ادمین ممکن است.', position: 'toast-bottom');

            return;
        }

        if ($user->role === Role::SuperAdmin && $user->is_active
            && User::query()->where('role', Role::SuperAdmin->value)->count() <= 1) {
            $this->warning('آخرین سوپر ادمین را نمی‌توان غیرفعال کرد.', position: 'toast-bottom');

            return;
        }

        if ($user->is_admin && $user->id === auth()->id()) {
            $this->warning('نمی‌توانید حساب فعالِ خودتان را غیرفعال کنید.', position: 'toast-bottom');

            return;
        }

        $user->update(['is_active' => ! $user->is_active]);

        $this->success(
            $user->is_active ? 'حساب فعال شد.' : 'حساب غیرفعال شد.',
            position: 'toast-bottom',
        );
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Users), 403);

        $deleting = User::findOrFail($id);

        if ($deleting->id !== auth()->id()
            && $deleting->role?->isPrivileged()
            && ! auth()->user()->isSuperAdmin()) {
            $this->warning('حذف حساب مدیر فقط با سوپر ادمین ممکن است.', position: 'toast-bottom');

            return;
        }

        $this->deletingUserId = $id;
        $this->showDeleteModal = true;
    }

    #[Computed]
    public function deletingUser(): ?User
    {
        return $this->deletingUserId === null
            ? null
            : User::find($this->deletingUserId);
    }

    public function deleteUser(): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Users), 403);

        abort_if($this->deletingUserId === null, 404);

        $user = User::findOrFail($this->deletingUserId);

        if ($user->id === auth()->id()) {
            $this->addError('deletingUserId', 'نمی‌توانید حساب خودتان را حذف کنید.');

            return;
        }

        if ($user->role?->isPrivileged() && ! auth()->user()->isSuperAdmin()) {
            $this->addError('deletingUserId', 'حذف حساب مدیر فقط با سوپر ادمین ممکن است.');

            return;
        }

        if ($user->role === Role::SuperAdmin
            && User::query()->where('role', Role::SuperAdmin->value)->count() <= 1) {
            $this->addError('deletingUserId', 'آخرین سوپر ادمین قابل حذف نیست.');

            return;
        }

        if ($user->role?->isPrivileged()
            && User::query()->whereIn('role', [Role::Admin->value, Role::SuperAdmin->value])->count() <= 1) {
            $this->addError('deletingUserId', 'آخرین حساب مدیر قابل حذف نیست.');

            return;
        }

        $email = $user->email;
        $user->delete();

        $this->showDeleteModal = false;
        $this->deletingUserId = null;

        $this->success("کاربر «{$email}» حذف شد.", position: 'toast-bottom');
    }

    #[Computed]
    public function users()
    {
        return User::query()
            ->when($this->search !== '', fn ($query) => $query->where(function ($query) {
                $query->where('name', 'like', '%'.$this->search.'%')
                    ->orWhere('first_name', 'like', '%'.$this->search.'%')
                    ->orWhere('last_name', 'like', '%'.$this->search.'%')
                    ->orWhere('email', 'like', '%'.$this->search.'%')
                    ->orWhere('mobile', 'like', '%'.$this->search.'%');
            }))
            ->when($this->roleFilter !== '', fn ($query) => $query->where('role', $this->roleFilter))
            ->when($this->statusFilter === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderByDesc('id')
            ->paginate(10);
    }
}; ?>

<div class="p-6 space-y-6">

    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">کاربران و نقش‌ها</h1>
            <p class="text-sm opacity-60 mt-1">
                حساب‌های کاربری سامانه، مجوزها و رمزهای موقت
            </p>
        </div>

        <x-button label="کاربر جدید" icon="o-plus" class="btn-primary" wire:click="openCreate" />
    </div>

    <div class="bg-base-100 rounded-box shadow p-4 flex flex-wrap items-end gap-3">
        <x-input label="جستجو" placeholder="نام، ایمیل یا موبایل..." icon="o-magnifying-glass"
            wire:model.live="search" class="w-60" />

        <x-select label="نقش" wire:model.live="roleFilter" :options="$this->roleOptions()"
            option-value="id" option-label="name" placeholder="همهٔ نقش‌ها" class="w-48" clearable />

        <x-select label="وضعیت" wire:model.live="statusFilter" placeholder="همه" class="w-40" clearable
            :options="[['id' => 'active', 'name' => 'فعال'], ['id' => 'inactive', 'name' => 'غیرفعال']]" />

        @if ($search || $roleFilter || $statusFilter)
            <x-button label="پاک کردن فیلتر" icon="o-x-mark" class="btn-ghost btn-sm"
                wire:click="clearFilters" />
        @endif
    </div>

    <div class="bg-base-100 rounded-box shadow overflow-x-auto">
        @if ($this->users->isEmpty())
            <div class="p-10 text-center">
                <p class="text-lg font-bold">کاربری پیدا نشد</p>
                <p class="text-sm opacity-60 mt-1">فیلترها را عوض کنید یا کاربر تازه‌ای بسازید.</p>
            </div>
        @else
            <x-table :headers="[
                ['key' => 'id', 'label' => '#'],
                ['key' => 'display_name', 'label' => 'نام'],
                ['key' => 'email', 'label' => 'ایمیل'],
                ['key' => 'mobile', 'label' => 'موبایل'],
                ['key' => 'role_label', 'label' => 'نقش'],
                ['key' => 'status', 'label' => 'وضعیت'],
                ['key' => 'password_flag', 'label' => 'رمز'],
            ]" :rows="$this->users" striped hover>
                @scope('cell_mobile', $user)
                    {{ $user->mobile ? to_persian_digits($user->mobile) : '—' }}
                @endscope

                @scope('cell_status', $user)
                    <span @class(['badge badge-sm', 'badge-success' => $user->is_active, 'badge-error' => ! $user->is_active])>
                        {{ $user->is_active ? 'فعال' : 'غیرفعال' }}
                    </span>
                @endscope

                @scope('cell_password_flag', $user)
                    @if ($user->must_change_password)
                        <span class="badge badge-warning badge-sm">رمز موقت</span>
                    @else
                        <span class="text-xs opacity-60">تعیین‌شده</span>
                    @endif
                @endscope

                @scope('actions', $user)
                    <div class="flex items-center gap-1">
                        <x-button icon="o-pencil" class="btn-sm btn-ghost" wire:click="openEdit({{ $user->id }})"
                            aria-label="ویرایش" />
                        <x-button icon="o-key" class="btn-sm btn-ghost" wire:click="issueTempPassword({{ $user->id }})"
                            wire:confirm="صدور رمز موقت، رمز فعلی «{{ $user->display_name }}» را باطل می‌کند. ادامه؟"
                            aria-label="صدور رمز موقت" />
                        <x-button icon="{{ $user->is_active ? 'o-no-symbol' : 'o-check-circle' }}"
                            class="btn-sm btn-ghost" wire:click="toggleActive({{ $user->id }})"
                            aria-label="{{ $user->is_active ? 'غیرفعال‌سازی' : 'فعال‌سازی' }}" />
                        <x-button icon="o-trash" class="btn-sm btn-ghost text-error"
                            wire:click="confirmDelete({{ $user->id }})" aria-label="حذف" />
                    </div>
                @endscope
            </x-table>

            <div class="mt-4 px-4">
                {{ $this->users->links() }}
            </div>
        @endif
    </div>

    {{-- ── فرم ایجاد/ویرایش ─────────────────────────────────── --}}
    <x-modal wire:model="showFormModal" title="{{ $editingUserId ? 'ویرایش کاربر' : 'ایجاد کاربر جدید' }}" separator>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-input label="نام نمایشی" wire:model="name" error="name" placeholder="مثلاً علی رضایی" />
            <x-input label="نام" wire:model="first_name" error="first_name" />
            <x-input label="نام خانوادگی" wire:model="last_name" error="last_name" />
            <x-input label="ایمیل" wire:model="email" error="email" placeholder="user@academy.ir" />
            <x-input label="موبایل" wire:model="mobile" error="mobile" placeholder="۰۹۱۲۳۴۵۶۷۸۹" />
            <x-select label="نقش" wire:model="role" :options="$this->roleOptions()"
                option-value="id" option-label="name" error="role" />

            @if ($role === Role::Student->value)
                <x-select label="پروندهٔ دانش‌آموز" wire:model="student_id"
                    :options="$this->studentOptions()" option-value="id" option-label="name"
                    error="student_id" placeholder="یک پرونده انتخاب کنید" />
            @endif
            <x-checkbox label="حساب فعال" wire:model="is_active" />
        </div>

        @if ($editingUserId === null)
            <div class="mt-4 p-3 rounded-box bg-base-200 text-sm">
                <p class="font-bold mb-1">رمز عبور</p>
                <x-input label="رمز دلخواه (اختیاری)" type="password" wire:model="password"
                    error="password" placeholder="حداقل ۸ کاراکتر؛ اگر خالی بماند رمز موقت صادر می‌شود" />
                <p class="text-xs opacity-70 mt-2">
                    اگر رمز را خالی بگذارید، رمز موقت ۱۰ کاراکتری ساخته می‌شود و فقط یک بار
                    در اختیار شما قرار می‌گیرد؛ کاربر پیش از دسترسی به سامانه باید آن را عوض کند.
                </p>
            </div>
        @else
            <p class="text-xs opacity-70 mt-4">
                برای تغییر رمز این کاربر از دکمهٔ «صدور رمز موقت» در فهرست استفاده کنید.
            </p>
        @endif

        <x-slot:actions>
            <x-button label="انصراف" wire:click="$set('showFormModal', false)" />
            <x-button label="{{ $editingUserId ? 'ذخیرهٔ تغییرات' : 'ایجاد کاربر' }}"
                icon="o-check" class="btn-primary" wire:click="saveUser"
                wire:loading.attr="disabled" wire:target="saveUser" />
        </x-slot:actions>
    </x-modal>

    {{-- ── نمایش یک‌بارهٔ رمز موقت ───────────────────────────── --}}
    <x-modal wire:model="showIssuedModal" title="رمز موقت کاربر" separator>
        <p class="text-sm">
            رمز موقت <strong>{{ $issuedEmail }}</strong> یک بار نمایش داده می‌شود و
            دوباره قابل بازیابی نیست. آن را همین حالا در اختیار کاربر بگذارید.
        </p>

        <div class="mt-4 p-4 rounded-box bg-base-200 text-center">
            <code class="text-2xl font-mono tracking-widest select-all">{{ $issuedPassword }}</code>
        </div>

        <p class="text-xs opacity-70 mt-3">
            کاربر با این رمز وارد می‌شود و پیش از دسترسی به هر بخش، باید رمز دائمی خود را تعیین کند.
        </p>

        <x-slot:actions>
            <x-button label="متوجه شدم" class="btn-primary" wire:click="$set('showIssuedModal', false)" />
        </x-slot:actions>
    </x-modal>

    {{-- ── تأیید حذف ────────────────────────────────────────── --}}
    <x-modal wire:model="showDeleteModal" title="حذف کاربر" separator>
        @if ($user = $this->deletingUser)
            <p class="text-sm">
                کاربر «{{ $user->display_name }}» ({{ $user->email }}) حذف شود؟
                این عملیات قابل بازگشت نیست.
            </p>
        @endif

        @error('deletingUserId')
            <p class="text-error text-xs mt-2">{{ $message }}</p>
        @enderror

        <x-slot:actions>
            <x-button label="انصراف" wire:click="$set('showDeleteModal', false)" />
            <x-button label="حذف" icon="o-trash" class="btn-error" wire:click="deleteUser"
                wire:loading.attr="disabled" wire:target="deleteUser" />
        </x-slot:actions>
    </x-modal>

</div>
