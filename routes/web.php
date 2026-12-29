<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DebtReminderController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RosterController;
use App\Http\Controllers\TranscriptController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| مسیرهای سامانه
|--------------------------------------------------------------------------
| هر مسیر حساس با `role:` محافظت می‌شود. پنهان کردن لینک از منو امنیت نیست؛
| مجوز باید در لایه route اعمال شود، وگرنه هر کسی که آدرس را بداند دورش
| می‌زند.
*/

Route::redirect('/', '/dashboard');

// ── عمومی ────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');

    // بازیابی رمز عبور (شماره 82): درخواست لینک و تعیین رمز با توکن یک‌بارمصرف
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')->name('logout');

// ── تغییر رمز موقت ───────────────────────────────────────────
// بیرون از گیت must-change-password است؛ کاربری که با رمز موقت وارد شده
// فقط به همین صفحه می‌تواند برسد تا رمز دائمی خود را بگذارد (شماره 77)
Route::livewire('/password/change', 'pages::password.change')
    ->middleware('auth')->name('password.change');

// ── نیازمند ورود ─────────────────────────────────────────────
Route::middleware(['auth', 'must-change-password'])->group(function () {

    Route::livewire('/dashboard', 'pages::dashboard.index')->name('dashboard');

    // پرتال دانش‌آموز: فقط نقش student؛ تمام داده از student_idِ حسابِ ورود می‌آید
    Route::livewire('/portal', 'pages::portal.index')
        ->middleware('role:student')
        ->name('portal.index');

    // دانش‌آموزان: مدیر، معاون، پذیرش، و امور مالی که فقط وضعیت بدهی را می‌بیند
    Route::livewire('/students', 'pages::students.index')
        ->middleware('role:admin,deputy,finance,staff,reception')
        ->name('students.index');

    // پروندهٔ یک دانش‌آموز. نقش‌ها مثل فهرست‌اند و خود صفحه بخش‌هایی را که
    // آن نقش اجازه ندارد (نمره برای امور مالی) پنهان می‌کند.
    Route::livewire('/students/{student}', 'pages::students.show')
        ->middleware('role:admin,deputy,finance,staff,reception')
        ->name('students.show');

    // کارنامهٔ رسمی چاپی؛ بدون layout پنل، مثل چاپ فاکتور و فیش حقوقی.
    // نقش‌ها همان نقش‌های بخش نمرات‌اند (Role::sections): امور مالی و پذیرش
    // نمره نمی‌بینند، پس کارنامه هم نمی‌گیرند.
    Route::get('/students/{student}/transcript', [TranscriptController::class, 'print'])
        ->middleware('role:admin,deputy,teacher')
        ->name('students.transcript.print');

    Route::get('/students/{student}/transcript/pdf', [TranscriptController::class, 'pdfStudent'])
        ->middleware('role:admin,deputy,teacher')
        ->name('students.transcript.pdf');

    // پیگیری غیبت‌های زیر آستانه (شماره 95): مدیر، معاون، دبیر (فقط دورهٔ خودش)
    Route::livewire('/attendance/follow-ups', 'pages::attendance.follow-ups')
        ->middleware('role:admin,deputy,teacher')
        ->name('attendance.follow-ups');

    // لیست کلاسی دوره (شماره 93): صفحه، CSV، چاپ و PDF؛ دبیر فقط دورهٔ خودش
    Route::livewire('/courses/{course}/roster', 'pages::courses.roster')
        ->middleware('role:admin,deputy,teacher')
        ->name('courses.roster');

    Route::get('/courses/{course}/roster/csv', [RosterController::class, 'csv'])
        ->middleware('role:admin,deputy,teacher')
        ->name('courses.roster.csv');

    Route::get('/courses/{course}/roster/print', [RosterController::class, 'print'])
        ->middleware('role:admin,deputy,teacher')
        ->name('courses.roster.print');

    Route::get('/courses/{course}/roster/pdf', [RosterController::class, 'pdf'])
        ->middleware('role:admin,deputy,teacher')
        ->name('courses.roster.pdf');

    Route::get('/courses/{course}/transcript/pdf', [TranscriptController::class, 'pdfCourse'])
        ->middleware('role:admin,deputy,teacher')
        ->name('courses.transcript.pdf');

    // ثبت‌نام‌ها و صف انتظار: همان نقش‌های پذیرش/کارمند و مدیر/معاون
    Route::livewire('/enrollments', 'pages::enrollments.index')
        ->middleware('role:admin,deputy,staff,reception')
        ->name('enrollments.index');

    // دوره‌ها: مدیر، معاون (ثبت‌نام و ارزیابی)، پذیرش (ثبت‌نام و فاکتور) و
    // دبیر برای «کلاس‌های خودش». امور مالی دوره را می‌بیند ولی ویرایشش نه.
    Route::livewire('/courses', 'pages::courses.index')
        ->middleware('role:admin,deputy,staff,reception,teacher')
        ->name('courses.index');

    // سرفصل و منابع دوره (شماره 69). مشاهده برای همان نقش‌های صفحهٔ دوره‌ها؛
    // ویرایش در خود کامپوننت فقط برای مدیر/معاون و دبیرِ خودِ دوره مجاز است.
    Route::livewire('/courses/{course}/curriculum', 'pages::courses.curriculum.index')
        ->middleware('role:admin,deputy,staff,reception,teacher')
        ->name('courses.curriculum');

    // کارنامهٔ نهایی دوره: همان نقش‌های بخش نمرات. امور مالی و پذیرش دوره را
    // می‌بینند ولی نمرهٔ دانش‌آموزان کار آن‌ها نیست، پس سندی که همهٔ نمرات
    // یک کلاس را چاپ می‌کند را هم نمی‌گیرند.
    Route::get('/courses/{course}/transcript', [TranscriptController::class, 'printCourse'])
        ->middleware('role:admin,deputy,teacher')
        ->name('courses.transcript.print');

    // حضور و غیاب روزانه: همان نقش‌هایی که بخش «حضور و غیاب» را می‌بینند
    // (Role::sections). پذیرش این‌جا نیست چون ثبت‌نام کار اوست نه حضور کلاس،
    // و امور مالی چون نمره و حضور کارش نیست.
    Route::livewire('/attendance', 'pages::attendance.index')
        ->middleware('role:admin,deputy,teacher')
        ->name('attendance.index');

    // تقویم شمسی کلاس‌ها و تعارض‌ها: همان نقش‌های بخش زمان‌بندی. دبیر فقط
    // کلاس‌های خودش را می‌بیند؛ پذیرش و امور مالی کاری به برنامهٔ کلاس ندارند
    Route::livewire('/schedule', 'pages::schedule.index')
        ->middleware('role:admin,deputy,teacher')
        ->name('schedule.index');

    // مدیریت جلسه‌ها، جبرانی و اتاق‌ها (شماره 70). دبیر فقط دوره‌های خودش را
    // می‌بیند و تغییر می‌دهد؛ مدیریت اتاق‌ها فقط مدیر/معاون است.
    Route::livewire('/schedule/sessions', 'pages::schedule.sessions.index')
        ->middleware('role:admin,deputy,teacher')
        ->name('schedule.sessions');

    // پایه‌ها و مقاطع تحصیلی (شماره 94): فقط مدیر
    Route::livewire('/settings/grade-levels', 'pages::settings.grade-levels')
        ->middleware('role:admin')
        ->name('settings.grade-levels');

    // تنظیمات پیامک و واتساپ (شماره 72): کلید API فقط با نقش مدیر
    Route::livewire('/settings/messaging', 'pages::settings.messaging')
        ->middleware('role:admin')
        ->name('settings.messaging');

    // ارزیابی عملکرد اساتید (شماره 68): مدیر و معاون؛ دبیر ارزیابی خودش را
    // نمی‌بیند و ثبت نمی‌کند.
    Route::livewire('/teachers/evaluations', 'pages::teachers.evaluations.index')
        ->middleware('role:admin,deputy')
        ->name('teachers.evaluations');

    // اساتید و حقوق: فقط مدیر و معاون. امور مالی دسترسی ندارد چون حقوق
    // همان‌جاست و دبیر نباید لیست حقوق را ببیند.
    Route::livewire('/teachers', 'pages::teachers.index')
        ->middleware('role:admin,deputy')
        ->name('teachers.index');

    // حضور و غیاب خود اساتید (شماره 67): مدرکِ «ساعت حاضر» در گزارش کارکرد
    // و پایهٔ حقوق است. همان نقش‌های فهرست اساتید — دبیر نباید غیبت خودش
    // را برای حقوق ثبت یا پاک کند.
    Route::livewire('/teachers/attendance', 'pages::teachers.attendance')
        ->middleware('role:admin,deputy')
        ->name('teachers.attendance');

    // مالی و فاکتور. مدیر، امور مالی و پذیرش — پذیرش فاکتور اولیه را می‌سازد.
    // دبیر و معاون به پول دسترسی ندارند.
    Route::get('/finance/invoices', [FinanceController::class, 'index'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.index');

    Route::get('/finance/invoices/{invoice}', [FinanceController::class, 'show'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.show');

    Route::post('/finance/invoices/{invoice}/payments', [FinanceController::class, 'store'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.payments.store');

    // چاپ: view جدا بدون layout پنل، چون منو و سایهٔ پنل روی کاغذ می‌افتند
    Route::get('/finance/invoices/{invoice}/print', [FinanceController::class, 'printInvoice'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.invoice.print');

    Route::get('/finance/payments/{payment}/receipt', [FinanceController::class, 'printReceipt'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.receipt.print');

    // دانلود فایل واقعی PDF (شماره 75) — همان نقش‌های چاپ
    Route::get('/finance/invoices/{invoice}/pdf', [FinanceController::class, 'pdfInvoice'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.invoice.pdf');

    Route::get('/finance/payments/{payment}/receipt/pdf', [FinanceController::class, 'pdfReceipt'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.receipt.pdf');

    // یادآوری بدهی (شماره 71): ارسال دستی برای یک فاکتور و ارسال گروهی سررسیدها
    Route::post('/finance/invoices/{invoice}/reminders', [DebtReminderController::class, 'store'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.debt-reminders.store');

    Route::post('/finance/debt-reminders/send-due', [DebtReminderController::class, 'sendDue'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('finance.debt-reminders.send-due');

    // هزینه‌ها و تخفیف‌ها (شماره 81): صفحهٔ مدیریت مالی؛ فقط مدیر و امور مالی
    Route::livewire('/finance/expenses', 'pages::expenses.index')
        ->middleware('role:admin,finance')
        ->name('expenses.index');

    Route::livewire('/finance/discounts', 'pages::discounts.index')
        ->middleware('role:admin,finance')
        ->name('discounts.index');

    // گزارش وصولی و بدهکاران: همان نقش‌های مالی
    // نمودارهای درآمد و هزینه در بازه‌های شمسی (شماره 97)
    Route::livewire('/reports/charts', 'pages::reports.charts')
        ->middleware('role:admin,finance,staff')
        ->name('reports.charts');

    Route::get('/reports/balances', [ReportController::class, 'balances'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('reports.balances');

    // گزارش‌های آموزشی: مدیر، معاون و دبیر. امور مالی نمره نمی‌بیند.
    Route::get('/reports/academic', [ReportController::class, 'academic'])
        ->middleware('role:admin,deputy,teacher')
        ->name('reports.academic');

    // گزارش ساعت کارکرد اساتید: مبنای حقوق است، پس فقط مدیر و معاون.
    // دبیر نباید ساعت خودش و بقیه را ببیند، و امور مالی هم به کارکرد دسترسی
    // ندارد — فقط به پولِ نهایی.
    Route::livewire('/reports/teacher-hours', 'pages::reports.teacher-hours')
        ->middleware('role:admin,deputy')
        ->name('reports.teacher-hours');

    // گزارش انضباط بازه‌ای: همان نقش‌هایی که پرونده را می‌بینند و ثبت می‌کنند.
    // پذیرش و امور مالی پرونده را باز می‌کنند ولی رفتار دانش‌آموز کار آن‌ها
    // نیست، و دبیر هم پروندهٔ عمومی باز نمی‌کند — گزارشِ همهٔ آموزشگاه برایش
    // نشت اطلاعات است نه سهولت.
    Route::livewire('/reports/discipline', 'pages::reports.discipline')
        ->middleware('role:admin,deputy')
        ->name('reports.discipline');

    // صورت سود و زیان و ترازنامهٔ جریان نقدی: فقط مدیر و امور مالی.
    // معاون آموزشی به هزینه‌ها و پول دسترسی ندارد.
    Route::get('/reports/profit-and-loss', [ReportController::class, 'profitAndLoss'])
        ->middleware('role:admin,finance')
        ->name('reports.profit-and-loss');

    Route::get('/reports/cash-flow', [ReportController::class, 'cashFlow'])
        ->middleware('role:admin,finance')
        ->name('reports.cash-flow');

    // خروجی گزارش‌ها (Excel/PDF): مجوزِ هر کدام همان مجوزِ صفحهٔ خودِ گزارش
    // است. یک آدرسِ مستقیم نباید بتواند چیزی را بدهد که صفحه‌اش پنهان است.
    Route::get('/reports/balances/export', [ExportController::class, 'balances'])
        ->middleware('role:admin,finance,staff,reception')
        ->name('reports.balances.export');

    Route::get('/reports/academic/export', [ExportController::class, 'academic'])
        ->middleware('role:admin,deputy,teacher')
        ->name('reports.academic.export');

    Route::get('/reports/profit-and-loss/export', [ExportController::class, 'profitAndLoss'])
        ->middleware('role:admin,finance')
        ->name('reports.profit-and-loss.export');

    Route::get('/reports/cash-flow/export', [ExportController::class, 'cashFlow'])
        ->middleware('role:admin,finance')
        ->name('reports.cash-flow.export');

    Route::get('/reports/teacher-hours/export', [ExportController::class, 'teacherHours'])
        ->middleware('role:admin,deputy')
        ->name('reports.teacher-hours.export');

    Route::get('/reports/discipline/export', [ExportController::class, 'discipline'])
        ->middleware('role:admin,deputy')
        ->name('reports.discipline.export');

    // حقوق و دستمزد اساتید: مانند فهرست اساتید، فقط مدیر و معاون.
    // امور مالی به حقوق دسترسی ندارد (همان قاعدهٔ صفحهٔ اساتید) و دبیر هم
    // نباید حقوق خودش و بقیه را ببیند.
    Route::livewire('/payrolls', 'pages::payrolls.index')
        ->middleware('role:admin,deputy')
        ->name('payrolls.index');

    // فیش حقوقی چاپی؛ بدون layout پنل، مثل چاپ فاکتور
    Route::get('/payrolls/{payroll}/print', [PayrollController::class, 'print'])
        ->middleware('role:admin,deputy')
        ->name('payroll.print');

    Route::livewire('/profile', 'pages::profile.index')->name('profile');

    // مدیریت کاربران: فقط مدیر
    Route::livewire('/users', 'pages::users.index')
        ->middleware('role:admin')
        ->name('users.index');

    // تنظیمات آموزشگاه و مالی: فقط مدیر. نشانی/لوگو، واحد پول، درصد
    // مالیات، شمارهٔ فاکتور بعدی و سال/ترم جاری این‌جا ثبت می‌شوند و به
    // سربرگ چاپ می‌روند؛ تغییرشان یعنی تغییر اسناد مالی، پس دسترسی ندارد.
    Route::livewire('/settings', 'pages::settings.index')
        ->middleware('role:admin')
        ->name('settings.index');
});
