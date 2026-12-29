<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پایه‌ها و مقاطع تحصیلی (شماره 94).
 *
 * grade_level_id روی درس و دوره nullable است: داده‌های قدیمی بدون پایه معتبر
 * می‌مانند و حذف یک پایه نباید درس/دوره را از بین ببرد (nullOnDelete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->foreignId('grade_level_id')->nullable()->after('grade_level')
                ->constrained('grade_levels')->nullOnDelete();
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('grade_level_id')->nullable()->after('subject_id')
                ->constrained('grade_levels')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grade_level_id');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grade_level_id');
        });

        Schema::dropIfExists('grade_levels');
    }
};
