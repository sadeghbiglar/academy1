<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بازیابی رمز عبور — سامانه آموزشگاه</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-base-200 flex items-center justify-center">
    <div class="card bg-base-100 shadow-xl w-full max-w-sm">
        <div class="card-body">
            <h1 class="card-title text-xl">بازیابی رمز عبور</h1>
            <p class="text-sm opacity-70 mb-2">ایمیل حسابتان را وارد کنید تا لینک تعیین رمز تازه فرستاده شود.</p>

            @if (session('status'))
                <div class="alert alert-success text-sm">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="space-y-3">
                @csrf
                <label class="form-control w-full">
                    <span class="label-text mb-1">ایمیل</span>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus
                           class="input input-bordered w-full @error('email') border-red-500 @enderror">
                </label>

                @error('email')
                    <p class="text-red-600 text-sm">{{ $message }}</p>
                @enderror

                <button type="submit" class="btn btn-primary w-full">فرستادن لینک بازنشانی</button>
            </form>

            <a href="{{ route('login') }}" class="link link-hover text-sm text-center mt-2">بازگشت به ورود</a>
        </div>
    </div>
</body>
</html>
