<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حسابی که با رمز موقت وارد شده تا پیش از تعیین رمز خودش نباید به سامانه
 * برسد (شماره 77).
 *
 * مسیر تغییر رمز و خروج از این گیت مستثنااند، وگرنه کاربر در چرخهٔ بسته
 * ردایرکت گیر می‌کند.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user !== null
            && (bool) $user->must_change_password
            && ! $request->routeIs('password.change', 'logout')
        ) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
