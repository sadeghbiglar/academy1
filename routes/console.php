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
