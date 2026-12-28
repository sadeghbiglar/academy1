<?php

namespace App\Services;

use App\Enums\WeekDay;
use App\Models\ClassSession;
use App\Models\Room;
use App\Support\ClassOccurrence;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * بررسی در دسترس بودن اتاق (شماره 70).
 *
 * دو مسیر دارد: جلسهٔ تاریخ‌دار (جبرانی) روی یک روز مشخص با تقویم واقعی
 * سنجیده می‌شود تا کلاس‌های هفتگیِ همان روز هم دیده شوند؛ جلسهٔ هفتگی بدون
 * تاریخ با جلسه‌های هفتگیِ همان روز هفته سنجیده می‌شود. اتاق با room_id یا
 * رشتهٔ قدیمی room (هم‌نام) تطبیق داده می‌شود تا داده‌های پیش از مهاجرت هم
 * تداخل‌شان دیده شود.
 */
class RoomAvailability
{
    public function __construct(private CalendarBuilder $calendar = new CalendarBuilder) {}

    /**
     * تعارض‌های اتاق در یک روز مشخص برای بازهٔ [start, end].
     *
     * @return Collection<int, ClassOccurrence>
     */
    public function conflictsOnDate(
        Room $room,
        string $date,
        int $start,
        int $end,
        ?int $ignoreSessionId = null,
    ): Collection {
        return $this->calendar->forRange($date, $date)
            ->filter(fn (ClassOccurrence $occurrence) => $this->sameRoom($occurrence->session, $room)
                && $occurrence->session->id !== $ignoreSessionId
                && $occurrence->startMinute() <= $end
                && $start <= $occurrence->endMinute())
            ->values();
    }

    /**
     * تعارض‌های یک الگوی هفتگی با بقیهٔ جلسه‌های هفتگیِ همان روز هفته.
     *
     * @return Collection<int, ClassSession>
     */
    public function weeklyConflicts(
        Room $room,
        WeekDay $weekDay,
        int $start,
        int $end,
        ?int $ignoreSessionId = null,
    ): Collection {
        return ClassSession::query()
            ->with('course')
            ->whereNull('session_date')
            ->where('week_day', $weekDay->value)
            ->where('start_minute', '<=', $end)
            ->where('end_minute', '>=', $start)
            ->when($ignoreSessionId !== null, fn ($query) => $query->whereKeyNot($ignoreSessionId))
            ->get()
            ->filter(fn (ClassSession $session) => $this->sameRoom($session, $room))
            ->values();
    }

    /** اگر تعارضی بود، ValidationException با پیام فارسیِ قایل‌فهم پرتاب می‌کند. */
    public function assertAvailable(
        Room $room,
        string $date,
        int $start,
        int $end,
        ?int $ignoreSessionId = null,
        string $attribute = 'session_date',
    ): void {
        $conflict = $this->conflictsOnDate($room, $date, $start, $end, $ignoreSessionId)->first();

        if ($conflict !== null) {
            throw ValidationException::withMessages([
                $attribute => sprintf(
                    'اتاق «%s» در تاریخ %s ساعت %s میزبان کلاس «%s» است؛ این زمان پر است.',
                    $room->name,
                    to_persian_digits(jalali_date($date)),
                    to_persian_digits(sprintf('%02d:%02d–%02d:%02d', intdiv($start, 60), $start % 60, intdiv($end, 60), $end % 60)),
                    $conflict->title(),
                ),
            ]);
        }
    }

    public function assertWeeklyAvailable(
        Room $room,
        WeekDay $weekDay,
        int $start,
        int $end,
        ?int $ignoreSessionId = null,
        string $attribute = 'room_id',
    ): void {
        $conflict = $this->weeklyConflicts($room, $weekDay, $start, $end, $ignoreSessionId)->first();

        if ($conflict !== null) {
            throw ValidationException::withMessages([
                $attribute => sprintf(
                    'اتاق «%s» %s‌ها ساعت %s میزبان کلاس «%s» است؛ این زمان پر است.',
                    $room->name,
                    $weekDay->label(),
                    to_persian_digits(sprintf('%02d:%02d–%02d:%02d', intdiv($start, 60), $start % 60, intdiv($end, 60), $end % 60)),
                    $conflict->course?->title ?? '—',
                ),
            ]);
        }
    }

    /** تطبیق اتاق: room_id مساوی، یا (در نبود room_id) نام قدیمیِ هم‌نام. */
    private function sameRoom(?ClassSession $session, Room $room): bool
    {
        if ($session === null) {
            return false;
        }

        if ($session->room_id !== null) {
            return (int) $session->room_id === (int) $room->id;
        }

        $legacy = $session->room;

        return $legacy !== null && trim($legacy) === trim($room->name);
    }
}
