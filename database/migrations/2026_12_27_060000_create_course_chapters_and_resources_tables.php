<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سرفصل و منابع دوره (شماره 69).
 *
 * فصل‌ها ترتیب دارند (position) و منابع یا به یک فصل می‌چسبند یا منابع
 * عمومی خود دوره‌اند (chapter_id = null). با حذف فصل، منابعش هم می‌روند
 * (cascade) تا منبع بی‌صاحب به‌عنوان «عمومی» جا نماند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['course_id', 'position']);
        });

        Schema::create('course_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained('course_chapters')->cascadeOnDelete();
            $table->string('kind')->default('book');
            $table->string('title');
            $table->string('author')->nullable();
            $table->string('publisher')->nullable();
            $table->string('url')->nullable();
            $table->timestamps();

            $table->index(['course_id', 'chapter_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_resources');
        Schema::dropIfExists('course_chapters');
    }
};
