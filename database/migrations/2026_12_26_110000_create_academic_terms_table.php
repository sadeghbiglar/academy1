<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سال/ترم تحصیلی با بازهٔ واقعی تاریخ.
 *
 * پیش از این فقط دو مقدار متنی در `settings` بود («۱۴۰۴–۱۴۰۵» و «اول») که
 * فقط برای سربرگ چاپ به‌کار می‌رفت و هیچ‌جا با تاریخ مقایسه نمی‌شد؛
 * مستندِ Setting::academicYear() هم صریحاً می‌گفت بازهٔ واقعی جای دیگری
 * ثبت می‌شود — جایی که هرگز ساخته نشد. این جدول همان بازه است.
 *
 * تاریخ‌ها میلادی ذخیره می‌شوند (R1) و ورود/نمایش شمسی است.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_terms', function (Blueprint $table) {
            $table->id();

            // نام نمایشی، مثلاً «ترم اول ۱۴۰۵–۱۴۰۶»
            $table->string('name', 60);

            $table->date('starts_on');
            $table->date('ends_on');

            // فقط یک ترم در هر لحظه جاری است؛ این ستون در مدل نگه داشته می‌شود
            // چون دیتابیس‌های مختلف یک ایندکسِ جزئی (partial unique) را یکسان
            // پشتیبانی نمی‌کنند و تست‌ها روی sqlite اجرا می‌شوند.
            $table->boolean('is_current')->default(false);

            $table->timestamps();

            $table->unique('name');
            $table->index('starts_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_terms');
    }
};
