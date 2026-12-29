<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** اطلاعات حساب/شبای سرپرست برای واریز (شماره 96). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->string('bank_name')->nullable()->after('national_code');
            $table->string('account_number', 30)->nullable()->after('bank_name');
            $table->string('iban', 26)->nullable()->after('account_number');
        });
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'account_number', 'iban']);
        });
    }
};
