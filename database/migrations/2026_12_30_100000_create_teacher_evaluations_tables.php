<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ارزیابی عملکرد استاد (شماره 68).
 *
 * هر ارزیابی یک رکورد با تاریخ شمسیِ ذخیره‌شده به میلادی، ارزیاب و میانگین
 * نمره دارد؛ اقلام هر کدام از پنج معیار در جدول جدا با یکتایی
 * (evaluation_id, criterion) ذخیره می‌شوند تا هر معیار فقط یک نمره داشته باشد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('evaluated_at');
            $table->decimal('overall_score', 4, 2)->default(0);
            $table->text('summary')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'evaluated_at']);
        });

        Schema::create('teacher_evaluation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_evaluation_id')->constrained('teacher_evaluations')->cascadeOnDelete();
            $table->string('criterion');
            $table->unsignedTinyInteger('score');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['teacher_evaluation_id', 'criterion'], 'teacher_eval_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_evaluation_items');
        Schema::dropIfExists('teacher_evaluations');
    }
};
