<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\FollowUpAction;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AttendanceFollowUp;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceFollowUpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| پیگیری غیبت‌های زیر آستانه و ثبت اقدام (شماره 95)
|--------------------------------------------------------------------------|
| فهرست از AttendanceThreshold و درصد واقعی حضور می‌آید؛ اقدام با یادداشت و
| تاریخ شمسی ثبت می‌شود؛ دبیر فقط دورهٔ خودش را می‌بیند و برای آن ثبت می‌کند.
*/

class AttendanceFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private function student(string $first = 'علی', string $last = 'احمدی'): Student
    {
        return Student::factory()->create(['first_name' => $first, 'last_name' => $last]);
    }

    private function enroll(Student $student, Course $course): void
    {
        CourseEnrollment::factory()->confirmed()->create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'final_fee' => $course->fee,
            'enrolled_at' => '2026-09-01',
        ]);
    }

    /** @param array<int, AttendanceStatus> $statuses */
    private function attendance(Course $course, Student $student, array $statuses): void
    {
        foreach ($statuses as $status) {
            $session = ClassSession::factory()->create(['course_id' => $course->id, 'session_date' => '2026-09-10']);
            Attendance::factory()->create([
                'class_session_id' => $session->id,
                'student_id' => $student->id,
                'status' => $status->value,
            ]);
        }
    }

    public function test_page_lists_only_students_below_threshold_with_rate_absences_and_level(): void
    {
        $course = Course::factory()->create();
        $weak = $this->student('رضا', 'کم‌حضور');
        $good = $this->student('زهرا', 'خوب');
        $this->enroll($weak, $course);
        $this->enroll($good, $course);

        // ۲ غایب از ۴ جلسه = ۵۰٪ (زیر آستانهٔ بحرانی ۶۵)
        $this->attendance($course, $weak, [
            AttendanceStatus::Present, AttendanceStatus::Absent,
            AttendanceStatus::Absent, AttendanceStatus::Late,
        ]);
        $this->attendance($course, $good, [AttendanceStatus::Present, AttendanceStatus::Present]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::attendance.follow-ups')
            ->assertSee('رضا کم‌حضور')
            ->assertSee($course->title)
            ->assertSee('۵۰٪')
            ->assertSee('۲ جلسه')
            ->assertSee('غیبت بیش از حد')
            ->assertSee('بدون اقدام')
            ->assertDontSee('زهرا خوب')
            ->assertSee('۱ مورد نیازمند پیگیری');
    }

    public function test_follow_up_is_recorded_with_shamsi_date_and_shows_in_last_action_and_history(): void
    {
        $course = Course::factory()->create();
        $student = $this->student();
        $this->enroll($student, $course);
        $this->attendance($course, $student, [AttendanceStatus::Absent, AttendanceStatus::Present]);

        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test('pages::attendance.follow-ups')
            ->call('openFollowUp', $student->id, $course->id)
            ->set('actionType', FollowUpAction::Call->value)
            ->set('followedUp', '۱۴۰۵/۰۷/۱۰')
            ->set('note', 'با مادر دانش‌آموز تماس گرفته شد و قرار شد هفتهٔ آینده حاضر شود.')
            ->call('saveFollowUp')
            ->assertHasNoErrors()
            ->assertSee('تماس تلفنی')
            ->assertSee('۱۴۰۵/۰۷/۱۰');

        $followUp = AttendanceFollowUp::query()->sole();
        $this->assertSame($student->id, $followUp->student_id);
        $this->assertSame($course->id, $followUp->course_id);
        $this->assertSame($admin->id, $followUp->created_by);
        $this->assertSame(FollowUpAction::Call, $followUp->action_type);
        $this->assertSame('2026-10-02', $followUp->followed_up_at->toDateString());
        $this->assertSame('با مادر دانش‌آموز تماس گرفته شد و قرار شد هفتهٔ آینده حاضر شود.', $followUp->note);

        $log = ActivityLog::query()->where('event', 'created')->sole();
        $this->assertSame('تماس تلفنی', $log->after['action']);
        $this->assertSame('1405/07/10', $log->after['followed_up_at']);

        // تاریخچه در مودال
        Livewire::actingAs($admin)
            ->test('pages::attendance.follow-ups')
            ->call('openHistory', $student->id, $course->id)
            ->assertSee('با مادر دانش‌آموز تماس گرفته شد');
    }

    public function test_follow_up_validation_rejects_empty_note_invalid_date_future_date_and_unknown_action(): void
    {
        $course = Course::factory()->create();
        $student = $this->student();
        $this->enroll($student, $course);
        $this->attendance($course, $student, [AttendanceStatus::Absent]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::attendance.follow-ups')
            ->call('openFollowUp', $student->id, $course->id)
            ->set('note', '')
            ->set('followedUp', '2026-10-04')
            ->set('actionType', 'nope')
            ->call('saveFollowUp')
            ->assertHasErrors(['note', 'followedUp', 'actionType']);

        Livewire::test('pages::attendance.follow-ups')
            ->call('openFollowUp', $student->id, $course->id)
            ->set('followedUp', to_persian_digits(jalali_date(today()->addDay())))
            ->set('note', 'اقدام در آینده')
            ->call('saveFollowUp')
            ->assertHasErrors(['followedUp']);

        $this->assertDatabaseCount('attendance_follow_ups', 0);
    }

    public function test_history_shows_all_actions_newest_first_including_general_ones(): void
    {
        $course = Course::factory()->create();
        $student = $this->student();
        $this->enroll($student, $course);
        $admin = User::factory()->admin()->create();

        AttendanceFollowUp::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'created_by' => $admin->id,
            'action_type' => FollowUpAction::Call,
            'note' => 'اقدام قدیمی',
            'followed_up_at' => '2026-09-01',
        ]);
        AttendanceFollowUp::create([
            'student_id' => $student->id,
            'course_id' => null,
            'created_by' => $admin->id,
            'action_type' => FollowUpAction::Warning,
            'note' => 'اخطار عمومی تازه',
            'followed_up_at' => '2026-09-20',
        ]);

        Livewire::actingAs($admin)
            ->test('pages::attendance.follow-ups')
            ->call('openHistory', $student->id, $course->id)
            ->assertSee('اخطار عمومی تازه')
            ->assertSee('اقدام قدیمی')
            ->assertSee('تماس تلفنی')
            ->assertSee('اخطار کتبی')
            ->assertSee('عمومی');

        $history = app(AttendanceFollowUpService::class)
            ->history($student, $course)
            ->pluck('note')
            ->all();
        $this->assertSame(['اخطار عمومی تازه', 'اقدام قدیمی'], $history);
    }

    public function test_teacher_sees_and_records_only_for_own_courses(): void
    {
        $teacher = Teacher::factory()->create();
        $mine = Course::factory()->create(['teacher_id' => $teacher->id]);
        $other = Course::factory()->create(['teacher_id' => Teacher::factory()->create()->id]);

        $ownStudent = $this->student('علی', 'کلاس‌خودم');
        $otherStudent = $this->student('سارا', 'کلاس‌دیگر');
        $this->enroll($ownStudent, $mine);
        $this->enroll($otherStudent, $other);
        $this->attendance($mine, $ownStudent, [AttendanceStatus::Absent, AttendanceStatus::Absent]);
        $this->attendance($other, $otherStudent, [AttendanceStatus::Absent, AttendanceStatus::Absent]);

        $teacherUser = User::factory()->role(Role::Teacher)->create(['teacher_id' => $teacher->id]);

        Livewire::actingAs($teacherUser)
            ->test('pages::attendance.follow-ups')
            ->assertSee('علی کلاس‌خودم')
            ->assertDontSee('سارا کلاس‌دیگر');

        // ثبت برای دورهٔ خودش مجاز است
        Livewire::actingAs($teacherUser)
            ->test('pages::attendance.follow-ups')
            ->call('openFollowUp', $ownStudent->id, $mine->id)
            ->set('followedUp', to_persian_digits(jalali_date(today())))
            ->set('note', 'تماس با سرپرست توسط دبیر')
            ->call('saveFollowUp')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('attendance_follow_ups', 1);

        // ثبت برای دورهٔ دیگر ۴۰۳ است، نه فقط پنهان‌شدن دکمه
        Livewire::actingAs($teacherUser)
            ->test('pages::attendance.follow-ups')
            ->call('openFollowUp', $otherStudent->id, $other->id)
            ->set('followedUp', to_persian_digits(jalali_date(today())))
            ->set('note', 'نباید ثبت شود')
            ->call('saveFollowUp')
            ->assertForbidden();

        $this->assertDatabaseCount('attendance_follow_ups', 1);
    }

    public function test_roles_guard_the_page_and_attendance_link(): void
    {
        foreach ([Role::Admin, Role::SuperAdmin, Role::Deputy, Role::Teacher] as $role) {
            $user = $role === Role::Teacher
                ? User::factory()->role($role)->create(['teacher_id' => Teacher::factory()->create()->id])
                : User::factory()->role($role)->create();

            $this->actingAs($user)->get(route('attendance.follow-ups'))->assertOk();
        }

        foreach ([Role::Finance, Role::Reception, Role::Staff, Role::Student] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('attendance.follow-ups'))
                ->assertForbidden();
        }

        $this->actingAs(User::factory()->role(Role::Teacher)->create(['teacher_id' => Teacher::factory()->create()->id]))
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertSee(route('attendance.follow-ups'));

        $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->get(route('attendance.index'))
            ->assertForbidden();

        auth()->logout();
        $this->get(route('attendance.follow-ups'))->assertRedirect(route('login'));
    }

    public function test_course_filter_and_search_narrow_the_list(): void
    {
        $c1 = Course::factory()->create();
        $c2 = Course::factory()->create();
        $ali = $this->student('علی', 'احمدی');
        $sara = $this->student('سارا', 'رضایی');
        $this->enroll($ali, $c1);
        $this->enroll($sara, $c2);
        $this->attendance($c1, $ali, [AttendanceStatus::Absent]);
        $this->attendance($c2, $sara, [AttendanceStatus::Absent]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::attendance.follow-ups')
            ->assertSee('علی احمدی')
            ->assertSee('سارا رضایی')
            ->set('courseId', $c1->id)
            ->assertSee('علی احمدی')
            ->assertDontSee('سارا رضایی')
            ->set('courseId', null)
            ->set('search', 'رضایی')
            ->assertSee('سارا رضایی')
            ->assertDontSee('علی احمدی');
    }
}
