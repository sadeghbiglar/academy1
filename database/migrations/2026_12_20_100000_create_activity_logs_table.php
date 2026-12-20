<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| ثبت رویدادها / Audit Log (issue 62).
|
| جواب این پرسش است: «این عدد از کجا آمده؟» وقتی خانواده دربارهٔ نمره یا مبلغ
| فاکتور شکایت می‌کند، باید فهمید چه کسی، چه چیزی را از چه مقداری به چه
| مقداری عوض کرده — و از چه IP.
|
| تصمیم‌ها:
|
| ۱. subject مورف است نه ستون‌های جدا (invoice_id, grade_id, ...): پنج مدل
|    حساس با یک جدول و ایندکس (subject_type, subject_id) پوشش داده می‌شوند و
|    افزودن مدلِ حساسِ بعدی فقط یک خط است، نه یک مهاجرت.
|
| ۲. before/after فقط ستون‌های عوض‌شده را نگه می‌دارند، نه کل ردیف: یک «ویرایش»
|    با ده ستونِ دست‌نخورده یعنی جدولی که رشدش از خودِ رکوردها سریع‌تر است و
|    سؤالِ «کدام ستون عوض شده؟» در میان ستون‌های بی‌ربط گم می‌شود.
|
| ۳. user_id و ip_address nullable‌اند: اجرا از کنسول (seed، مهاجرت، صف) نه
|    کاربری دارد و نه IP. نبودِ کاربر نباید یعنی نبودِ سابقه — وگرنه مهم‌ترین
|    تغییرها (بدون ورود) بی‌ردیف می‌مانند.
|
| ۴. حذفِ کاربر سابقه را با خود نمی‌برد (nullOnDelete): تاریخچه سند است و
|    پاک‌شدن یک حساب کاربری نباید مدرکِ تغییرِ نمره را از بین ببرد. نام کاربر
|    حذف‌شده از روی ردیف دیگر قابل بازسازی نیست، پس کاربرِ حذف‌شده به‌صورت
|    «—» نمایش داده می‌شود.
|
| ۵. بدون on delete برای subject: مورف یعنی کلید خارجی ممکن نیست و cascade
|    خودکار هم وجود ندارد؛ ردیفِ رویدادِ یک رکوردِ حذف‌شده عمداً می‌ماند،
|    چون همان ردیف تنها مدرکِ «چه چیزی حذف شد» است.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();

            // چه کسی؛ null یعنی بدون ورود (کنسول، seed، صف)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('event', 20);

            // مدل و شناسهٔ رکورد (مورف)
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');

            // قبل/بعدِ فقط ستون‌های عوض‌شده
            $table->json('before')->nullable();
            $table->json('after')->nullable();

            // IPv6 تا ۴۵ کاراکتر
            $table->string('ip_address', 45)->nullable();

            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
