<?php

use Illuminate\Support\Facades\Hash;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * صفحهٔ اجباری تغییر رمز موقت (شماره 77).
 *
 * عمداً بیرون از پوستهٔ ناوبری است تا کاربری که با رمز موقت وارد شده نتواند
 * On کلیک به بقیهٔ بخش‌ها برود و در چرخهٔ ردایرکت بماند.
 */
new class extends Component
{
    use Toast;

    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public function changePassword(): void
    {
        $this->validate([
            'current_password' => ['required', function (string $attribute, mixed $value, \Closure $fail) {
                if (! Hash::check((string) $value, auth()->user()->password)) {
                    $fail('رمز فعلی نادرست است.');
                }
            }],
            'new_password' => ['required', 'string', new \App\Rules\StrongPassword, 'confirmed', 'different:current_password'],
        ], [
            'new_password.required' => 'رمز جدید را وارد کنید.',
            'new_password.min' => 'رمز جدید باید حداقل ۸ کاراکتر باشد.',
            'new_password.confirmed' => 'تکرار رمز جدید با آن برابر نیست.',
            'new_password.different' => 'رمز جدید باید با رمز فعلی متفاوت باشد.',
        ]);

        auth()->user()->forceFill([
            'password' => $this->new_password,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        session()->regenerate();

        $this->redirect(route('dashboard'));
    }
}; ?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعیین رمز عبور</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-base-200 flex items-center justify-center p-4">
    <div class="card bg-base-100 shadow-xl w-full max-w-md">
        <div class="card-body">
            <h1 class="card-title text-xl">تعیین رمز عبور جدید</h1>
            <p class="text-sm opacity-70">
                این حساب با رمز موقت وارد شده است. پیش از دسترسی به سامانه،
                رمز دائمی خود را تعیین کنید.
            </p>

            <form wire:submit="changePassword" class="space-y-4 mt-2">
                <x-input
                    label="رمز موقت فعلی"
                    type="password"
                    wire:model="current_password"
                    error="current_password"
                    autocomplete="current-password" />

                <x-input
                    label="رمز جدید (حداقل ۸ کاراکتر)"
                    type="password"
                    wire:model="new_password"
                    error="new_password"
                    autocomplete="new-password" />

                <x-input
                    label="تکرار رمز جدید"
                    type="password"
                    wire:model="new_password_confirmation"
                    autocomplete="new-password" />

                <x-button label="ذخیره و ورود به سامانه" type="submit" class="btn-primary"
                    wire:loading.attr="disabled" wire:target="changePassword" />
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-2">
                @csrf
                <button type="submit" class="btn btn-ghost btn-sm w-full">خروج از سامانه</button>
            </form>
        </div>
    </div>
</body>

</html>
