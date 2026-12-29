<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| شماره حساب و شبای سرپرست (شماره 96)
|--------------------------------------------------------------------------|
| شبای ایران با الگوریتم mod-97 اعتبارسنجی می‌شود و فقط نقش‌های مالی/مدیر
| مقدار کامل را در پروندهٔ دانش‌آموز می‌بینند؛ بقیه ماسک‌شده می‌گیرند.
*/

class GuardianBankDetailsTest extends TestCase
{
    use RefreshDatabase;

    private const IBAN = 'IR062960000000100324200001';

    private function studentForm(array $extra = []): array
    {
        return array_merge([
            'first_name' => 'علی',
            'last_name' => 'احمدی',
            'national_code' => '1234567891',
            'father_name' => 'محمد',
            'birth_date' => '۱۴۰۲/۰۵/۱۰',
            'gender' => 'male',
            'mobile' => '09123456789',
            'guardian_name' => 'محمد احمدی',
            'guardian_mobile' => '09121111111',
            'province' => 'زنجان',
            'city' => 'ابهر',
            'address' => 'خیابان اصلی',
            'postal_code' => '4511111111',
        ], $extra);
    }

    public function test_schema_and_iban_validation_normalize_and_mask(): void
    {
        $this->assertTrue(Schema::hasColumns('guardians', ['bank_name', 'account_number', 'iban']));

        $this->assertTrue(Guardian::isValidIban(self::IBAN));
        $this->assertTrue(Guardian::isValidIban('ir ۰۶۲۹۶۰۰۰۰۰۰۰۱۰۰۳۲۴۲۰۰۰۰۱'));
        $this->assertFalse(Guardian::isValidIban('IR062960000000100324200002')); // رقم کنترل خراب
        $this->assertFalse(Guardian::isValidIban('123456789012345678901234'));
        $this->assertTrue(Guardian::isValidAccountNumber('۰۲۱۱۲۳۴۵۶۷۸'));
        $this->assertFalse(Guardian::isValidAccountNumber('12345'));

        $student = Student::factory()->create();
        $guardian = Guardian::create([
            'student_id' => $student->id,
            'first_name' => 'محمد',
            'last_name' => 'احمدی',
            'relation' => 'پدر',
            'mobile' => '09121111111',
            'bank_name' => 'بانک ملت',
            'account_number' => '۰۲۱۱۲۳۴۵۶۷۸',
            'iban' => 'ir ۰۶۲۹۶۰۰۰۰۰۰۰۱۰۰۳۲۴۲۰۰۰۰۱',
            'is_primary' => true,
        ]);

        $this->assertSame('02112345678', $guardian->account_number);
        $this->assertSame(self::IBAN, $guardian->iban);
        $this->assertSame('••••5678', $guardian->maskedAccountNumber());
        $this->assertSame('IR••••••••••••••••••0001', $guardian->maskedIban());
        $this->assertTrue($guardian->hasBankDetails());

        try {
            Guardian::create([
                'student_id' => $student->id,
                'first_name' => 'زهرا',
                'last_name' => 'احمدی',
                'relation' => 'مادر',
                'mobile' => '09122222222',
                'iban' => 'IR062960000000100324200002',
            ]);
            $this->fail('شبای نامعتبر باید رد شود.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('iban', $exception->errors());
        }
    }

    public function test_student_form_saves_and_updates_guardian_bank_details(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::students.index')
            ->set($this->studentForm([
                'guardian_bank_name' => 'بانک ملت',
                'guardian_account_number' => '۰۲۱۱۲۳۴۵۶۷۸',
                'guardian_iban' => 'ir ۰۶۲۹۶۰۰۰۰۰۰۰۱۰۰۳۲۴۲۰۰۰۰۱',
            ]))
            ->call('saveStudent')
            ->assertHasNoErrors()
            ->assertSet('guardian_iban', '');

        $student = Student::query()->where('national_code', '1234567891')->sole();
        $guardian = $student->guardians()->sole();
        $this->assertTrue((bool) $guardian->is_primary);
        $this->assertSame('بانک ملت', $guardian->bank_name);
        $this->assertSame('02112345678', $guardian->account_number);
        $this->assertSame(self::IBAN, $guardian->iban);

        Livewire::test('pages::students.index')
            ->call('editStudent', $student->id)
            ->assertSet('edit_guardian_bank_name', 'بانک ملت')
            ->assertSet('edit_guardian_iban', self::IBAN)
            ->set('edit_guardian_bank_name', 'بانک پاسارگاد')
            ->set('edit_guardian_iban', 'IR062960000000100324200001')
            ->call('updateStudent')
            ->assertHasNoErrors();

        $this->assertSame('بانک پاسارگاد', $guardian->fresh()->bank_name);
        $this->assertSame(self::IBAN, $guardian->fresh()->iban);
    }

    public function test_invalid_iban_or_account_number_is_rejected_by_the_livewire_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::students.index')
            ->set($this->studentForm([
                'guardian_iban' => 'IR062960000000100324200002',
                'guardian_account_number' => '123',
            ]))
            ->call('saveStudent')
            ->assertHasErrors(['guardian_iban', 'guardian_account_number']);

        $this->assertDatabaseCount('guardians', 0);
    }

    public function test_detail_shows_full_bank_details_only_to_finance_and_admin_roles(): void
    {
        $student = Student::factory()->create();
        Guardian::create([
            'student_id' => $student->id,
            'first_name' => 'محمد',
            'last_name' => 'احمدی',
            'relation' => 'پدر',
            'mobile' => '09121111111',
            'bank_name' => 'بانک ملت',
            'account_number' => '02112345678',
            'iban' => self::IBAN,
            'is_primary' => true,
        ]);

        foreach ([Role::Admin, Role::Finance] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('students.show', $student))
                ->assertOk()
                ->assertSee('بانک ملت')
                ->assertSee(self::IBAN)
                ->assertSee('۰۲۱۱۲۳۴۵۶۷۸');
        }

        foreach ([Role::Deputy, Role::Staff] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('students.show', $student))
                ->assertOk()
                ->assertSee('بانک ملت')
                ->assertSee('IR••••••••••••••••••0001')
                ->assertSee('••••5678')
                ->assertDontSee(self::IBAN)
                ->assertDontSee('02112345678');
        }
    }
}
