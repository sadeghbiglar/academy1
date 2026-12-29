<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| لیست کلاسی دوره / روستر (شماره 93)
|--------------------------------------------------------------------------|
| صفحهٔ روستر با جست‌وجو و فیلتر وضعیت، ترتیب پایدار بر اساس نام خانوادگی،
| خروجی CSV با BOM، نمای چاپی، PDF و محدودیت دبیر به دورهٔ خودش.
*/

class CourseRosterTest extends TestCase
{
    use RefreshDatabase;

    private function student(string $first, string $last, array $extra = []): Student
    {
        return Student::factory()->create(array_merge([
            'first_name' => $first,
            'last_name' => $last,
            'mobile' => '09120000000',
            'guardian_name' => 'ولی احمدی',
            'guardian_mobile' => '09121111111',
        ], $extra));
    }

    private function enroll(Student $student, Course $course, EnrollmentStatus $status = EnrollmentStatus::Confirmed): CourseEnrollment
    {
        return CourseEnrollment::factory()->create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'status' => $status,
            'final_fee' => $course->fee,
            'confirmed_at' => $status === EnrollmentStatus::Confirmed ? now() : null,
            'enrolled_at' => '2026-09-01',
        ]);
    }

    public function test_admin_sees_confirmed_roster_sorted_by_last_name_with_contact_and_attendance(): void
    {
        $course = Course::factory()->create();
        $zahra = $this->student('زهرا', 'کریمی', ['national_code' => '0499370899', 'mobile' => '09123334444', 'guardian_mobile' => '09125556666']);
        $ali = $this->student('علی', 'احمدی', ['national_code' => '1234567891']);
        $pending = $this->student('سارا', 'رضایی');

        $this->enroll($zahra, $course);
        $this->enroll($ali, $course);
        $this->enroll($pending, $course, EnrollmentStatus::Pending);

        $session = ClassSession::factory()->create(['course_id' => $course->id]);
        Attendance::factory()->create(['class_session_id' => $session->id, 'student_id' => $ali->id, 'status' => AttendanceStatus::Present->value]);
        Attendance::factory()->create(['class_session_id' => $session->id, 'student_id' => $zahra->id, 'status' => AttendanceStatus::Absent->value]);

        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test('pages::courses.roster', ['course' => $course])
            ->assertSeeInOrder(['علی احمدی', 'زهرا کریمی'])
            ->assertSee('۱۲۳۴۵۶۷۸۹۱')
            ->assertSee('۰۹۱۲۰۰۰۰۰۰۰')
            ->assertSee('ولی احمدی')
            ->assertSee('۰۹۱۲۱۱۱۱۱۱۱')
            ->assertSee('قطعی')
            ->assertSee('۱۰۰٪')
            ->assertSee('۰٪')
            ->assertDontSee('سارا رضایی');
    }

    public function test_status_filter_and_search_limit_the_roster(): void
    {
        $course = Course::factory()->create();
        $ali = $this->student('علی', 'احمدی', ['national_code' => '1234567891']);
        $sara = $this->student('سارا', 'رضایی', ['national_code' => '0084575948']);
        $this->enroll($ali, $course);
        $this->enroll($sara, $course, EnrollmentStatus::Pending);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::courses.roster', ['course' => $course])
            ->set('status', 'pending')
            ->assertSee('سارا رضایی')
            ->assertDontSee('علی احمدی')
            ->set('status', 'all')
            ->set('search', '۱۲۳۴۵۶۷۸۹۱')
            ->assertSee('علی احمدی');
    }

    public function test_search_matches_name_national_id_and_guardian_mobile(): void
    {
        $course = Course::factory()->create();
        $ali = $this->student('علی', 'احمدی', ['national_code' => '1234567891']);
        $sara = $this->student('سارا', 'رضایی', ['guardian_mobile' => '09359998877', 'guardian_name' => 'حسن رضایی']);
        $this->enroll($ali, $course);
        $this->enroll($sara, $course);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::courses.roster', ['course' => $course])
            ->set('search', 'احمدی')
            ->assertSee('علی احمدی')
            ->assertDontSee('سارا رضایی')
            ->set('search', '1234567891')
            ->assertSee('علی احمدی')
            ->assertDontSee('سارا رضایی')
            ->set('search', '09359998877')
            ->assertSee('سارا رضایی')
            ->assertDontSee('علی احمدی');
    }

    public function test_csv_export_has_bom_persian_headers_shamsi_date_and_rows(): void
    {
        $course = Course::factory()->create();
        $ali = $this->student('علی', 'احمدی');
        $sara = $this->student('سارا', 'رضایی');
        $this->enroll($ali, $course);
        $this->enroll($sara, $course, EnrollmentStatus::Pending);

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('courses.roster.csv', $course));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.csv', (string) $response->headers->get('Content-Disposition'));

        $content = file_get_contents($response->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('نام دانش‌آموز', $content);
        $this->assertStringContainsString('درصد حضور', $content);
        $this->assertStringContainsString('علی احمدی', $content);
        $this->assertStringContainsString('1405/06/10', $content);
        $this->assertStringNotContainsString('سارا رضایی', $content);

        $all = $this->actingAs(User::factory()->admin()->create())
            ->get(route('courses.roster.csv', ['course' => $course, 'status' => 'all']));
        $allContent = file_get_contents($all->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('سارا رضایی', $allContent);
    }

    public function test_print_and_pdf_views_include_school_header_and_roster_rows(): void
    {
        $course = Course::factory()->create();
        $ali = $this->student('علی', 'احمدی');
        $this->enroll($ali, $course);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('courses.roster.print', $course))
            ->assertOk()
            ->assertSee('لیست کلاسی دوره')
            ->assertSee($course->title)
            ->assertSee('علی احمدی')
            ->assertSee('دانلود فایل PDF')
            ->assertSee('خروجی CSV')
            ->assertDontSee('layouts::academy');

        $pdf = $this->actingAs($admin)->get(route('courses.roster.pdf', $course));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('Vazirmatn', $pdf->getContent());
    }

    public function test_teacher_sees_only_own_course_in_page_and_all_exports(): void
    {
        $teacher = Teacher::factory()->create();
        $mine = Course::factory()->create(['teacher_id' => $teacher->id]);
        $other = Course::factory()->create(['teacher_id' => Teacher::factory()->create()->id]);
        $teacherUser = User::factory()->role(Role::Teacher)->create(['teacher_id' => $teacher->id]);
        $this->enroll($this->student('علی', 'احمدی'), $mine);

        $this->actingAs($teacherUser)->get(route('courses.roster', $mine))->assertOk()->assertSee('علی احمدی');

        foreach (['courses.roster', 'courses.roster.csv', 'courses.roster.print', 'courses.roster.pdf'] as $route) {
            $this->actingAs($teacherUser)->get(route($route, $other))->assertForbidden();
        }

        Livewire::actingAs($teacherUser)
            ->test('pages::courses.roster', ['course' => $other])
            ->assertForbidden();
    }

    public function test_other_roles_cannot_open_roster_routes(): void
    {
        $course = Course::factory()->create();

        foreach ([Role::Finance, Role::Reception, Role::Staff, Role::Student] as $role) {
            $user = User::factory()->role($role)->create();

            foreach (['courses.roster', 'courses.roster.csv', 'courses.roster.print', 'courses.roster.pdf'] as $route) {
                $this->actingAs($user)->get(route($route, $course))->assertForbidden();
            }
        }

        auth()->logout();
        $this->get(route('courses.roster', $course))->assertRedirect(route('login'));
        $this->get(route('courses.roster.csv', $course))->assertRedirect(route('login'));
    }
}
