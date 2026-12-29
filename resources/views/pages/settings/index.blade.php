@php
    // این قالب خودش namespace ندارد؛ بدون use نمی‌تواند به مدل ارجاع بدهد.
    use App\Models\Setting;
@endphp

<div>
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <h1 class="text-2xl font-bold">{{ $this->title }}</h1>
        <div class="flex gap-2">
            <a href="{{ route('settings.grade-levels') }}" class="btn btn-sm btn-outline">پایه‌ها و مقاطع</a>
            <a href="{{ route('settings.messaging') }}" class="btn btn-sm btn-outline">تنظیمات پیامک و واتساپ</a>
        </div>
    </div>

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

    {{--
        بازهٔ واقعی سال/ترم (issue #66) — بیرونِ فرمِ بالا، چون دکمه‌هایش
        ذخیرهٔ فرمِ تنظیمات نیستند. فیلدهای «سال/ترم جاری» داخل فرم فقط
        رشتهٔ سربرگ چاپ‌اند و هیچ‌جا با تاریخ مقایسه نمی‌شوند؛ این جدول همان
        بازه‌ای است که گزارش‌ها و برنامه باید به آن گره بخورند.
    --}}
    <x-card title="بازهٔ سال/ترم تحصیلی" class="mt-6">
        <div class="grid sm:grid-cols-3 gap-3 items-end">
            <x-input
                label="نام ترم"
                wire:model="termName"
                placeholder="ترم اول ۱۴۰۵–۱۴۰۶" />

            <div>
                <span class="label-text mb-1 block">شروع (شمسی)</span>
                <livewire:jalali-date-picker wire:model.live="termStart" label="" />
            </div>

            <div>
                <span class="label-text mb-1 block">پایان (شمسی)</span>
                <livewire:jalali-date-picker wire:model.live="termEnd" label="" />
            </div>
        </div>

        @error('termName')
            <p class="text-error text-xs mt-2">{{ $message }}</p>
        @enderror

        <x-button
            label="افزودن ترم"
            icon="o-plus"
            type="button"
            class="btn-primary btn-sm mt-3"
            wire:click="saveTerm"
            wire:loading.attr="disabled"
            wire:target="saveTerm" />

        <div class="mt-5">
            @empty($terms)
                <p class="text-sm opacity-60">هنوز ترمی ثبت نشده است.</p>
            @else
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>نام</th>
                            <th>بازه (شمسی)</th>
                            <th>وضعیت</th>
                            <th>جاری</th>
                            <th class="text-left">عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($terms as $term)
                            <tr wire:key="term-{{ $term->id }}">
                                <td>{{ $term->name }}</td>
                                <td>{{ $term->jalaliRange() }}</td>
                                <td>
                                    <span class="badge {{ $term->statusColor() }}">
                                        {{ $term->statusLabel() }}
                                    </span>
                                </td>
                                <td>{{ $term->is_current ? '✓' : '—' }}</td>
                                <td class="text-left whitespace-nowrap">
                                    @unless ($term->is_current)
                                        <x-button
                                            label="جاری شود"
                                            type="button"
                                            class="btn-ghost btn-xs"
                                            wire:click="makeCurrentTerm({{ $term->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="makeCurrentTerm" />
                                    @endunless

                                    <x-button
                                        label="حذف"
                                        type="button"
                                        class="btn-error btn-ghost btn-xs"
                                        wire:confirm="ترم «{{ $term->name }}» حذف شود؟"
                                        wire:click="deleteTerm({{ $term->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="deleteTerm" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endempty
        </div>
    </x-card>

    {{-- تعطیلات رسمی (issue #65): تقویم کلاس‌ها از همین فهرست نشان می‌دهد --}}
    <x-card title="تعطیلات رسمی" class="mt-6">
        <div class="grid sm:grid-cols-2 gap-3 items-end">
            <x-input
                label="نام تعطیل"
                wire:model="holidayName"
                placeholder="مثلاً پیروزی انقلاب اسلامی" />

            <div>
                <span class="label-text mb-1 block">تاریخ (شمسی)</span>
                <livewire:jalali-date-picker wire:model.live="holidayDate" label="" />
            </div>
        </div>

        @error('holidayDate')
            <p class="text-error text-xs mt-2">{{ $message }}</p>
        @enderror

        <x-button
            label="افزودن تعطیل"
            icon="o-plus"
            type="button"
            class="btn-primary btn-sm mt-3"
            wire:click="saveHoliday"
            wire:loading.attr="disabled"
            wire:target="saveHoliday" />

        <div class="mt-5">
            @empty($holidays)
                <p class="text-sm opacity-60">تعطیل رسمی ثبت نشده است.</p>
            @else
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>نام</th>
                            <th>تاریخ (شمسی)</th>
                            <th class="text-left">عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($holidays as $holiday)
                            <tr wire:key="holiday-{{ $holiday->id }}">
                                <td>{{ $holiday->name }}</td>
                                <td>{{ $holiday->jalaliLabel() }}</td>
                                <td class="text-left">
                                    <x-button
                                        label="حذف"
                                        type="button"
                                        class="btn-error btn-ghost btn-xs"
                                        wire:confirm="تعطیل «{{ $holiday->name }}» حذف شود؟"
                                        wire:click="deleteHoliday({{ $holiday->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="deleteHoliday" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endempty
        </div>
    </x-card>
</div>
