<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پایهٔ تحصیلی دانش‌آموز (شماره 98 — بخش ۲/۶).
 *
 * روی خودِ students می‌نشیند نه student_profiles: پروندهٔ آموزشی اختیاری است و
 * واجدیت ثبت‌نام باید برای همهٔ دانش‌آموزان کار کند، حتی آن‌هایی که هنوز پرونده
 * ندارند. nullable و nullOnDelete است: دانش‌آموزِ قدیمی بدون پایه معتبر می‌ماند و
 * حذف یک پایه نباید پروندهٔ دانش‌آموز را از بین ببرد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('grade_level_id')->nullable()->after('birth_date')
                ->constrained('grade_levels')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grade_level_id');
        });
    }
};
