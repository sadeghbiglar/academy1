<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سابقهٔ اقدام برای دانش‌آموزان کم‌حضور (شماره 95).
 *
 * course_id می‌تواند خالی باشد: اقدام عمومی دربارهٔ دانش‌آموز (مثلاً تماس با
 * سرپرست دربارهٔ وضعیت کلی) به یک دورهٔ خاص گره نمی‌خورد ولی در تاریخچهٔ همهٔ
 * دوره‌های او دیده می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action_type');
            $table->text('note');
            $table->date('followed_up_at');
            $table->timestamps();

            $table->index(['student_id', 'course_id', 'followed_up_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_follow_ups');
    }
};
