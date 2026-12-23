<?php

namespace Database\Seeders;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use App\Modules\Crm\Models\EnquiryForm;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Crm\Models\PipelineStage;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\Term;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * A demo tenant with one branch, the current academic year, programs, class
 * sections, CRM lookups and one user per staff role.
 *
 * Demo logins use the password "Preschool#2026" and are meant for local
 * development only.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Preschool#2026';

    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(['slug' => 'demo'], [
            'name' => 'Little Stars Nursery Group',
            'legal_name' => 'Little Stars Nursery LLC',
            'status' => 'ACTIVE',
        ]);

        app(TenantContext::class)->run($tenant->id, fn () => $this->seedTenant($tenant));
    }

    private function seedTenant(Tenant $tenant): void
    {
        $school = School::query()->firstOrCreate(['code' => 'JLT'], [
            'name_en' => 'Little Stars Nursery, JLT',
            'name_ar' => 'حضانة النجوم الصغيرة، أبراج بحيرات جميرا',
            'emirate' => 'DXB',
            'regulator' => 'KHDA',
            'city' => 'Dubai',
            'capacity' => 120,
        ]);

        $year = AcademicYear::query()->firstOrCreate(['name' => '2026-2027'], [
            'start_date' => '2026-08-31',
            'end_date' => '2027-07-02',
            'is_current' => true,
        ]);

        foreach ([[1, 'Term 1', '2026-08-31', '2026-12-11'], [2, 'Term 2', '2027-01-04', '2027-03-26'], [3, 'Term 3', '2027-04-12', '2027-07-02']] as [$seq, $name, $start, $end]) {
            Term::query()->firstOrCreate(['academic_year_id' => $year->id, 'sequence' => $seq], [
                'name' => $name, 'start_date' => $start, 'end_date' => $end,
            ]);
        }

        $programs = [
            ['TODDLER', 'Toddlers', 'الصغار', 12, 24],
            ['FS1', 'Foundation Stage 1', 'المرحلة التأسيسية 1', 36, 48],
            ['FS2', 'Foundation Stage 2', 'المرحلة التأسيسية 2', 48, 60],
        ];
        foreach ($programs as $i => [$code, $en, $ar, $min, $max]) {
            $program = Program::query()->firstOrCreate(['code' => $code], [
                'name_en' => $en, 'name_ar' => $ar, 'min_age_months' => $min, 'max_age_months' => $max, 'sequence' => $i + 1,
            ]);
            ClassSection::query()->firstOrCreate(
                ['school_id' => $school->id, 'academic_year_id' => $year->id, 'program_id' => $program->id, 'name' => "$code A"],
                ['capacity' => 16, 'room' => 'Room '.($i + 1)],
            );
        }

        foreach ([['website', 'Website', 'الموقع الإلكتروني'], ['walk_in', 'Walk-in', 'زيارة مباشرة'], ['referral', 'Referral', 'توصية'], ['instagram', 'Instagram', 'إنستغرام'], ['google_ads', 'Google Ads', 'إعلانات جوجل']] as [$key, $en, $ar]) {
            LeadSource::query()->firstOrCreate(['key' => $key], ['name_en' => $en, 'name_ar' => $ar]);
        }

        $stages = [
            ['new', 'New enquiry', 'استفسار جديد', false, false, '#64748b'],
            ['contacted', 'Contacted', 'تم التواصل', false, false, '#0ea5e9'],
            ['tour_booked', 'Tour booked', 'تم حجز الجولة', false, false, '#8b5cf6'],
            ['toured', 'Toured', 'تمت الجولة', false, false, '#f59e0b'],
            ['applied', 'Applied', 'تم التقديم', false, false, '#14b8a6'],
            ['enrolled', 'Enrolled', 'تم التسجيل', true, false, '#22c55e'],
            ['lost', 'Lost', 'مفقود', false, true, '#ef4444'],
        ];
        foreach ($stages as $i => [$key, $en, $ar, $won, $lost, $color]) {
            PipelineStage::query()->firstOrCreate(['key' => $key], [
                'name_en' => $en, 'name_ar' => $ar, 'sequence' => $i + 1, 'is_won' => $won, 'is_lost' => $lost, 'color' => $color,
            ]);
        }

        EnquiryForm::query()->firstOrCreate(['public_key' => 'demo-website'], [
            'school_id' => $school->id,
            'name' => 'Website enquiry form',
            'allowed_origins' => ['http://localhost:3000'],
            'default_source_id' => LeadSource::query()->where('key', 'website')->value('id'),
            'fields' => ['parent_first_name', 'parent_last_name', 'email', 'phone', 'children'],
            'consent_text' => 'I agree that Little Stars Nursery may contact me about my enquiry and process the details I have given for that purpose.',
            'consent_version' => '2026-01',
        ]);

        $users = [
            ['admin@demo.test', 'Aisha', 'Al Mansoori', 'school_admin', null],
            ['principal@demo.test', 'Sarah', 'Thomas', 'principal', $school->id],
            ['admissions@demo.test', 'Omar', 'Haddad', 'admission_officer', $school->id],
            ['accounts@demo.test', 'Priya', 'Nair', 'accountant', $school->id],
            ['teacher@demo.test', 'Fatima', 'Khan', 'teacher', $school->id],
            ['reception@demo.test', 'Maria', 'Santos', 'receptionist', $school->id],
        ];
        foreach ($users as [$email, $first, $last, $roleKey, $schoolId]) {
            $user = User::query()->firstOrCreate(['email' => $email], [
                'first_name' => $first,
                'last_name' => $last,
                'password_hash' => Hash::make(self::PASSWORD),
                'status' => 'ACTIVE',
                'email_verified_at' => now(),
            ]);
            $role = Role::query()->whereNull('tenant_id')->where('key', $roleKey)->firstOrFail();
            $user->roleAssignments()->firstOrCreate(['role_id' => $role->id, 'school_id' => $schoolId]);
        }
    }
}
