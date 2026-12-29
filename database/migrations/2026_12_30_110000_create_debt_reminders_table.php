<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تاریخچهٔ یادآوری بدهی (شماره 71).
 *
 * هر تلاش ارسال (موفق/ناموفق/ردشده به دلیل نبود شمارهٔ سرپرست) یک رکورد
 * دارد تا هم جلوی ارسال تکراری همان فاکتور در یک روز گرفته شود و هم لاگ
 * کاملی در activity_logs و صفحهٔ فاکتور بماند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('debt_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel');
            $table->string('recipient');
            $table->text('message');
            $table->string('status');
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'channel', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_reminders');
    }
};
