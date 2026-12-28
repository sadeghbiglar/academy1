<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * اتاق‌ها و تاریخچهٔ تغییر جلسه (شماره 70).
 *
 * اتاق منبع دارای گنجایش است (rooms.capacity؛ صفر یعنی نامحدود). جلسه‌ها
 * هم به اتاق ارجاع می‌دهند (room_id) و هم رشتهٔ قدیمی room را نگه می‌دارند
 * تا داده‌های پیش از این مهاجرت نشکنند. هر تغییر جبرانی/اتاق/زمان یک ردیف
 * در session_changes می‌گذارد — با از/به تا حتی بعد از حذف اتاق هم تاریخچه
 * خوانا بماند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedSmallInteger('capacity')->default(0);
            $table->string('location')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->after('room')
                ->constrained('rooms')->nullOnDelete();
            $table->index(['room_id', 'session_date', 'start_minute']);
        });

        Schema::create('session_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->unsignedSmallInteger('from_start_minute')->nullable();
            $table->unsignedSmallInteger('from_end_minute')->nullable();
            $table->unsignedSmallInteger('to_start_minute')->nullable();
            $table->unsignedSmallInteger('to_end_minute')->nullable();
            $table->string('from_room')->nullable();
            $table->string('to_room')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index('class_session_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_changes');

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropIndex(['room_id', 'session_date', 'start_minute']);
            $table->dropConstrainedForeignId('room_id');
        });

        Schema::dropIfExists('rooms');
    }
};
