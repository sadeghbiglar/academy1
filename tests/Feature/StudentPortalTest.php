<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\GradeType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| نقش دانش‌آموز و پرتال شخصی (شماره 86)
|--------------------------------------------------------------------------|
| دانش‌آموز فقط پروندهٔ خودش را می‌بیند؛ تمام داده از student_idِ حسابِ ورود
| می‌آید نه از پارامتر URL. نشت داده بین دو دانش‌آموز خطای امنیتی است.
*/

class StudentPortalTest extends TestCase
{
    use RefreshDatabase;

    private function studentUser(Student $student): User
    {
        return User::factory()->student($student)->create();
    }

    public function test_a_student_role_only_sees_the_portal_profile_and_dashboard(): void
    {
        $user = $this->studentUser(Student::factory()->create());

        $this->assertSame(
            ['dashboard', 'my_portal', 'profile'],
            array_map(fn ($s) => $s->value, $user->role->sections()),
        );

        $this->actingAs($user)->get(route('portal.index'))->assertOk();

        foreach (['students.index', 'finance.index', 'teachers.index', 'users.index'] as $route) {
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }
    }

    public function test_students_see_only_their_own_grades_attendance_invoices_and_schedule(): void
    {
        $mine = Student::factory()->create(['first_name' => 'آرمان', 'last_name' => 'خودی']);
        $other = Student::factory()->create(['first_name' => 'بیگانه', 'last_name' => 'محرم']);
        $user = $this->studentUser($mine);

        $course = Course::factory()->create(['title' => 'برنامه‌نویسی']);
        $otherCourse = Course::factory()->create(['title' => 'دروس محرمانه']);

        CourseEnrollment::factory()->create([
            'student_id' => $mine->id, 'course_id' => $course->id, 'status' => EnrollmentStatus::Confirmed,
        ]);
        ClassSession::factory()->create(['course_id' => $course->id, 'room' => 'کلاس ۱۰۵']);
        ClassSession::factory()->create(['course_id' => $otherCourse->id, 'room' => 'اتاق ممنوعه']);

        Grade::record($mine, $course, GradeType::Final, 'امتحان من', 18, 20, $user);
        Grade::record($other, $otherCourse, GradeType::Final, 'نمره محرمانه', 19, 20, $user);

        $session = ClassSession::factory()->create(['course_id' => $course->id]);
        Attendance::factory()->create([
            'student_id' => $mine->id, 'class_session_id' => $session->id, 'status' => AttendanceStatus::Present,
        ]);
        Attendance::factory()->create([
            'student_id' => $other->id, 'class_session_id' => $session->id, 'status' => AttendanceStatus::Absent,
        ]);

        $invoice = Invoice::issue($mine, $course, 1_000_000);
        Payment::pay($invoice, 400_000, PaymentMethod::Cash, now()->toDateString(), null, $user);
        Invoice::issue($other, $otherCourse, 9_000_000);

        $html = $this->actingAs($user)
            ->get(route('portal.index'))
            ->assertOk()
            ->assertSee('برنامه‌نویسی')
            ->assertSee('امتحان من')
            ->assertSee('کلاس ۱۰۵')
            ->assertSee(to_persian_digits(number_format(600_000)))
            ->getContent();

        $this->assertStringNotContainsString('نمره محرمانه', $html);
        $this->assertStringNotContainsString('دروس محرمانه', $html);
        $this->assertStringNotContainsString('اتاق ممنوعه', $html);
        $this->assertStringNotContainsString(to_persian_digits(number_format(9_000_000)), $html);
    }

    public function test_a_student_account_without_a_linked_profile_cannot_open_the_portal(): void
    {
        $user = User::factory()->create(['role' => Role::Student, 'student_id' => null]);

        $this->actingAs($user)->get(route('portal.index'))->assertForbidden();
    }

    public function test_management_roles_and_guests_cannot_open_the_student_portal(): void
    {
        foreach ([Role::Admin, Role::SuperAdmin, Role::Teacher, Role::Finance, Role::Reception] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('portal.index'))
                ->assertForbidden();
        }

        auth()->logout();

        $this->get(route('portal.index'))->assertRedirect(route('login'));
    }

    public function test_an_admin_can_create_a_student_account_linked_to_a_profile(): void
    {
        $student = Student::factory()->create(['first_name' => 'مینا', 'last_name' => 'نمونه']);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::users.index')
            ->call('openCreate')
            ->set([
                'name' => 'میناگل',
                'email' => 'mina@academy.ir',
                'role' => Role::Student->value,
            ])
            ->call('saveUser')
            ->assertHasErrors(['student_id']);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::users.index')
            ->call('openCreate')
            ->set([
                'name' => 'میناگل',
                'email' => 'mina@academy.ir',
                'role' => Role::Student->value,
                'student_id' => $student->id,
            ])
            ->call('saveUser')
            ->assertHasNoErrors();

        $account = User::query()->where('email', 'mina@academy.ir')->sole();

        $this->assertSame($student->id, $account->student_id);
        $this->assertSame($student->id, $account->student->id);
        $this->assertTrue((bool) $account->must_change_password);
    }

    public function test_deleting_a_student_profile_keeps_the_account_without_a_broken_link(): void
    {
        $student = Student::factory()->create();
        $user = $this->studentUser($student);

        $student->delete();

        $this->assertModelExists($user);
        $this->assertNull($user->fresh()->student_id);
        $this->actingAs($user->fresh())->get(route('portal.index'))->assertForbidden();
    }
}
