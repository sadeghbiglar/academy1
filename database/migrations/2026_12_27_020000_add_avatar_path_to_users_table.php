<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * عکس پروفایل کاربر (شماره 76).
 *
 * مسیر فایل نسبی در public/avatars ذخیره می‌شود تا هم نمایش در رابط و هم
 * سربرگ اسناد چاپی بدون storage:link کار کند (همان قرارداد لوگوی آموزشگاه).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('avatar_path');
        });
    }
};
