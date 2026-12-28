<?php

namespace Tests\Feature;

use App\Enums\ConflictType;
use App\Enums\Role;
use App\Enums\SessionChangeType;
use App\Enums\WeekDay;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Room;
use App\Models\SessionChange;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ConflictDetector;
use App\Services\SessionScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| جلسهٔ جبرانی، تغییر اتاق/زمان و اتاق‌های دارای گنجایش (شماره 70)
|--------------------------------------------------------------------------|
| تاریخ شمسی ورودی و میلادیِ ذخیره؛ اتاق با گنجایش و تعارض هم‌زمانی؛ هر
| تغییر یک ردیف SessionChange با از/به و دلیل و کاربر می‌گذارد.
*/

class SessionSchedulingTest extends TestCase
{
    use RefreshDatabase;

    private function course(string $startsAt = '2026-09-01', int $capacity = 20): Course
    {
        return Course::factory()->create(['starts_at' => $startsAt, 'capacity' => $capacity]);
    }

    private function room(string $name = 'اتاق ۱', int $capacity = 30): Room
    {
        return Room::create(['name' => $name, 'capacity' => $capacity]);
    }

    private function weeklySession(Course $course, WeekDay $day, int $start, int $end, ?Room $room = null): ClassSession
    {
        return ClassSession::create([
            'course_id' => $course->id,
            'week_number' => 1,
            'week_day' => $day,
            'start_minute' => $start,
            'end_minute' => $end,
            'room' => $room?->name,
            'room_id' => $room?->id,
        ]);
    }

    public function test_page_access_roles(): void
    {
        foreach ([Role::Admin, Role::Deputy, Role::Teacher] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('schedule.sessions'))
                ->assertOk();
        }

        foreach ([Role::Staff, Role::Reception, Role::Finance] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('schedule.sessions'))
                ->assertForbidden();
        }

        auth()->logout();
        $this->get(route('schedule.sessions'))->assertRedirect(route('login'));
    }

    public function test_a_makeup_session_is_created_with_a_jalali_date_and_history_row(): void
    {
        $admin = User::factory()->admin()->create();
        $course = $this->course();
        $room = $this->room('اتاق ۲', 25);
        $date = miladi_date('1405/07/12'); // دوشنبه

        $this->actingAs($admin);

        Livewire::test('pages::schedule.sessions.index')
            ->set('courseFilter', (string) $course->id)
            ->call('openMakeup')
            ->set('makeup_date', '۱۴۰۵/۰۷/۱۲')
            ->set('makeup_start', '16:00')
            ->set('makeup_end', '17:30')
            ->set('makeup_room_id', (string) $room->id)
            ->set('makeup_reason', 'جبران تعطیل رسمی')
            ->call('saveMakeup')
            ->assertHasNoErrors()
            ->assertSet('showMakeupModal', false);

        $session = ClassSession::query()->where('is_makeup', true)->sole();

        $this->assertSame($course->id, $session->course_id);
        $this->assertSame($date, $session->session_date->format('Y-m-d'));
        $this->assertSame('۱۶:۰۰–۱۷:۳۰', to_persian_digits($session->timeRangeLabel()));
        $this->assertSame(960, $session->start_minute);
        $this->assertSame(1050, $session->end_minute);
        $this->assertSame(WeekDay::fromDate(new \DateTimeImmutable($date)), $session->week_day);
        $this->assertSame($room->id, $session->room_id);
        $this->assertSame('1405/07/12', jalali_date($session->session_date));

        $change = SessionChange::query()->sole();
        $this->assertSame(SessionChangeType::Makeup, $change->type);
        $this->assertSame($session->id, $change->class_session_id);
        $this->assertSame('1405/07/12', jalali_date($change->to_date));
        $this->assertSame(960, $change->to_start_minute);
        $this->assertSame('اتاق ۲', $change->to_room);
        $this->assertSame('جبران تعطیل رسمی', $change->reason);
        $this->assertSame($admin->id, $change->changed_by);
    }

    public function test_makeup_rejects_bad_jalali_date_and_reversed_time(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $course = $this->course();

        Livewire::test('pages::schedule.sessions.index')
            ->set('courseFilter', (string) $course->id)
            ->call('openMakeup')
            ->set('makeup_date', '2026-10-04')
            ->call('saveMakeup')
            ->assertSet('formError', fn (string $error) => str_contains($error, 'شمسی'));

        Livewire::test('pages::schedule.sessions.index')
            ->set('courseFilter', (string) $course->id)
            ->call('openMakeup')
            ->set('makeup_date', '۱۴۰۵/۰۷/۱۲')
            ->set('makeup_start', '11:00')
            ->set('makeup_end', '10:00')
            ->call('saveMakeup')
            ->assertSet('formError', fn (string $error) => str_contains($error, 'پایان'));

        $this->assertDatabaseCount('class_sessions', 0);
        $this->assertDatabaseCount('session_changes', 0);
    }

    public function test_room_conflict_on_the_same_date_is_rejected_for_weekly_and_dated_sessions(): void
    {
        $course = $this->course();
        $other = $this->course();
        $room = $this->room('اتاق ۳');

        // کلاس هفتگی شنبه ۹ تا ۱۰ در اتاق ۳
        $this->weeklySession($other, WeekDay::Saturday, 9 * 60, 10 * 60, $room);

        // ۱۴۰۵/۰۷/۱۱ = 2026-10-03 شنبه است
        $saturday = miladi_date('1405/07/11');
        $this->assertSame(WeekDay::Saturday, WeekDay::fromDate(new \DateTimeImmutable($saturday)));

        $scheduler = app(SessionScheduler::class);

        try {
            $scheduler->makeup($course, '1405/07/11', '09:30', '10:30', $room, null);
            $this->fail('انتظار خطای تعارض اتاق می‌رفت.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('پر است', collect($exception->errors())->flatten()->first());
        }

        // ساعت غیرهم‌پوشان مشکلی ندارد
        $session = $scheduler->makeup($course, '1405/07/11', '11:00', '12:00', $room, null);
        $this->assertSame($room->id, $session->room_id);

        // جلسهٔ تاریخ‌دار دیگر در همان اتاق و همان ساعت رد می‌شود
        $this->expectException(ValidationException::class);
        $scheduler->makeup($course, '1405/07/11', '11:30', '12:30', $room, null);
    }

    public function test_room_capacity_must_cover_the_course_capacity(): void
    {
        $small = $this->room('اتاق کوچک', 5);
        $course = $this->course('2026-09-01', 20);

        $this->expectException(ValidationException::class);

        $this->weeklySession($course, WeekDay::Saturday, 9 * 60, 10 * 60, $small);
    }

    public function test_unlimited_room_capacity_accepts_any_course(): void
    {
        $hall = $this->room('سالن', 0);
        $course = $this->course('2026-09-01', 200);

        $session = $this->weeklySession($course, WeekDay::Saturday, 9 * 60, 10 * 60, $hall);

        $this->assertSame($hall->id, $session->room_id);
        $this->assertTrue($hall->fits(500));
    }

    public function test_changing_room_requires_reason_checks_conflicts_and_logs_history(): void
    {
        $admin = User::factory()->admin()->create();
        $course = $this->course();
        $roomA = $this->room('اتاق الف');
        $roomB = $this->room('اتاق ب');
        $busy = $this->room('اتاق پر');

        $session = $this->weeklySession($course, WeekDay::Saturday, 9 * 60, 10 * 60, $roomA);
        $this->weeklySession($this->course(), WeekDay::Saturday, 9 * 60, 10 * 60, $busy);

        $scheduler = app(SessionScheduler::class);

        // دلیل کوتاه/خالی رد می‌شود
        try {
            $scheduler->changeRoom($session, $roomB, ' ', $admin);
            $this->fail('دلیل خالی باید رد شود.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }

        // اتاق پر تداخل دارد
        try {
            $scheduler->changeRoom($session, $busy, 'جابه‌جایی', $admin);
            $this->fail('اتاق پر باید رد شود.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('new_room_id', $exception->errors());
        }

        // اتاق خالی: انجام و ثبت تاریخچه
        $scheduler->changeRoom($session, $roomB, 'تخریب اتاق قبلی', $admin);

        $session->refresh();
        $this->assertSame($roomB->id, $session->room_id);
        $this->assertSame('اتاق ب', $session->room);

        $change = SessionChange::query()->sole();
        $this->assertSame(SessionChangeType::RoomChange, $change->type);
        $this->assertSame('اتاق الف', $change->from_room);
        $this->assertSame('اتاق ب', $change->to_room);
        $this->assertSame('تخریب اتاق قبلی', $change->reason);
        $this->assertSame($admin->id, $change->changed_by);
    }

    public function test_reschedule_moves_a_dated_session_and_records_from_and_to(): void
    {
        $admin = User::factory()->admin()->create();
        $course = $this->course();
        $room = $this->room('اتاق ۴');

        $this->actingAs($admin);
        $session = app(SessionScheduler::class)->makeup($course, '1405/07/10', '09:00', '10:30', $room, null, $admin);

        Livewire::test('pages::schedule.sessions.index')
            ->set('courseFilter', (string) $course->id)
            ->call('openReschedule', $session->id)
            ->assertSet('reschedule_date', '1405/07/10')
            ->set('reschedule_date', '۱۴۰۵/۰۷/۱۲')
            ->set('reschedule_start', '14:00')
            ->set('reschedule_end', '15:30')
            ->set('reschedule_reason', 'تعطیلی سالن')
            ->call('saveReschedule')
            ->assertHasNoErrors()
            ->assertSet('showRescheduleModal', false);

        $session->refresh();
        $this->assertSame(miladi_date('1405/07/12'), $session->session_date->format('Y-m-d'));
        $this->assertSame(840, $session->start_minute);
        $this->assertSame(930, $session->end_minute);
        $this->assertSame(WeekDay::fromDate(new \DateTimeImmutable(miladi_date('1405/07/12'))), $session->week_day);

        $reschedule = SessionChange::query()->where('type', SessionChangeType::Reschedule->value)->sole();
        $this->assertSame(miladi_date('1405/07/10'), $reschedule->from_date->format('Y-m-d'));
        $this->assertSame('1405/07/12', jalali_date($reschedule->to_date));
        $this->assertSame(540, $reschedule->from_start_minute);
        $this->assertSame(840, $reschedule->to_start_minute);
        $this->assertSame('تعطیلی سالن', $reschedule->reason);
    }

    public function test_weekly_session_cannot_be_rescheduled_but_gets_a_clear_message(): void
    {
        $course = $this->course();
        $session = $this->weeklySession($course, WeekDay::Saturday, 9 * 60, 10 * 60);

        $this->expectException(ValidationException::class);
        app(SessionScheduler::class)->reschedule($session, '1405/07/12', '09:00', '10:00', null, 'جابه‌جایی');
    }

    public function test_conflict_detector_uses_room_id_even_when_legacy_room_text_is_empty(): void
    {
        $room = $this->room('اتاق مشترک');
        $first = $this->course('2026-09-01');
        $second = $this->course('2026-09-01');

        ClassSession::create([
            'course_id' => $first->id, 'week_number' => 1, 'week_day' => WeekDay::Saturday,
            'start_minute' => 9 * 60, 'end_minute' => 10 * 60, 'room_id' => $room->id, 'room' => null,
        ]);
        ClassSession::create([
            'course_id' => $second->id, 'week_number' => 1, 'week_day' => WeekDay::Saturday,
            'start_minute' => 9 * 60 + 30, 'end_minute' => 10 * 60 + 30, 'room_id' => $room->id, 'room' => null,
        ]);

        $saturday = miladi_date('1405/07/11');
        $conflicts = app(ConflictDetector::class)->detect($saturday, $saturday)
            ->where('type', ConflictType::Room);

        $this->assertCount(1, $conflicts);
        $this->assertStringContainsString('اتاق مشترک', $conflicts->first()['message']);
    }

    public function test_admin_manages_rooms_and_teacher_cannot(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test('pages::schedule.sessions.index')
            ->call('openRoomModal')
            ->set('room_name', 'آزمایشگاه')
            ->set('room_capacity', '18')
            ->set('room_location', 'طبقهٔ دوم')
            ->call('saveRoom')
            ->assertHasNoErrors()
            ->assertSet('showRoomModal', false);

        $room = Room::query()->where('name', 'آزمایشگاه')->sole();
        $this->assertSame(18, $room->capacity);

        Livewire::actingAs($admin)
            ->test('pages::schedule.sessions.index')
            ->call('toggleRoom', $room->id);

        $this->assertFalse($room->fresh()->is_active);

        $teacher = User::factory()->role(Role::Teacher)->create(['teacher_id' => Teacher::factory()->create()->id]);

        Livewire::actingAs($teacher)
            ->test('pages::schedule.sessions.index')
            ->assertDontSee('اتاق تازه')
            ->call('openRoomModal')
            ->assertForbidden();
    }

    public function test_teacher_sees_only_own_courses_and_cannot_touch_others(): void
    {
        $own = Teacher::factory()->create();
        $other = Teacher::factory()->create();
        $ownCourse = Course::factory()->create(['teacher_id' => $own->id, 'title' => 'دورهٔ خودم']);
        $otherCourse = Course::factory()->create(['teacher_id' => $other->id, 'title' => 'دورهٔ دیگری']);
        $otherSession = $this->weeklySession($otherCourse, WeekDay::Saturday, 9 * 60, 10 * 60);

        $teacher = User::factory()->role(Role::Teacher)->create(['teacher_id' => $own->id]);

        Livewire::actingAs($teacher)
            ->test('pages::schedule.sessions.index')
            ->assertSee('دورهٔ خودم')
            ->assertDontSee('دورهٔ دیگری')
            ->set('courseFilter', (string) $otherCourse->id)
            ->call('saveRoomChange')
            ->assertForbidden();

        $this->assertDatabaseCount('session_changes', 0);
        $this->assertNotNull($otherSession->fresh());
    }
}
