<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حساب ورود دانش‌آموز (شماره 86).
 *
 * همان قرارداد teacher_id: کاربر نقش Student فقط به پروندهٔ خودش وصل است
 * و تمام پرس‌وجوهای پرتال از همین کلید خارجی می‌آیند، نه از پارامتر URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('student_id')->nullable()->after('teacher_id')
                ->constrained('students')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('student_id');
        });
    }
};
