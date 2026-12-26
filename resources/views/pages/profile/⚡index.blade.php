<?php

use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

/**
 * پروفایل کاربر و عکس پروفایل (شماره 76).
 *
 * عکس در public/avatars ذخیره می‌شود تا بدون storage:link هم در <img> و هم
 * در سربرگ اسناد چاپی دیده شود — قراردادی یکسان با لوگوی آموزشگاه.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithFileUploads;

    public string $title = 'پروفایل من';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $avatar = null;

    public function uploadAvatar(): void
    {
        $this->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'avatar.required' => 'ابتدا یک تصویر انتخاب کنید.',
            'avatar.image' => 'فایل انتخاب‌شده تصویر نیست.',
            'avatar.mimes' => 'فرمت عکس باید JPG، PNG یا WebP باشد.',
            'avatar.max' => 'حجم عکس نباید بیشتر از ۲ مگابایت باشد.',
        ]);

        $user = auth()->user();
        $directory = public_path('avatars');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $extension = strtolower($this->avatar->getClientOriginalExtension());
        $name = 'user-'.$user->id.'-'.Str::random(8).'.'.$extension;
        $destination = $directory.DIRECTORY_SEPARATOR.$name;

        // TemporaryUploadedFile::move در تست‌های Livewire روی دیسک موقتی
        // گاه «Could not move» می‌دهد؛ خواندن محتوا و نوشتن به مقصد هم برای
        // فایل واقعی و هم برای نمونهٔ آزمایشی پایدار است
        if (file_put_contents($destination, $this->avatar->get()) === false) {
            $this->addError('avatar', 'ذخیرهٔ عکس روی سرور ناموفق بود.');

            return;
        }

        $newPath = 'avatars/'.$name;
        $oldPath = $user->avatar_path;

        $user->update(['avatar_path' => $newPath]);

        // جایگزینی نباید عکس پیشین را روی دیسک رها کند
        if ($oldPath && is_file(public_path($oldPath))) {
            @unlink(public_path($oldPath));
        }

        $this->reset('avatar');
        $this->success('عکس پروفایل به‌روزرسانی شد.', position: 'toast-bottom');
    }

    public function removeAvatar(): void
    {
        $user = auth()->user();
        $oldPath = $user->avatar_path;

        if ($oldPath && is_file(public_path($oldPath))) {
            @unlink(public_path($oldPath));
        }

        $user->update(['avatar_path' => null]);
        $this->success('عکس پروفایل حذف شد.', position: 'toast-bottom');
    }
}

?>

<div>
    <h1 class="text-2xl font-bold mb-4">پروفایل من</h1>

    <div class="grid md:grid-cols-3 gap-6">
        <div class="card bg-base-100 shadow">
            <div class="card-body items-center text-center space-y-3">
                @if (auth()->user()->avatarUrl())
                    <img src="{{ auth()->user()->avatarUrl() }}"
                         alt="عکس پروفایل {{ auth()->user()->display_name }}"
                         class="w-28 h-28 rounded-full object-cover border-2 border-primary" />
                @else
                    <div class="w-28 h-28 rounded-full bg-primary/10 text-primary flex items-center justify-center text-4xl font-bold border-2 border-primary/30">
                        {{ auth()->user()->avatarInitial() }}
                    </div>
                @endif

                <div class="w-full space-y-2">
                    <input type="file" wire:model="avatar" accept="image/jpeg,image/png,image/webp"
                           class="file-input file-input-bordered file-input-sm w-full" />

                    @error('avatar')
                        <p class="text-error text-xs text-right">{{ $message }}</p>
                    @enderror

                    <div class="flex gap-2 justify-center">
                        <x-button label="بارگذاری عکس" icon="o-plus" class="btn-primary btn-sm"
                                  wire:click="uploadAvatar" wire:loading.attr="disabled"
                                  wire:target="uploadAvatar" />
                        @if (auth()->user()->avatar_path)
                            <x-button label="حذف عکس" icon="o-trash" class="btn-ghost btn-sm text-error"
                                      wire:click="removeAvatar" wire:confirm="عکس پروفایل حذف شود؟" />
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="card bg-base-100 shadow md:col-span-2">
            <div class="card-body space-y-1">
                <h2 class="card-title">اطلاعات حساب</h2>
                <p><span class="opacity-70">نام:</span> {{ auth()->user()->display_name }}</p>
                <p><span class="opacity-70">ایمیل:</span> {{ auth()->user()->email }}</p>
                <p><span class="opacity-70">موبایل:</span> {{ to_persian_digits(auth()->user()->mobile) ?: '—' }}</p>
                <p><span class="opacity-70">نقش:</span> {{ auth()->user()->role_label }}</p>
                <p class="text-xs opacity-50 mt-2">
                    عضو از {{ jalali_date_fa(auth()->user()->created_at, 'Y/m/d') }}
                </p>
            </div>
        </div>
    </div>
</div>
