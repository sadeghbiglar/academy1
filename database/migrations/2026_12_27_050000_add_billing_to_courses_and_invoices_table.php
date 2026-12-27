<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * برنامهٔ صدور خودکار شهریه (شماره 83).
 *
 * `billing_period` کلید تکرارپذیری است: هر (دانش‌آموز، دوره، دورهٔ شهریه)
 * فقط یک فاکتور دارد و ایندکس یکتا حتی اجرای هم‌زمان دو command را هم
 * متوقف می‌کند. فاکتورهای دستی قدیمی billing_period=null داشته و چندتایشان
 * مجازند (NULL در ایندکس یکتا تکرارپذیر است).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('billing_cycle')->nullable()->after('base_fee');
            $table->unsignedTinyInteger('billing_installments')->default(1)->after('billing_cycle');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('billing_period')->nullable()->after('course_id');
            $table->unique(['student_id', 'course_id', 'billing_period'], 'invoices_student_course_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_student_course_period_unique');
            $table->dropColumn('billing_period');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['billing_cycle', 'billing_installments']);
        });
    }
};
