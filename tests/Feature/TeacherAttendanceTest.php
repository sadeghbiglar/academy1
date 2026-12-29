<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------

| حضور و غیاب اساتید (شماره 67)
|
| مدل جدید و مستقل از حضور دانش‌آموز: غیاب استاد نباید به غیاب دانش‌آموز
| گره بخورد، چون هر دو در یک جلسه اتفاق می‌افتند ولی مسئولیت و پیگیری
| متفاوتی دارند. گزارش کارکرد باید «ساعت حاضر» را کنار «ساعت تدریس‌شده»
| بدهد، چون حقوق از تفاوت این دو ساخته می‌شود.
*/

class TeacherAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /** جلسهٔ تاریخ‌دار برای یک دوره، با ساعت مشخص تا مدت قابل محاسبه باشد. */
    private function sessionFor(Course $course, string $date, int $minutes = 90): ClassSession
    {
        return ClassSession::factory()->create([
            'course_id' => $course->id,
            'session_date' => $date,
            'start_minute' => 10 * 60,
            'end_minute' => 10 * 60 + $minutes,
        ]);
    }

    private function mark(Teacher $teacher, ClassSession $session, AttendanceStatus $status): TeacherAttendance
    {
        return TeacherAttendance::factory()->create([
            'class_session_id' => $session->id,
            'teacher_id' => $teacher->id,
            'status' => $status,
        ]);
    }

    // ── مجوز ───────────────────────────────────────────────

    public function test_only_admin_and_deputy_can_record_teacher_attendance(): void
    {
        // ثبت حضور استاد مبنای ساعت کارکرد و حقوق است؛ دبیر نباید خودش
        // غیبت خودش را برای حقوق پاک کند
        foreach ([Role::Teacher, Role::Finance, Role::Reception, Role::Staff, Role::Student] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get('/teachers/attendance')
                ->assertForbidden();
        }

        foreach ([Role::Admin, Role::Deputy] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get('/teachers/attendance')
                ->assertOk();
        }
    }

    // ── ورقهٔ ثبت ──────────────────────────────────────────

    public function test_the_sheet_lists_only_the_sessions_of_the_picked_shamsi_date(): void
    {
        $teacher = Teacher::factory()->create(['first_name' => 'مریم', 'last_name' => 'قاسمی']);
        $course = Course::factory()->create(['teacher_id' => $teacher->id, 'title' => 'ریاضی پایه']);

        $otherTeacher = Teacher::factory()->create();
        $other = Course::factory()->create(['teacher_id' => $otherTeacher->id, 'title' => 'فیزیک پایه']);

        $this->sessionFor($course, '2026-10-20');
        $this->sessionFor($other, '2026-10-21');

        Livewire::actingAs($this->admin())
            ->test('pages::teachers.attendance')
            ->set('date', '2026-10-20')
            ->assertSee('ریاضی پایه')
            ->assertSee('مریم')
            ->assertDontSee('فیزیک پایه');
    }

    public function test_a_session_whose_course_has_no_teacher_is_not_on_the_sheet(): void
    {
        $course = Course::factory()->withoutTeacher()->create(['title' => 'کارگاه شیمی']);
        $this->sessionFor($course, '2026-10-20');

        // بدون استاد کسی نیست که حضورش ثبت شود؛ ردیف خالی فقط گیج‌کننده است
        Livewire::actingAs($this->admin())
            ->test('pages::teachers.attendance')
            ->set('date', '2026-10-20')
            ->assertDontSee('کارگاه شیمی');
    }

    public function test_saving_marks_the_teacher_of_each_session(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);
        $session = $this->sessionFor($course, '2026-10-20');

        Livewire::actingAs($this->admin())
            ->test('pages::teachers.attendance')
            ->set('date', '2026-10-20')
            ->set('statuses', [$session->id => AttendanceStatus::Absent->value])
            ->call('save')
            ->assertHasNoErrors();

        $row = TeacherAttendance::query()
            ->where('class_session_id', $session->id)
            ->where('teacher_id', $teacher->id)
            ->first();

        $this->assertNotNull($row, 'the teacher of the session should have an attendance row');
        $this->assertSame(AttendanceStatus::Absent, $row->status);
    }

    public function test_saving_twice_does_not_duplicate_rows(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);
        $session = $this->sessionFor($course, '2026-10-20');

        $component = Livewire::actingAs($this->admin())
            ->test('pages::teachers.attendance')
            ->set('date', '2026-10-20');

        $component->call('save');
        $component->call('save');

        $this->assertSame(1, TeacherAttendance::query()
            ->where('class_session_id', $session->id)
            ->where('teacher_id', $teacher->id)
            ->count());
    }

    public function test_existing_statuses_are_prefilled_so_editing_starts_from_the_record(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);
        $session = $this->sessionFor($course, '2026-10-20');
        $this->mark($teacher, $session, AttendanceStatus::Absent);

        $statuses = Livewire::actingAs($this->admin())
            ->test('pages::teachers.attendance')
            ->set('date', '2026-10-20')
            ->get('statuses');

        $this->assertSame([AttendanceStatus::Absent->value], array_values($statuses));
    }

    public function test_changing_the_date_drops_the_statuses_of_the_previous_day(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);
        $first = $this->sessionFor($course, '2026-10-20');
        $second = $this->sessionFor($course, '2026-10-21');

        $statuses = Livewire::actingAs($this->admin())
            ->test('pages::teachers.attendance')
            ->set('date', '2026-10-20')
            ->set('statuses', [$first->id => AttendanceStatus::Absent->value])
            ->set('date', '2026-10-21')
            ->get('statuses');

        // شناسهٔ جلسهٔ روزِ قبل نباید به فرم روزِ بعد بچسبد
        $this->assertArrayNotHasKey($first->id, $statuses);
        // روزِ جدید فقط جلسهٔ خودش را دارد، با پیش‌فرض «حاضر»
        $this->assertSame([$second->id => AttendanceStatus::Present->value], $statuses);
    }

    // ── گزارش ساعت کارکرد ──────────────────────────────────

    public function test_the_report_shows_attended_hours_next_to_taught_hours(): void
    {
        $teacher = Teacher::factory()->create(['first_name' => 'رضا', 'last_name' => 'کریمی']);
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);

        // جلسهٔ اول: دانش‌آموزان بوده‌اند (پس تدریس حساب می‌شود) ولی استاد غایب بوده
        $absent = $this->sessionFor($course, '2026-10-20', 90);
        Attendance::factory()->create(['class_session_id' => $absent->id]);
        $this->mark($teacher, $absent, AttendanceStatus::Absent);

        // جلسهٔ دوم: استاد هم حاضر بوده
        $present = $this->sessionFor($course, '2026-10-22', 90);
        Attendance::factory()->create(['class_session_id' => $present->id]);
        $this->mark($teacher, $present, AttendanceStatus::Present);

        $response = $this->actingAs(User::factory()->create(['role' => Role::Admin]))
            ->get('/reports/teacher-hours');

        $response->assertOk();
        $response->assertSee('رضا');
        $response->assertSee('۳٫۰۰'); // ساعت تدریس‌شده: دو جلسهٔ ۹۰ دقیقه‌ای
        $response->assertSee('۱٫۵۰'); // ساعت حاضر: فقط جلسه‌ای که استاد آمده
    }

    public function test_an_absent_teacher_contributes_no_attended_hours(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);
        $session = $this->sessionFor($course, '2026-10-20', 90);

        Attendance::factory()->create(['class_session_id' => $session->id]);
        $this->mark($teacher, $session, AttendanceStatus::Absent);

        $response = $this->actingAs(User::factory()->create(['role' => Role::Admin]))
            ->get('/reports/teacher-hours');

        $response->assertOk();
        $response->assertSee('۱٫۵۰'); // تدریس شده، چون کلاس برگزار شده
        $response->assertSee('۰٫۰۰'); // حاضر نشده، پس ساعت حاضر صفر است
    }

    public function test_the_shamsi_range_filter_also_excludes_attendance_outside_it(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);

        $inside = $this->sessionFor($course, '2026-10-20', 90);
        Attendance::factory()->create(['class_session_id' => $inside->id]);
        $this->mark($teacher, $inside, AttendanceStatus::Present);

        $outside = $this->sessionFor($course, '2026-12-01', 90);
        Attendance::factory()->create(['class_session_id' => $outside->id]);
        $this->mark($teacher, $outside, AttendanceStatus::Present);

        $from = jalali_date('2026-10-01');
        $to = jalali_date('2026-10-31');

        $response = $this->actingAs(User::factory()->create(['role' => Role::Admin]))
            ->get('/reports/teacher-hours?from='.urlencode($from).'&to='.urlencode($to));

        $response->assertOk();
        $response->assertSee('۱٫۵۰'); // فقط جلسهٔ داخل بازه، هم تدریس هم حاضر
        $response->assertDontSee('۳٫۰۰'); // جلسهٔ آذر بیرون بازه است
    }

    // ── نمایش در صفحهٔ استاد ───────────────────────────────

    public function test_the_teachers_page_shows_the_attendance_summary(): void
    {
        $teacher = Teacher::factory()->create();
        $course = Course::factory()->create(['teacher_id' => $teacher->id]);

        $absent = $this->sessionFor($course, '2026-10-20', 90);
        $this->mark($teacher, $absent, AttendanceStatus::Absent);

        $present = $this->sessionFor($course, '2026-10-22', 90);
        $this->mark($teacher, $present, AttendanceStatus::Present);

        Livewire::actingAs($this->admin())
            ->test('pages::teachers.index')
            ->call('viewTeacher', $teacher->id)
            ->assertSee('ساعت حاضر')
            ->assertSee(to_persian_digits(number_format(1.5, 2)));
    }

    public function test_a_teacher_without_any_recorded_attendance_shows_zero(): void
    {
        $teacher = Teacher::factory()->create();

        Livewire::actingAs($this->admin())
            ->test('pages::teachers.index')
            ->call('viewTeacher', $teacher->id)
            ->assertSee('ساعت حاضر')
            ->assertSee(to_persian_digits(number_format(0, 2)));
    }
}
