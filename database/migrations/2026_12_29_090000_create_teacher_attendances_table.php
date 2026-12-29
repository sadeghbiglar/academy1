<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| حضور و غیاب اساتید (شماره 67).
|
| مستقل از `attendances` که روی دانش‌آموز است. هر دو در یک جلسه اتفاق
| می‌افتند، ولی غیاب استاد پیگیری و اثر مالیِ دیگری دارد: یکی درصد حضور
| دانش‌آموز را خراب می‌کند، دیگری ساعت کارکرد و حقوق استاد را. اگر در یک
| جدول می‌نشستند، «غیاب استاد» یا به غیاب دانش‌آموز تبدیل می‌شد یا
| ناگزیر یک ستون «کی؟» می‌گرفت که هر فرم باید پرش می‌کرد.
|
| استاد به‌صورت صریح ذخیره می‌شود نه از روی دوره: استاد جایگزین در یک
| جلسه ممکن است استادِ ثبت‌شدهٔ دوره نباشد، و اگر دوره بعداً استادش
| عوض شود سوابق تدریس قبلی نباید به استادِ جدید بچسبد.
|
| یکتایی روی (session, teacher) در خود پایگاه داده است، نه در فرم: دکمهٔ
| «همه حاضر» چند بار زده می‌شود و نباید ردیف تکراری بسازد.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_attendances', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();

            $table->string('status', 20)->default('present');

            // دقیقه از نیمه‌شب، مثل زمان‌بندی. ساعت ورود استاد را نگه می‌دارد
            // تا «تأخیر» با عدد قابل دفاع ثبت شود، نه فقط با برچسب
            $table->unsignedSmallInteger('arrival_minute')->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['class_session_id', 'teacher_id']);
            $table->index(['teacher_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_attendances');
    }
};
