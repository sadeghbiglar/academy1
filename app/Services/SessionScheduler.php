<?php

namespace App\Services;

use App\Enums\SessionChangeType;
use App\Enums\WeekDay;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Room;
use App\Models\SessionChange;
use App\Models\User;
use App\Rules\ValidJalaliDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * جلسهٔ جبرانی، تغییر اتاق و تغییر زمان با ثبت تاریخچه (شماره 70).
 *
 * هر عملیات در تراکنش انجام می‌شود و یک ردیف SessionChange با «از/به» و
 * دلیل و کاربر می‌گذارد؛ تاریخ‌های ورودی و خروجی شمسی‌اند (R1) و فقط برای
 * ذخیره به میلادی تبدیل می‌شوند.
 */
class SessionScheduler
{
    public function __construct(private RoomAvailability $rooms = new RoomAvailability) {}

    /** جلسهٔ جبرانی تاریخ‌دار برای همان دوره می‌سازد. */
    public function makeup(
        Course $course,
        string $jalaliDate,
        string $startTime,
        string $endTime,
        ?Room $room,
        ?string $reason,
        ?User $by = null,
    ): ClassSession {
        $this->assertJalaliDate($jalaliDate);
        [$start, $end] = $this->minutes($startTime, $endTime);
        $date = miladi_date($jalaliDate);

        if ($room !== null) {
            $this->rooms->assertAvailable($room, $date, $start, $end);
        }

        return DB::transaction(function () use ($course, $date, $start, $end, $room, $reason, $by) {
            $session = ClassSession::create([
                'course_id' => $course->id,
                'week_number' => 1,
                'week_day' => WeekDay::fromDate(new \DateTimeImmutable($date)),
                'start_minute' => $start,
                'end_minute' => $end,
                'room' => $room?->name,
                'room_id' => $room?->id,
                'session_date' => $date,
                'is_makeup' => true,
                'notes' => $reason,
            ]);

            SessionChange::create([
                'class_session_id' => $session->id,
                'changed_by' => $by?->id,
                'type' => SessionChangeType::Makeup,
                'to_date' => $date,
                'to_start_minute' => $start,
                'to_end_minute' => $end,
                'to_room' => $room?->name,
                'reason' => $reason,
            ]);

            return $session->load(['course', 'roomRecord', 'changes.changedBy']);
        });
    }

    /** تغییر اتاق جلسه با دلیل الزامی و ثبت در تاریخچه. */
    public function changeRoom(
        ClassSession $session,
        ?Room $newRoom,
        string $reason,
        ?User $by = null,
    ): ClassSession {
        $reason = trim($reason);

        if (mb_strlen($reason) < 2) {
            throw ValidationException::withMessages(['reason' => 'دلیل تغییر اتاق را بنویسید.']);
        }

        if ($newRoom === null) {
            throw ValidationException::withMessages(['new_room_id' => 'اتاق تازه را انتخاب کنید.']);
        }

        $oldName = $session->roomName();

        if ((int) $session->room_id === (int) $newRoom->id) {
            throw ValidationException::withMessages(['new_room_id' => 'اتاق جدید با اتاق فعلی یکی است.']);
        }

        if ($session->session_date !== null) {
            $this->rooms->assertAvailable(
                $newRoom,
                $session->session_date->format('Y-m-d'),
                $session->start_minute,
                $session->end_minute,
                $session->id,
                'new_room_id',
            );
        } else {
            $this->rooms->assertWeeklyAvailable(
                $newRoom,
                $session->week_day,
                $session->start_minute,
                $session->end_minute,
                $session->id,
                'new_room_id',
            );
        }

        return DB::transaction(function () use ($session, $newRoom, $oldName, $reason, $by) {
            $session->update([
                'room_id' => $newRoom->id,
                'room' => $newRoom->name,
            ]);

            SessionChange::create([
                'class_session_id' => $session->id,
                'changed_by' => $by?->id,
                'type' => SessionChangeType::RoomChange,
                'from_room' => $oldName,
                'to_room' => $newRoom->name,
                'reason' => $reason,
            ]);

            return $session->fresh(['course', 'roomRecord', 'changes.changedBy']);
        });
    }

    /** جابه‌جایی تاریخ/ساعت جلسهٔ تاریخ‌دار (جبرانی) با ثبت تاریخچه. */
    public function reschedule(
        ClassSession $session,
        string $jalaliDate,
        string $startTime,
        string $endTime,
        ?Room $room,
        string $reason,
        ?User $by = null,
    ): ClassSession {
        if ($session->session_date === null) {
            throw ValidationException::withMessages([
                'session_date' => 'فقط جلسهٔ تاریخ‌دار (جبرانی) را می‌توان جابه‌جا کرد؛ الگوی هفتگی روز و ساعت ثابت دارد.',
            ]);
        }

        $reason = trim($reason);

        if (mb_strlen($reason) < 2) {
            throw ValidationException::withMessages(['reason' => 'دلیل جابه‌جایی را بنویسید.']);
        }

        $this->assertJalaliDate($jalaliDate);
        [$start, $end] = $this->minutes($startTime, $endTime);
        $date = miladi_date($jalaliDate);

        $targetRoom = $room ?? $session->room;

        if ($targetRoom !== null) {
            $this->rooms->assertAvailable($targetRoom, $date, $start, $end, $session->id);
        }

        return DB::transaction(function () use ($session, $date, $start, $end, $room, $reason, $by) {
            $from = [
                'from_date' => $session->session_date->format('Y-m-d'),
                'from_start_minute' => $session->start_minute,
                'from_end_minute' => $session->end_minute,
                'from_room' => $session->roomName(),
            ];

            $data = [
                'week_day' => WeekDay::fromDate(new \DateTimeImmutable($date)),
                'session_date' => $date,
                'start_minute' => $start,
                'end_minute' => $end,
            ];

            if ($room !== null) {
                $data['room_id'] = $room->id;
                $data['room'] = $room->name;
            }

            $session->update($data);

            SessionChange::create($from + [
                'class_session_id' => $session->id,
                'changed_by' => $by?->id,
                'type' => SessionChangeType::Reschedule,
                'to_date' => $date,
                'to_start_minute' => $start,
                'to_end_minute' => $end,
                'to_room' => $session->fresh()->roomName(),
                'reason' => $reason,
            ]);

            return $session->fresh(['course', 'roomRecord', 'changes.changedBy']);
        });
    }

    /** «۰۹:۳۰» یا «9:30» ← دقیقه از نیمه‌شب. */
    public static function parseTime(string $time): ?int
    {
        $time = trim(to_english_digits($time));

        if (! preg_match('/^(\d{1,2}):(\d{2})$/', $time, $matches)) {
            return null;
        }

        $hours = (int) $matches[1];
        $minutes = (int) $matches[2];

        if ($hours > 23 || $minutes > 59) {
            return null;
        }

        return $hours * 60 + $minutes;
    }

    private function assertJalaliDate(string $jalaliDate): void
    {
        if (! ValidJalaliDate::passes($jalaliDate)) {
            throw ValidationException::withMessages([
                'session_date' => 'تاریخ باید شمسی معتبر باشد؛ مثل ۱۴۰۵/۰۷/۰۱.',
            ]);
        }
    }

    /** @return array{0: int, 1: int} */
    private function minutes(string $startTime, string $endTime): array
    {
        $start = self::parseTime($startTime);
        $end = self::parseTime($endTime);

        if ($start === null || $end === null) {
            throw ValidationException::withMessages([
                'start_time' => 'ساعت را به شکل ۰۹:۳۰ وارد کنید.',
            ]);
        }

        if ($end <= $start) {
            throw ValidationException::withMessages([
                'end_time' => 'ساعت پایان باید بعد از ساعت شروع باشد.',
            ]);
        }

        return [$start, $end];
    }
}
