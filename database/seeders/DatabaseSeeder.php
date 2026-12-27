<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // حساب اولیهٔ سامانه «سوپر ادمین» است تا بتواند مدیران را بسازد؛ رمز
        // پیش‌فرض فقط برای محیط توسعه/داده نمونه است و باید عوض شود.
        User::firstOrCreate(
            ['email' => 'admin@academy.test'],
            [
                'name' => 'مدیر آموزشگاه',
                'first_name' => 'مدیر',
                'last_name' => 'آموزشگاه',
                'role' => Role::SuperAdmin,
                'password' => bcrypt('password'),
            ],
        );

        // یک نمونه از هر نقش، تا داده نمونه واقع‌نما باشد و مجوزها قابل امتحان
        foreach ([Role::Admin, Role::Deputy, Role::Finance, Role::Teacher, Role::Reception] as $role) {
            User::firstOrCreate(
                ['email' => $role->value.'@academy.test'],
                [
                    'name' => $role->label(),
                    'first_name' => $role->label(),
                    'last_name' => 'نمونه',
                    'role' => $role,
                    'password' => bcrypt('password'),
                ],
            );
        }

        // ترتیب مهم است: دوره‌ها به درس و استاد وصل می‌شوند، پس هر دو باید
        // قبل از آن‌ها وجود داشته باشند وگرنه هر دوره یک درس و یک استاد
        // یک‌بارمصرف خودش می‌سازد
        $this->call(TeacherSeeder::class);
        $this->call(SubjectSeeder::class);
        $this->call(StudentSeeder::class);
        $this->call(SettingSeeder::class);
        $this->call(AcademicCalendarSeeder::class);
        $this->call(OperationsSeeder::class);

        // حساب دبیر باید به رکورد استاد وصل باشد، وگرنه «کلاس‌های من» برای او
        // همیشه خالی است و دبیر نمی‌تواند کارش را ببیند.
        //
        // این کار بعد از ساخت دوره‌ها انجام می‌شود و به استادی وصل می‌کند که
        // واقعاً دوره دارد؛ وصل کردن به «اولین استاد» یعنی حسابی که همیشه
        // صفحهٔ خالی نشان می‌دهد.
        $teacherUser = User::query()->where('role', Role::Teacher)->first();

        if ($teacherUser && ! $teacherUser->teacher_id) {
            $teacher = Teacher::query()
                ->whereHas('courses')
                ->orderByDesc('id')
                ->first() ?? Teacher::query()->first();

            if ($teacher) {
                $teacherUser->update(['teacher_id' => $teacher->id]);
            }
        }
    }
}
