<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|| زمان‌بندی پشتیبان (شماره 61)
||
|| ساعت ۰۱:۳۰ بامداد — کمترین ترافیک آموزشگاه. onOneServer لازم است چون
|| اجرای همزمان روی چند سرور یعنی دو پشتیبان هم‌نام در یک ثانیه و رقابت
|| روی فایل. مسیر و تعداد نسخه از تنظیمات خوانده می‌شود، نه از اینجا.
*/
Schedule::command('academy:backup')
    ->dailyAt('01:30')
    ->onOneServer();

/*
|| صدور خودکار شهریه (شماره 83)
||
|| روزانه ساعت ۰۸:۰۰؛ withoutOverlapping جلوی اجرای هم‌زمان دو پروسه را می‌گیرد اجرای طولانی‌تر از یک
|| روز دو بار هم‌زمان نرود و onOneServer تک‌اجرایی روی چند سرور را تضمین می‌کند.
|| تکرارپذیری واقعی البته از کلید billing_period و ایندکس یکتا می‌آید.
*/
Schedule::command('academy:issue-tuition')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onOneServer();

/*
|| یادآوری روزانهٔ بدهی (شماره 71)
||
|| ساعت ۰۹:۰۰، بعد از صدور خودکار شهریه. تکرار همان فاکتور در همان روز در
|| DebtReminderService جلوگیری می‌شود تا اجرای دوباره پیام مکرر نفرستد.
*/
Schedule::command('academy:send-debt-reminders')
    ->dailyAt('09:00')
    ->withoutOverlapping()
    ->onOneServer();
