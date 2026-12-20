{{--
    تاریخچهٔ تغییرات یک رکورد حساس (issue 62).

    $logs مجموعه‌ای از ActivityLog است. تاریخ و ساعت از خودِ مدل می‌آید
    (شمسی)؛ این view هیچ تبدیل تاریخی انجام نمی‌دهد و ارقام را هم مدل به
    فارسی تحویل داده است.

    فقط رویدادهای «ویرایش» و «حذف» ستون‌های قبل/بعد را نشان می‌دهند: «ایجاد»
    همان رکوردی است که صفحه خودش دارد و لیستِ کردنِ همهٔ ستون‌هایش تنها
    جدول را بلند می‌کند.
--}}
<div class="bg-base-100 rounded-box shadow p-4">
    <h3 class="font-bold mb-3">تاریخچهٔ تغییرات</h3>

    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>زمان</th>
                    <th>کاربر</th>
                    <th>رویداد</th>
                    <th>رکورد</th>
                    <th>تغییرات</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap text-xs">{{ $log->timeLabel() ?? '—' }}</td>
                        <td class="text-xs">{{ $log->userLabel() }}</td>
                        <td>
                            <span class="badge {{ $log->eventColor() }} badge-sm">
                                {{ $log->eventLabel() }}
                            </span>
                        </td>
                        <td class="text-xs">{{ $log->subjectLabel() }}</td>
                        <td class="text-xs">
                            @if ($log->event === \App\Models\ActivityLog::CREATED || $log->changes() === [])
                                <span class="opacity-60">—</span>
                            @else
                                <ul class="space-y-1">
                                    @foreach ($log->changes() as $change)
                                        <li>
                                            <span class="opacity-60">{{ $change['field'] }}:</span>
                                            @if ($change['before'] !== '—')
                                                از <span class="line-through opacity-60">{{ $change['before'] }}</span>
                                                به <span class="font-medium">{{ $change['after'] }}</span>
                                            @else
                                                <span class="font-medium">{{ $change['after'] }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </td>
                        {{-- IP لاتین است و نباید در متنِ راست‌به‌چپ برعکس دیده شود --}}
                        <td class="text-xs" dir="ltr">{{ $log->ipLabel() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center opacity-60 py-4">
                            رویدادی ثبت نشده است.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
