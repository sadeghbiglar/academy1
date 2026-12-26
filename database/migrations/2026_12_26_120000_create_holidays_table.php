<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تعطیلات رسمی.
 *
 * پیش از این هیچ مفهوم تعطیلی در پروژه نبود: تقویم کلاس‌ها روزها را پشت سر
 * هم می‌ساخت و اگر کلاسی روی تعطیل رسمی می‌افتاد هیچ‌جا گفته نمی‌شد. تعطیلی
 * هفتگی (جمعه) نیاز به جدول ندارد چون شبکهٔ هفتگی از شنبه شروع می‌شود و
 * جمعه ستون آخر است.
 *
 * تاریخ میلادی ذخیره می‌شود (R1)؛ ورود و نمایش شمسی.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();

            // مثلاً «پیروزی انقلاب اسلامی»
            $table->string('name', 80);

            $table->date('observed_on');

            $table->timestamps();

            // دو بار ثبتِ یک روز یعنی دو نام برای یک تاریخ؛ نام توضیح است،
            // روز یکتا
            $table->unique('observed_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
