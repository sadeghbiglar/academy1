@php
    // این قالب خودش namespace ندارد؛ بدون use نمی‌تواند به مدل ارجاع بدهد.
    use App\Models\Setting;
@endphp

<div>
    <h1 class="text-2xl font-bold mb-4">{{ $this->title }}</h1>

    <p class="text-sm opacity-70 mb-4">
        این تنظیمات در سربرگ فاکتور، رسید و خروجی‌های چاپی دیده می‌شوند.
    </p>

    <form wire:submit="save" class="space-y-4">

        {{-- اطلاعات آموزشگاه: همان چیزی که روی سند چاپ می‌شود --}}
        <x-card title="اطلاعات آموزشگاه">
            <div class="grid sm:grid-cols-2 gap-3">
                <x-input
                    label="نام آموزشگاه"
                    wire:model="academyName"
                    placeholder="آموزشگاه ..." />
                <x-input
                    label="تلفن"
                    wire:model="academyPhone"
                    placeholder="02199887766" />

                <x-input
                    class="sm:col-span-2"
                    label="نشانی"
                    wire:model="academyAddress"
                    placeholder="شهر، خیابان، پلاک" />
            </div>

            <div class="mt-4">
                <label class="block text-sm font-bold mb-1" for="academy-logo">لوگو برای سربرگ چاپ</label>
                <input
                    id="academy-logo"
                    type="file"
                    wire:model="logo"
                    accept="image/*"
                    class="file-input file-input-bordered w-full" />
                <p class="text-xs opacity-60 mt-1">تصویر مربعی با پسوند PNG یا JPG، حداکثر ۲ مگابایت.</p>

                @error('logo')
                    <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
                @enderror

                @if (Setting::academyLogo())
                    <div class="mt-3 flex items-center gap-3">
                        <img src="{{ asset(Setting::academyLogo()) }}"
                             alt="لوگوی آموزشگاه"
                             class="h-14 border border-base-300 rounded bg-white" />
                        <span class="text-xs opacity-60">لوگوی فعلی سربرگ چاپ</span>
                    </div>
                @endif
            </div>
        </x-card>

        {{-- مالی: واحد پول کنار همه مبالغ و درصد مالیات روی فاکتور می‌نشیند --}}
        <x-card title="تنظیمات مالی">
            <div class="grid sm:grid-cols-3 gap-3">
                <x-input
                    label="واحد پول"
                    wire:model="currency"
                    placeholder="تومان" />

                <x-input
                    label="درصد مالیات/عوارض"
                    wire:model="taxPercent"
                    placeholder="۰" />

                <x-input
                    label="شمارهٔ فاکتور بعدی"
                    wire:model="invoiceNext"
                    placeholder="۵۰۰" />
            </div>

            <p class="text-xs opacity-60 mt-3">
                شمارهٔ فاکتور با پیشوند IN- و شش رقم چاپ می‌شود؛ عددِ اینجا
                شمارهٔ اولین فاکتور بعدی است و پس از صدور خودکار جلو می‌رود.
                خالی گذاشتن یعنی شماره‌گذاری از روی فاکتورهای موجود ادامه یابد.
            </p>
        </x-card>

        {{-- سال و ترم جاری: روی سربرگ اسنادی که به یک سال تحصیلی تعلق دارند --}}
        <x-card title="سال و ترم جاری">
            <div class="grid sm:grid-cols-2 gap-3">
                <x-input
                    label="سال تحصیلی جاری"
                    wire:model="academicYear"
                    placeholder="۱۴۰۴–۱۴۰۵" />

                <x-select
                    label="ترم جاری"
                    wire:model="term"
                    :options="[
                        ['value' => 'اول', 'label' => 'ترم اول'],
                        ['value' => 'دوم', 'label' => 'ترم دوم'],
                        ['value' => 'تابستان', 'label' => 'ترم تابستان'],
                    ]"
                    option-value="value"
                    option-label="label"
                    placeholder="انتخاب ترم" />
            </div>
        </x-card>

        {{-- پشتیبان‌گیری: مسیر و تعداد نسخه روی فرمان روزانه اثر می‌گذارد --}}}
        <x-card title="پشتیبان‌گیری پایگاه داده">
            <div class="grid sm:grid-cols-3 gap-3">
                <x-input
                    class="sm:col-span-2"
                    label="مسیر پوشهٔ پشتیبان"
                    wire:model="backupPath"
                    placeholder="/var/backups/academy" />
                <x-input
                    label="تعداد نسخه‌های نگهداری‌شده"
                    wire:model="backupKeep"
                    placeholder="۱۴" />
            </div>

            <p class="text-xs opacity-60 mt-3">
                پشتیبان هر روز ساعت ۰۱:۳۰ گرفته می‌شود و نسخه‌های فراتر از
                تعداد بالا خودکار حذف می‌شوند. بازیابی فقط از خط فرمان و با
                دستور <code>php artisan academy:restore &lt;فایل&gt; --force</code>
                انجام می‌شود.
            </p>
        </x-card>

        <x-button label="ذخیرهٔ تنظیمات" type="submit" class="btn-primary" icon="o-check" />
    </form>
</div>
