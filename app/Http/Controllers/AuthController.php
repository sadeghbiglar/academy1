<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = Str::lower($credentials['email']).'|'.$request->ip();

        // محدودیت تلاش ورود: آموزشگاه رمز ضعیف دارد و بدون محدودیت، قابل حدس است
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'تلاش‌های ناموفق زیاد بود. لطفاً '.RateLimiter::availableIn($key).' ثانیه دیگر تلاش کنید.',
            ]);
        }

        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            RateLimiter::hit($key, 300);

            // پیام یکسان برای رمز اشتباه و ایمیل ناموجود: نباید فاش کند کدام
            // ایمیل در سامانه ثبت شده است.
            throw ValidationException::withMessages([
                'email' => 'ایمیل یا رمز عبور نادرست است.',
            ]);
        }

        // حساب غیرفعال نباید حتی با رمز درست وارد شود
        if ($request->user()->is_active === false) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'حساب کاربری شما غیرفعال شده است. با مدیر تماس بگیرید.',
            ]);
        }

        RateLimiter::clear($key);

        $request->session()->regenerate();

        // کسی که با رمز موقت وارد شده پیش از هر کاری باید رمز خودش را بگذارد
        if ($request->user()->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function showForgot(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * ارسال لینک بازنشانی (شماره 82).
     *
     * پاسخ برای ایمیل موجود و ناموجود یکسان است تا سامانه فاش نکند کدام
     * ایمیل ثبت شده است؛ فقط محدودیت نرخ پیام خودش را دارد.
     */
    public function sendResetLink(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
        ], [
            'email.required' => 'ایمیل را وارد کنید.',
            'email.email' => 'ایمیل معتبر نیست.',
        ]);

        $status = Password::sendResetLink($credentials);

        if ($status === Password::RESET_THROTTLED) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'کمی پیش درخواست داده‌اید؛ لطفاً چند لحظه بعد دوباره تلاش کنید.']);
        }

        return back()->with('status', 'اگر این ایمیل در سامانه ثبت شده باشد، لینک بازنشانی رمز برایتان فرستاده شد.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /** تعیین رمز تازه با توکن یک‌بارمصرف و منقضی‌شونده. */
    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', new StrongPassword],
        ], [
            'email.required' => 'ایمیل را وارد کنید.',
            'email.email' => 'ایمیل معتبر نیست.',
            'password.required' => 'رمز عبور تازه را وارد کنید.',
            'password.confirmed' => 'تکرار رمز عبور یکسان نیست.',
        ]);

        $status = Password::reset(
            $request->only('email', 'token', 'password', 'password_confirmation'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                ->with('status', 'رمز عبور عوض شد؛ حالا با رمز تازه وارد شوید.');
        }

        $message = match ($status) {
            Password::INVALID_TOKEN => 'لینک بازنشانی نامعتبر یا منقضی شده است. لطفاً دوباره درخواست کنید.',
            Password::INVALID_USER => 'این درخواست برای حسابی معتبر نیست. لطفاً دوباره درخواست کنید.',
            default => 'بازنشانی رمز ممکن نشد. لطفاً دوباره تلاش کنید.',
        };

        return back()->withInput($request->only('email'))
            ->withErrors(['email' => $message]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
