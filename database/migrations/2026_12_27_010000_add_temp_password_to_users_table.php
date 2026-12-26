<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پرچم «باید رمز را عوض کند» برای حساب‌هایی که با رمز موقت ساخته شده‌اند
 * (شماره 77).
 *
 * حساب با رمز موقت نباید تا پیش از تغییر رمز به بقیهٔ سامانه دست بگیرد؛
 * middleware مسیرها را بسته می‌کند و صفحهٔ تغییر رمز تنها راه باز شدن است.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('password_changed_at')->nullable()->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_change_password', 'password_changed_at']);
        });
    }
};
