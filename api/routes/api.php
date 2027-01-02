<?php

use App\Modules\Academics\Http\Controllers\ClassroomController;
use App\Modules\Academics\Http\Controllers\ClassSectionController;
use App\Modules\Academics\Http\Controllers\ProgramController;
use App\Modules\Academics\Http\Controllers\TeacherTodayController;
use App\Modules\Accounting\Http\Controllers\AccountingController;
use App\Modules\Accounting\Http\Controllers\BankController;
use App\Modules\Accounting\Http\Controllers\ExpenseController;
use App\Modules\Accounting\Http\Controllers\PayrollController;
use App\Modules\Admissions\Http\Controllers\ApplicationController;
use App\Modules\Admissions\Http\Controllers\ApplicationImportController;
use App\Modules\Admissions\Http\Controllers\PublicRegistrationController;
use App\Modules\Admissions\Http\Controllers\RegistrationFormController;
use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Auth\Http\Controllers\OtpController;
use App\Modules\Auth\Http\Controllers\PasswordController;
use App\Modules\Communication\Http\Controllers\AnnouncementController;
use App\Modules\Communication\Http\Controllers\ConversationController;
use App\Modules\Communication\Http\Controllers\NotificationController;
use App\Modules\Crm\Http\Controllers\ActivityController;
use App\Modules\Crm\Http\Controllers\EnquiryLinkController;
use App\Modules\Crm\Http\Controllers\LeadController;
use App\Modules\Crm\Http\Controllers\LookupController;
use App\Modules\Crm\Http\Controllers\MetaConnectionController;
use App\Modules\Crm\Http\Controllers\MetaLeadWebhookController;
use App\Modules\Crm\Http\Controllers\PublicEnquiryController;
use App\Modules\Dashboard\Http\Controllers\DashboardController;
use App\Modules\Daycare\Http\Controllers\DaycareController;
use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Modules\Facility\Http\Controllers\FacilityController;
use App\Modules\Finance\Http\Controllers\FeeSetupController;
use App\Modules\Finance\Http\Controllers\InvoiceController;
use App\Modules\Finance\Http\Controllers\PaymentController;
use App\Modules\Finance\Http\Controllers\ServiceFeeController;
use App\Modules\Finance\Http\Controllers\WebhookController;
use App\Modules\Iam\Http\Controllers\AuditLogController;
use App\Modules\Iam\Http\Controllers\PermissionController;
use App\Modules\Iam\Http\Controllers\RoleController;
use App\Modules\Iam\Http\Controllers\UserController;
use App\Modules\Parent\Http\Controllers\ParentPortalController;
use App\Modules\Parent\Http\Controllers\PortalAccessController;
use App\Modules\Platform\Http\Controllers\HealthController;
use App\Modules\Reports\Http\Controllers\ReportController;
use App\Modules\Staff\Http\Controllers\LeaveController;
use App\Modules\Staff\Http\Controllers\StaffController;
use App\Modules\Students\Http\Controllers\FamilyController;
use App\Modules\Students\Http\Controllers\StudentController;
use App\Modules\Students\Http\Controllers\StudentImportController;
use App\Modules\Students\Http\Controllers\VacationController;
use App\Modules\Tenancy\Http\Controllers\AcademicYearController;
use App\Modules\Tenancy\Http\Controllers\OrganisationController;
use App\Modules\Tenancy\Http\Controllers\SchoolController;
use App\Modules\Tenancy\Http\Controllers\SettingController;
use App\Modules\Tenancy\Http\Controllers\TermController;
use App\Modules\Transport\Http\Controllers\DriverController;
use App\Modules\Transport\Http\Controllers\TransportController;
use Illuminate\Support\Facades\Route;

/*
| All routes are prefixed with /api/v1 (bootstrap/app.php).
*/

// Phase 1: platform
Route::get('health', HealthController::class);

// Phase 3: authentication
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:login');
    Route::post('logout', [AuthController::class, 'logout']);
    Route::post('otp/request', [OtpController::class, 'request'])->middleware('throttle:otp-request');
    Route::post('otp/verify', [OtpController::class, 'verify'])->middleware('throttle:otp-verify');
    Route::post('password/forgot', [PasswordController::class, 'forgot'])->middleware('throttle:login');
    Route::post('password/reset', [PasswordController::class, 'reset'])->middleware('throttle:login');
    Route::post('invite/accept', [PasswordController::class, 'acceptInvite'])->middleware('throttle:login');
});

// Phase 4: public website enquiry form (no sign-in)
Route::get('public/enquiries/{formKey}', [PublicEnquiryController::class, 'show'])->middleware('throttle:public-enquiry');
Route::post('public/enquiries/{formKey}', [PublicEnquiryController::class, 'store'])->middleware('throttle:public-enquiry');
Route::get('public/enquiries/{formKey}/logo', [PublicEnquiryController::class, 'logo'])->middleware('throttle:public-enquiry');
Route::get('public/registration/{formKey}', [PublicRegistrationController::class, 'show'])->middleware('throttle:public-enquiry');
Route::post('public/registration/{formKey}', [PublicRegistrationController::class, 'store'])->middleware('throttle:public-registration');

// Phase 6: payment provider callbacks (signature-checked, no sign-in)
Route::post('webhooks/payments/{gateway}', WebhookController::class)->middleware('throttle:120,1');
Route::get('webhooks/meta-leads', [MetaLeadWebhookController::class, 'verify'])->middleware('throttle:60,1');
Route::post('webhooks/meta-leads', [MetaLeadWebhookController::class, 'receive'])->middleware('throttle:300,1');
Route::get('public/registration/{formKey}/logo', [PublicRegistrationController::class, 'logo'])->middleware('throttle:public-enquiry');

Route::middleware('auth:api')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::patch('me', [AuthController::class, 'updateMe']);
    Route::post('auth/password/change', [PasswordController::class, 'change']);

    // Phase 3: users, roles and permissions
    Route::get('permissions', [PermissionController::class, 'index'])->middleware('permission:iam.role.read');

    Route::get('users', [UserController::class, 'index'])->middleware('permission:iam.user.read');
    Route::post('users', [UserController::class, 'store'])->middleware('permission:iam.user.create');
    Route::get('users/{user}', [UserController::class, 'show'])->middleware('permission:iam.user.read');
    Route::patch('users/{user}', [UserController::class, 'update'])->middleware('permission:iam.user.update');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('permission:iam.user.delete');
    Route::put('users/{user}/roles', [UserController::class, 'syncRoles'])->middleware('permission:iam.role.update');
    Route::post('users/{user}/invite', [UserController::class, 'resendInvite'])->middleware('permission:iam.user.create');
    Route::post('users/{user}/password-link', [UserController::class, 'sendPasswordLink'])->middleware('permission:iam.user.update');
    Route::put('users/{user}/password', [UserController::class, 'setPassword'])->middleware('permission:iam.user.update');

    Route::get('roles', [RoleController::class, 'index'])->middleware('permission:iam.role.read');
    Route::post('roles', [RoleController::class, 'store'])->middleware('permission:iam.role.create');
    Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('permission:iam.role.read');
    Route::patch('roles/{role}', [RoleController::class, 'update'])->middleware('permission:iam.role.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:iam.role.delete');
    Route::put('roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->middleware('permission:iam.role.update');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:iam.audit_log.read');
    Route::get('audit-logs/export', [AuditLogController::class, 'export'])->middleware('permission:iam.audit_log.read');
    Route::get('organisation', [OrganisationController::class, 'show'])->middleware('permission:tenancy.setting.read');
    Route::patch('organisation', [OrganisationController::class, 'update'])->middleware('permission:tenancy.setting.update');
    Route::post('organisation/logo', [OrganisationController::class, 'uploadLogo'])->middleware('permission:tenancy.setting.update');
    Route::get('organisation/logo', [OrganisationController::class, 'logo']);
    Route::get('enquiry-link', [EnquiryLinkController::class, 'show'])->middleware('permission:crm.setting.read');
    Route::post('enquiry-link', [EnquiryLinkController::class, 'store'])->middleware('permission:crm.setting.update');
    Route::get('meta-connections', [MetaConnectionController::class, 'index'])->middleware('permission:crm.setting.read');
    Route::post('meta-connections', [MetaConnectionController::class, 'store'])->middleware('permission:crm.setting.update');
    Route::patch('meta-connections/{connection}', [MetaConnectionController::class, 'update'])->middleware('permission:crm.setting.update');
    Route::delete('meta-connections/{connection}', [MetaConnectionController::class, 'destroy'])->middleware('permission:crm.setting.update');

    // Phase 3: schools, academic years, terms, settings
    Route::get('schools', [SchoolController::class, 'index'])->middleware('permission:tenancy.school.read');
    Route::post('schools', [SchoolController::class, 'store'])->middleware('permission:tenancy.school.create');
    Route::get('schools/{school}', [SchoolController::class, 'show'])->middleware('permission:tenancy.school.read');
    Route::patch('schools/{school}', [SchoolController::class, 'update'])->middleware('permission:tenancy.school.update');
    Route::delete('schools/{school}', [SchoolController::class, 'destroy'])->middleware('permission:tenancy.school.delete');

    Route::get('academic-years', [AcademicYearController::class, 'index'])->middleware('permission:tenancy.academic_year.read');
    Route::post('academic-years', [AcademicYearController::class, 'store'])->middleware('permission:tenancy.academic_year.create');
    Route::get('academic-years/{academicYear}', [AcademicYearController::class, 'show'])->middleware('permission:tenancy.academic_year.read');
    Route::patch('academic-years/{academicYear}', [AcademicYearController::class, 'update'])->middleware('permission:tenancy.academic_year.update');
    Route::delete('academic-years/{academicYear}', [AcademicYearController::class, 'destroy'])->middleware('permission:tenancy.academic_year.delete');
    Route::post('academic-years/{academicYear}/make-current', [AcademicYearController::class, 'makeCurrent'])->middleware('permission:tenancy.academic_year.update');

    Route::get('terms', [TermController::class, 'index'])->middleware('permission:tenancy.academic_year.read');
    Route::post('terms', [TermController::class, 'store'])->middleware('permission:tenancy.academic_year.update');
    Route::get('terms/{term}', [TermController::class, 'show'])->middleware('permission:tenancy.academic_year.read');
    Route::patch('terms/{term}', [TermController::class, 'update'])->middleware('permission:tenancy.academic_year.update');
    Route::delete('terms/{term}', [TermController::class, 'destroy'])->middleware('permission:tenancy.academic_year.update');

    Route::get('settings', [SettingController::class, 'index'])->middleware('permission:tenancy.setting.read');
    Route::put('settings', [SettingController::class, 'update'])->middleware('permission:tenancy.setting.update');

    // Phase 4: CRM
    Route::get('pipeline-stages', [LookupController::class, 'stages'])->middleware('permission:crm.lead.read');
    Route::post('pipeline-stages', [LookupController::class, 'storeStage'])->middleware('permission:crm.setting.update');
    Route::patch('pipeline-stages/{stage}', [LookupController::class, 'updateStage'])->middleware('permission:crm.setting.update');
    Route::delete('pipeline-stages/{stage}', [LookupController::class, 'destroyStage'])->middleware('permission:crm.setting.update');
    Route::get('lead-sources', [LookupController::class, 'sources'])->middleware('permission:crm.lead.read');
    Route::post('lead-sources', [LookupController::class, 'storeSource'])->middleware('permission:crm.setting.update');
    Route::patch('lead-sources/{source}', [LookupController::class, 'updateSource'])->middleware('permission:crm.setting.update');

    Route::get('leads/duplicates', [LeadController::class, 'duplicates'])->middleware('permission:crm.lead.read');
    Route::get('leads', [LeadController::class, 'index'])->middleware('permission:crm.lead.read');
    Route::post('leads', [LeadController::class, 'store'])->middleware('permission:crm.lead.create');
    Route::get('leads/{lead}', [LeadController::class, 'show'])->middleware('permission:crm.lead.read');
    Route::patch('leads/{lead}', [LeadController::class, 'update'])->middleware('permission:crm.lead.update');
    Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->middleware('permission:crm.lead.delete');
    Route::post('leads/{lead}/assign', [LeadController::class, 'assign'])->middleware('permission:crm.lead.update');
    Route::post('leads/{lead}/merge', [LeadController::class, 'merge'])->middleware('permission:crm.lead.delete');
    Route::get('leads/{lead}/activities', [ActivityController::class, 'activities'])->middleware('permission:crm.lead.read');
    Route::post('leads/{lead}/activities', [ActivityController::class, 'storeActivity'])->middleware('permission:crm.lead.update');
    Route::get('leads/{lead}/follow-ups', [ActivityController::class, 'leadFollowUps'])->middleware('permission:crm.follow_up.read');
    Route::post('leads/{lead}/follow-ups', [ActivityController::class, 'storeFollowUp'])->middleware('permission:crm.follow_up.create');
    Route::get('follow-ups', [ActivityController::class, 'followUps'])->middleware('permission:crm.follow_up.read');
    Route::patch('follow-ups/{followUp}', [ActivityController::class, 'updateFollowUp'])->middleware('permission:crm.follow_up.update');

    // Phase 4: admissions
    Route::get('applications', [ApplicationController::class, 'index'])->middleware('permission:admissions.application.read');
    Route::post('applications', [ApplicationController::class, 'store'])->middleware('permission:admissions.application.create');
    Route::get('applications/import/template', [ApplicationImportController::class, 'template'])->middleware('permission:admissions.application.create');
    Route::post('applications/import/check', [ApplicationImportController::class, 'check'])->middleware(['permission:admissions.application.create', 'throttle:30,1']);
    Route::post('applications/import/run', [ApplicationImportController::class, 'run'])->middleware('permission:admissions.application.create');
    Route::post('applications/full', [ApplicationController::class, 'storeFull'])->middleware('permission:admissions.application.create');
    Route::get('applications/{application}', [ApplicationController::class, 'show'])->middleware('permission:admissions.application.read');
    Route::get('applications/{application}/photo', [ApplicationController::class, 'photo'])->middleware('permission:admissions.application.read');
    Route::get('registration-forms', [RegistrationFormController::class, 'index'])->middleware('permission:admissions.registration_form.read');
    Route::post('registration-forms', [RegistrationFormController::class, 'store'])->middleware('permission:admissions.registration_form.update');
    Route::patch('registration-forms/{form}', [RegistrationFormController::class, 'update'])->middleware('permission:admissions.registration_form.update');
    Route::patch('applications/{application}', [ApplicationController::class, 'update'])->middleware('permission:admissions.application.update');
    Route::post('applications/{application}/status', [ApplicationController::class, 'status'])->middleware('permission:admissions.application.update');
    Route::get('applications/{application}/assessments', [ApplicationController::class, 'assessments'])->middleware('permission:admissions.assessment.read');
    Route::post('applications/{application}/assessments', [ApplicationController::class, 'storeAssessment'])->middleware('permission:admissions.assessment.create');
    Route::patch('assessments/{assessment}', [ApplicationController::class, 'updateAssessment'])->middleware('permission:admissions.assessment.update');
    Route::post('applications/{application}/enroll', [ApplicationController::class, 'enroll'])->middleware('permission:admissions.application.approve');
    Route::post('applications/{application}/route', [ApplicationController::class, 'route'])->middleware('permission:admissions.application.update');
    Route::get('applications/{application}/fees', [ApplicationController::class, 'fees'])->middleware('permission:admissions.application.read');
    Route::post('applications/{application}/full', [ApplicationController::class, 'updateFull'])->middleware('permission:admissions.application.update');
    Route::get('applications/{application}/form', [ApplicationController::class, 'form'])->middleware('permission:admissions.application.read');

    // Phase 5: programs and classes
    Route::get('programs', [ProgramController::class, 'index'])->middleware('permission:academics.program.read');
    Route::post('programs', [ProgramController::class, 'store'])->middleware('permission:academics.program.create');
    Route::patch('programs/{program}', [ProgramController::class, 'update'])->middleware('permission:academics.program.update');
    Route::delete('programs/{program}', [ProgramController::class, 'destroy'])->middleware('permission:academics.program.delete');

    Route::get('class-sections', [ClassSectionController::class, 'index'])->middleware('permission:academics.class.read');
    Route::post('class-sections', [ClassSectionController::class, 'store'])->middleware('permission:academics.class.create');
    Route::get('class-sections/{classSection}', [ClassSectionController::class, 'show'])->middleware('permission:academics.class.read');
    Route::patch('class-sections/{classSection}', [ClassSectionController::class, 'update'])->middleware('permission:academics.class.update');
    Route::delete('class-sections/{classSection}', [ClassSectionController::class, 'destroy'])->middleware('permission:academics.class.delete');
    Route::get('class-sections/{classSection}/roster', [ClassSectionController::class, 'roster'])->middleware('permission:academics.class.read');
    Route::put('class-sections/{classSection}/teachers', [ClassSectionController::class, 'syncTeachers'])->middleware('permission:academics.class.update');

    // Phase 5: families, guardians and students
    Route::get('families', [FamilyController::class, 'index'])->middleware('permission:students.family.read');
    Route::post('families', [FamilyController::class, 'store'])->middleware('permission:students.family.create');
    Route::get('families/{family}', [FamilyController::class, 'show'])->middleware('permission:students.family.read');
    Route::patch('families/{family}', [FamilyController::class, 'update'])->middleware('permission:students.family.update');
    Route::post('families/{family}/guardians', [FamilyController::class, 'storeGuardian'])->middleware('permission:students.family.update');
    Route::patch('guardians/{guardian}', [FamilyController::class, 'updateGuardian'])->middleware('permission:students.family.update');

    Route::get('students/import/template', [StudentImportController::class, 'template'])->middleware('permission:students.student.create');
    Route::post('students/import/check', [StudentImportController::class, 'check'])->middleware(['permission:students.student.create', 'throttle:20,1']);
    Route::post('students/import/run', [StudentImportController::class, 'run'])->middleware(['permission:students.student.create', 'permission:students.family.create']);
    Route::get('students', [StudentController::class, 'index'])->middleware('permission:students.student.read');
    Route::post('students', [StudentController::class, 'store'])->middleware('permission:students.student.create');
    Route::get('students/{student}', [StudentController::class, 'show'])->middleware('permission:students.student.read');
    Route::get('students/{student}/vacations', [VacationController::class, 'index'])->middleware('permission:students.student.read');
    Route::post('students/{student}/vacations', [VacationController::class, 'store'])->middleware('permission:students.student.update');
    Route::patch('vacations/{vacation}', [VacationController::class, 'update'])->middleware('permission:students.student.update');
    Route::delete('vacations/{vacation}', [VacationController::class, 'destroy'])->middleware('permission:students.student.update');
    Route::patch('students/{student}', [StudentController::class, 'update'])->middleware('permission:students.student.update');
    Route::put('students/{student}/guardians/{guardian}', [StudentController::class, 'linkGuardian'])->middleware('permission:students.student.update');
    Route::delete('students/{student}/guardians/{guardian}', [StudentController::class, 'unlinkGuardian'])->middleware('permission:students.student.update');
    Route::post('students/{student}/emergency-contacts', [StudentController::class, 'storeEmergencyContact'])->middleware('permission:students.student.update');
    Route::delete('students/{student}/emergency-contacts/{contact}', [StudentController::class, 'destroyEmergencyContact'])->middleware('permission:students.student.update');
    Route::get('students/{student}/medical', [StudentController::class, 'medical'])->middleware('permission:students.medical.read');
    Route::put('students/{student}/medical', [StudentController::class, 'updateMedical'])->middleware('permission:students.medical.update');
    Route::post('students/{student}/allergies', [StudentController::class, 'storeAllergy'])->middleware('permission:students.medical.update');
    Route::delete('students/{student}/allergies/{allergy}', [StudentController::class, 'destroyAllergy'])->middleware('permission:students.medical.update');
    Route::get('students/{student}/identity', [StudentController::class, 'identity'])->middleware('permission:students.identity.read');
    Route::put('students/{student}/identity', [StudentController::class, 'updateIdentity'])->middleware('permission:students.identity.update');
    Route::post('students/{student}/transfer', [StudentController::class, 'transfer'])->middleware('permission:students.student.update');
    Route::post('students/{student}/withdraw', [StudentController::class, 'withdraw'])->middleware('permission:students.student.update');

    // Daycare enrolment: packages, places by weekday, enrolment with fees, visits, monthly billing
    Route::get('daycare/summary', [DaycareController::class, 'summary'])->middleware('permission:daycare.enrolment.read');
    Route::get('daycare/packages', [DaycareController::class, 'packages'])->middleware('permission:daycare.package.read');
    Route::post('daycare/packages', [DaycareController::class, 'storePackage'])->middleware('permission:daycare.package.update');
    Route::patch('daycare/packages/{package}', [DaycareController::class, 'updatePackage'])->middleware('permission:daycare.package.update');
    Route::get('daycare/settings', [DaycareController::class, 'settings'])->middleware('permission:daycare.package.read');
    Route::patch('daycare/settings', [DaycareController::class, 'updateSettings'])->middleware('permission:daycare.package.update');
    Route::get('daycare/rooms', [DaycareController::class, 'rooms'])->middleware('permission:daycare.enrolment.create');
    Route::get('daycare/applications', [DaycareController::class, 'applications'])->middleware('permission:daycare.enrolment.create');
    Route::post('daycare/quote', [DaycareController::class, 'quote'])->middleware('permission:daycare.enrolment.create');
    Route::get('daycare/unplaced', [DaycareController::class, 'unplaced'])->middleware('permission:daycare.enrolment.create');
    Route::post('daycare/places', [DaycareController::class, 'places'])->middleware('permission:daycare.enrolment.create');
    Route::get('daycare/today', [DaycareController::class, 'today'])->middleware('permission:daycare.enrolment.read');
    Route::get('daycare/enrolments', [DaycareController::class, 'index'])->middleware('permission:daycare.enrolment.read');
    Route::post('daycare/enrolments', [DaycareController::class, 'store'])->middleware(['permission:daycare.enrolment.create', 'permission:finance.invoice.create']);
    Route::get('daycare/enrolments/{enrolment}', [DaycareController::class, 'show'])->middleware('permission:daycare.enrolment.read');
    Route::patch('daycare/enrolments/{enrolment}', [DaycareController::class, 'update'])->middleware('permission:daycare.enrolment.update');
    Route::post('daycare/enrolments/{enrolment}/visits', [DaycareController::class, 'visit'])->middleware(['permission:daycare.enrolment.update', 'permission:finance.invoice.create']);
    Route::post('daycare/billing-run', [DaycareController::class, 'bill'])->middleware(['permission:daycare.billing.run', 'permission:finance.invoice.create']);

    // Daycare facility: rooms and ratios, care log, incidents, safety, repairs, equipment
    Route::get('facility/summary', [FacilityController::class, 'summary'])->middleware('permission:facility.room.read');
    Route::get('facility/rooms', [FacilityController::class, 'rooms'])->middleware('permission:facility.room.read');
    Route::post('facility/rooms', [FacilityController::class, 'storeRoom'])->middleware('permission:facility.room.create');
    Route::patch('facility/rooms/{room}', [FacilityController::class, 'updateRoom'])->middleware('permission:facility.room.update');
    Route::delete('facility/rooms/{room}', [FacilityController::class, 'destroyRoom'])->middleware('permission:facility.room.delete');
    Route::post('facility/rooms/{room}/staff', [FacilityController::class, 'roomStaff'])->middleware('permission:facility.room.staff');
    Route::get('facility/rooms/{room}/children', [FacilityController::class, 'roomChildren'])->middleware('permission:facility.care.read');
    Route::get('care-entries', [FacilityController::class, 'careEntries'])->middleware('permission:facility.care.read');
    Route::post('care-entries', [FacilityController::class, 'storeCareEntry'])->middleware('permission:facility.care.create');
    Route::delete('care-entries/{entry}', [FacilityController::class, 'destroyCareEntry'])->middleware('permission:facility.care.delete');
    Route::get('incidents', [FacilityController::class, 'incidents'])->middleware('permission:facility.incident.read');
    Route::post('incidents', [FacilityController::class, 'storeIncident'])->middleware('permission:facility.incident.create');
    Route::get('incidents/{incident}', [FacilityController::class, 'showIncident'])->middleware('permission:facility.incident.read');
    Route::patch('incidents/{incident}', [FacilityController::class, 'updateIncident'])->middleware('permission:facility.incident.update');
    Route::post('incidents/{incident}/review', [FacilityController::class, 'reviewIncident'])->middleware('permission:facility.incident.approve');
    Route::get('safety-checks', [FacilityController::class, 'safetyChecks'])->middleware('permission:facility.safety.read');
    Route::post('safety-checks', [FacilityController::class, 'storeSafetyCheck'])->middleware('permission:facility.safety.create');
    Route::patch('safety-checks/{check}', [FacilityController::class, 'updateSafetyCheck'])->middleware('permission:facility.safety.update');
    Route::get('maintenance-requests', [FacilityController::class, 'maintenance'])->middleware('permission:facility.maintenance.read');
    Route::post('maintenance-requests', [FacilityController::class, 'storeMaintenance'])->middleware('permission:facility.maintenance.create');
    Route::patch('maintenance-requests/{item}', [FacilityController::class, 'updateMaintenance'])->middleware('permission:facility.maintenance.update');
    Route::get('equipment', [FacilityController::class, 'equipment'])->middleware('permission:facility.equipment.read');
    Route::post('equipment', [FacilityController::class, 'storeEquipment'])->middleware('permission:facility.equipment.create');
    Route::patch('equipment/{item}', [FacilityController::class, 'updateEquipment'])->middleware('permission:facility.equipment.update');
    Route::delete('equipment/{item}', [FacilityController::class, 'destroyEquipment'])->middleware('permission:facility.equipment.delete');

    // Phase 5: staff and leave
    Route::get('departments', [StaffController::class, 'departments'])->middleware('permission:staff.staff.read');
    Route::post('departments', [StaffController::class, 'storeDepartment'])->middleware('permission:staff.staff.create');
    Route::get('staff', [StaffController::class, 'index'])->middleware('permission:staff.staff.read');
    Route::post('staff', [StaffController::class, 'store'])->middleware('permission:staff.staff.create');
    Route::get('staff/{staff}', [StaffController::class, 'show'])->middleware('permission:staff.staff.read');
    Route::patch('staff/{staff}', [StaffController::class, 'update'])->middleware('permission:staff.staff.update');
    Route::delete('staff/{staff}', [StaffController::class, 'destroy'])->middleware('permission:staff.staff.delete');

    Route::get('leave-types', [LeaveController::class, 'types'])->middleware('permission:staff.leave.read');
    Route::post('leave-types', [LeaveController::class, 'storeType'])->middleware('permission:staff.leave.approve');
    Route::get('leave-requests', [LeaveController::class, 'index'])->middleware('permission:staff.leave.read');
    Route::post('leave-requests', [LeaveController::class, 'store'])->middleware('permission:staff.leave.create');
    Route::post('leave-requests/{leaveRequest}/decision', [LeaveController::class, 'decide'])->middleware('permission:staff.leave.approve');
    Route::post('leave-requests/{leaveRequest}/cancel', [LeaveController::class, 'cancel'])->middleware('permission:staff.leave.create');

    // Phase 5: classroom
    Route::get('learning-areas', [ClassroomController::class, 'learningAreas'])->middleware('permission:academics.lesson_plan.read');
    Route::post('learning-areas', [ClassroomController::class, 'storeLearningArea'])->middleware('permission:academics.program.create');
    Route::get('development-domains', [ClassroomController::class, 'domains'])->middleware('permission:academics.observation.read');
    Route::post('development-domains', [ClassroomController::class, 'storeDomain'])->middleware('permission:academics.program.create');
    Route::get('lesson-plans', [ClassroomController::class, 'lessonPlans'])->middleware('permission:academics.lesson_plan.read');
    Route::post('lesson-plans', [ClassroomController::class, 'storeLessonPlan'])->middleware('permission:academics.lesson_plan.create');
    Route::patch('lesson-plans/{lessonPlan}', [ClassroomController::class, 'updateLessonPlan'])->middleware('permission:academics.lesson_plan.update');
    Route::post('lesson-plans/{lessonPlan}/approve', [ClassroomController::class, 'approveLessonPlan'])->middleware('permission:academics.lesson_plan.approve');
    Route::delete('lesson-plans/{lessonPlan}', [ClassroomController::class, 'destroyLessonPlan'])->middleware('permission:academics.lesson_plan.delete');
    Route::get('activities', [ClassroomController::class, 'activities'])->middleware('permission:academics.class.read');
    Route::post('activities', [ClassroomController::class, 'storeActivity'])->middleware('permission:academics.lesson_plan.create');
    Route::get('daily-logs', [ClassroomController::class, 'dailyLogs'])->middleware('permission:academics.daily_log.read');
    Route::put('daily-logs', [ClassroomController::class, 'upsertDailyLog'])->middleware('permission:academics.daily_log.update');
    Route::post('daily-logs/publish', [ClassroomController::class, 'publishDailyLogs'])->middleware('permission:academics.daily_log.update');
    Route::get('observations', [ClassroomController::class, 'observations'])->middleware('permission:academics.observation.read');
    Route::post('observations', [ClassroomController::class, 'storeObservation'])->middleware('permission:academics.observation.create');
    Route::patch('observations/{observation}', [ClassroomController::class, 'updateObservation'])->middleware('permission:academics.observation.update');

    // Phase 5: documents
    Route::get('documents', [DocumentController::class, 'index'])->middleware('permission:students.document.read');
    Route::post('documents', [DocumentController::class, 'store'])->middleware('permission:students.document.create');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->middleware('permission:students.document.read');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->middleware('permission:students.document.delete');

    // Phase 6: attendance
    Route::get('attendance/students', [AttendanceController::class, 'classDay'])->middleware('permission:attendance.student.read');
    Route::put('attendance/students', [AttendanceController::class, 'markClass'])->middleware('permission:attendance.student.update');
    Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->middleware('permission:attendance.student.create');
    Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->middleware('permission:attendance.student.update');
    Route::get('attendance/staff', [AttendanceController::class, 'staffDay'])->middleware('permission:attendance.staff.read');
    Route::put('attendance/staff', [AttendanceController::class, 'markStaff'])->middleware('permission:attendance.staff.update');

    // Phase 6: fee setup
    Route::get('tax-rates', [FeeSetupController::class, 'taxRates'])->middleware('permission:finance.fee_structure.read');
    Route::post('tax-rates', [FeeSetupController::class, 'storeTaxRate'])->middleware('permission:finance.fee_structure.create');
    Route::get('service-fees', [ServiceFeeController::class, 'index'])->middleware('permission:finance.fee_structure.read');
    Route::put('service-fees', [ServiceFeeController::class, 'save'])->middleware('permission:finance.fee_structure.update');
    Route::get('students/{student}/services', [ServiceFeeController::class, 'studentServices'])->middleware('permission:finance.fee_structure.read');
    Route::post('students/{student}/services', [ServiceFeeController::class, 'addService'])->middleware('permission:finance.fee_structure.update');
    Route::patch('student-services/{service}', [ServiceFeeController::class, 'updateService'])->middleware('permission:finance.fee_structure.update');
    Route::delete('student-services/{service}', [ServiceFeeController::class, 'removeService'])->middleware('permission:finance.fee_structure.update');
    Route::get('service-billing', [ServiceFeeController::class, 'preview'])->middleware('permission:finance.invoice.create');
    Route::post('service-billing', [ServiceFeeController::class, 'bill'])->middleware(['permission:finance.invoice.create', 'throttle:10,1']);
    Route::get('fee-heads', [FeeSetupController::class, 'feeHeads'])->middleware('permission:finance.fee_structure.read');
    Route::post('fee-heads', [FeeSetupController::class, 'storeFeeHead'])->middleware('permission:finance.fee_structure.create');
    Route::patch('fee-heads/{feeHead}', [FeeSetupController::class, 'updateFeeHead'])->middleware('permission:finance.fee_structure.update');
    Route::get('fee-structures', [FeeSetupController::class, 'feeStructures'])->middleware('permission:finance.fee_structure.read');
    Route::post('fee-structures', [FeeSetupController::class, 'storeFeeStructure'])->middleware('permission:finance.fee_structure.create');
    Route::get('installment-plans', [FeeSetupController::class, 'installmentPlans'])->middleware('permission:finance.fee_structure.read');
    Route::post('installment-plans', [FeeSetupController::class, 'storeInstallmentPlan'])->middleware('permission:finance.fee_structure.create');
    Route::get('discounts', [FeeSetupController::class, 'discounts'])->middleware('permission:finance.discount.read');
    Route::post('discounts', [FeeSetupController::class, 'storeDiscount'])->middleware('permission:finance.fee_structure.create');
    Route::put('students/{student}/fee-plan', [FeeSetupController::class, 'setFeePlan'])->middleware('permission:finance.fee_structure.update');
    Route::post('student-discounts', [FeeSetupController::class, 'grantDiscount'])->middleware('permission:finance.discount.create');
    Route::post('student-discounts/{studentDiscount}/approve', [FeeSetupController::class, 'decideDiscount'])->middleware('permission:finance.discount.approve');

    // Phase 6: invoices, payments, refunds
    Route::post('invoice-runs', [InvoiceController::class, 'run'])->middleware('permission:finance.invoice.create');
    // Finance and Accounting: books, expenses, bank and cash, VAT, salaries.
    Route::get('ledger-accounts', [AccountingController::class, 'accounts'])->middleware('permission:finance.ledger.read');
    Route::post('ledger-accounts', [AccountingController::class, 'storeAccount'])->middleware('permission:finance.ledger.create');
    Route::patch('ledger-accounts/{account}', [AccountingController::class, 'updateAccount'])->middleware('permission:finance.ledger.create');
    Route::get('ledger-accounts/{account}/ledger', [AccountingController::class, 'ledger'])->middleware('permission:finance.ledger.read');
    Route::get('journal-entries', [AccountingController::class, 'entries'])->middleware('permission:finance.ledger.read');
    Route::post('journal-entries', [AccountingController::class, 'storeEntry'])->middleware('permission:finance.ledger.create');
    Route::delete('journal-entries/{entry}', [AccountingController::class, 'destroyEntry'])->middleware('permission:finance.ledger.create');
    Route::get('finance-settings', [AccountingController::class, 'settings'])->middleware('permission:finance.ledger.read');
    Route::put('finance-settings', [AccountingController::class, 'saveSettings'])->middleware('permission:finance.ledger.approve');
    Route::get('finance-reports/profit-loss', [AccountingController::class, 'profitLoss'])->middleware('permission:finance.ledger.read');
    Route::get('finance-reports/balance-sheet', [AccountingController::class, 'balanceSheet'])->middleware('permission:finance.ledger.read');
    Route::get('finance-reports/vat-return', [AccountingController::class, 'vatReturn'])->middleware('permission:finance.vat.read');
    Route::get('finance-reports/vat-return/export', [AccountingController::class, 'vatExport'])->middleware('permission:finance.vat.read');
    Route::get('suppliers', [ExpenseController::class, 'suppliers'])->middleware('permission:finance.supplier.read');
    Route::post('suppliers', [ExpenseController::class, 'storeSupplier'])->middleware('permission:finance.supplier.create');
    Route::patch('suppliers/{supplier}', [ExpenseController::class, 'updateSupplier'])->middleware('permission:finance.supplier.update');
    Route::get('expense-categories', [ExpenseController::class, 'categories'])->middleware('permission:finance.expense.read');
    Route::post('expense-categories', [ExpenseController::class, 'storeCategory'])->middleware('permission:finance.expense.create');
    Route::patch('expense-categories/{category}', [ExpenseController::class, 'updateCategory'])->middleware('permission:finance.expense.update');
    Route::get('expenses', [ExpenseController::class, 'index'])->middleware('permission:finance.expense.read');
    Route::post('expenses', [ExpenseController::class, 'store'])->middleware('permission:finance.expense.create');
    Route::get('expenses/{expense}', [ExpenseController::class, 'show'])->middleware('permission:finance.expense.read');
    Route::patch('expenses/{expense}', [ExpenseController::class, 'update'])->middleware('permission:finance.expense.update');
    Route::post('expenses/{expense}/pay', [ExpenseController::class, 'pay'])->middleware('permission:finance.expense.update');
    Route::post('expenses/{expense}/void', [ExpenseController::class, 'void'])->middleware('permission:finance.expense.approve');
    Route::post('expenses/{expense}/receipt', [ExpenseController::class, 'uploadReceipt'])->middleware('permission:finance.expense.update');
    Route::get('expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->middleware('permission:finance.expense.read');
    Route::get('bank-accounts', [BankController::class, 'index'])->middleware('permission:finance.bank.read');
    Route::post('bank-accounts', [BankController::class, 'store'])->middleware('permission:finance.bank.create');
    Route::patch('bank-accounts/{bank}', [BankController::class, 'update'])->middleware('permission:finance.bank.update');
    Route::post('bank-transfers', [BankController::class, 'transfer'])->middleware('permission:finance.bank.create');
    Route::post('bank-accounts/{bank}/statement', [BankController::class, 'upload'])->middleware('permission:finance.bank.update');
    Route::get('bank-accounts/{bank}/statement', [BankController::class, 'statement'])->middleware('permission:finance.bank.read');
    Route::get('statement-lines/{line}/candidates', [BankController::class, 'candidates'])->middleware('permission:finance.bank.read');
    Route::post('statement-lines/{line}/match', [BankController::class, 'match'])->middleware('permission:finance.bank.update');
    Route::post('statement-lines/{line}/status', [BankController::class, 'setStatus'])->middleware('permission:finance.bank.update');
    Route::post('statement-lines/{line}/post', [BankController::class, 'post'])->middleware(['permission:finance.bank.update', 'permission:finance.ledger.create']);
    Route::get('cheques', [BankController::class, 'cheques'])->middleware('permission:finance.bank.read');
    Route::patch('payments/{payment}/cheque', [BankController::class, 'chequeStatus'])->middleware('permission:finance.bank.update');
    Route::get('payroll/settings', [PayrollController::class, 'settings'])->middleware('permission:finance.payroll.read');
    Route::put('payroll/settings', [PayrollController::class, 'saveSettings'])->middleware('permission:finance.payroll.approve');
    Route::get('payroll/salaries', [PayrollController::class, 'salaries'])->middleware('permission:finance.payroll.read');
    Route::put('payroll/salaries/{staff}', [PayrollController::class, 'saveSalary'])->middleware('permission:finance.payroll.create');
    Route::get('payroll-runs', [PayrollController::class, 'runs'])->middleware('permission:finance.payroll.read');
    Route::post('payroll-runs', [PayrollController::class, 'store'])->middleware('permission:finance.payroll.create');
    Route::get('payroll-runs/{run}', [PayrollController::class, 'show'])->middleware('permission:finance.payroll.read');
    Route::post('payroll-runs/{run}/refresh', [PayrollController::class, 'refresh'])->middleware('permission:finance.payroll.create');
    Route::delete('payroll-runs/{run}', [PayrollController::class, 'destroy'])->middleware('permission:finance.payroll.create');
    Route::post('payroll-runs/{run}/approve', [PayrollController::class, 'approve'])->middleware('permission:finance.payroll.approve');
    Route::post('payroll-runs/{run}/paid', [PayrollController::class, 'markPaid'])->middleware('permission:finance.payroll.approve');
    Route::get('payroll-runs/{run}/wps', [PayrollController::class, 'wps'])->middleware('permission:finance.payroll.approve');
    Route::patch('payroll-lines/{line}', [PayrollController::class, 'updateLine'])->middleware('permission:finance.payroll.create');
    Route::get('payroll-lines/{line}/payslip', [PayrollController::class, 'payslip'])->middleware('permission:finance.payroll.read');
    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('permission:finance.invoice.read');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware('permission:finance.invoice.create');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:finance.invoice.read');
    Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('permission:finance.invoice.update');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->middleware('permission:finance.invoice.approve');
    Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->middleware('permission:finance.invoice.read');
    Route::get('payments', [PaymentController::class, 'index'])->middleware('permission:finance.payment.read');
    Route::post('payments', [PaymentController::class, 'store'])->middleware('permission:finance.payment.create');
    Route::get('payments/{payment}', [PaymentController::class, 'show'])->middleware('permission:finance.payment.read');
    Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt'])->middleware('permission:finance.payment.read');
    Route::get('refunds', [PaymentController::class, 'refunds'])->middleware('permission:finance.refund.read');
    Route::post('refunds', [PaymentController::class, 'requestRefund'])->middleware('permission:finance.refund.create');
    Route::post('refunds/{refund}/approve', [PaymentController::class, 'decideRefund'])->middleware('permission:finance.refund.approve');
    Route::post('refunds/{refund}/process', [PaymentController::class, 'processRefund'])->middleware('permission:finance.refund.create');

    // Each login's dashboard: today's tiles, approvals or lists, trends and the user's saved layout.
    // Open to every signed-in user; each tile checks its own permission and scope.
    Route::get('dashboard', [DashboardController::class, 'show']);
    Route::get('dashboard/layout', [DashboardController::class, 'layout']);
    Route::put('dashboard/layout', [DashboardController::class, 'saveLayout']);
    Route::delete('dashboard/layout', [DashboardController::class, 'resetLayout']);

    // Phase 7: transport
    Route::get('vehicles', [TransportController::class, 'vehicles'])->middleware('permission:transport.route.read');
    Route::post('vehicles', [TransportController::class, 'storeVehicle'])->middleware('permission:transport.route.create');
    Route::get('routes', [TransportController::class, 'routes'])->middleware('permission:transport.route.read');
    Route::post('routes', [TransportController::class, 'storeRoute'])->middleware('permission:transport.route.create');
    Route::patch('routes/{route}', [TransportController::class, 'updateRoute'])->middleware('permission:transport.route.update');
    Route::get('routes/{route}/students', [TransportController::class, 'manifest'])->middleware('permission:transport.route.read');
    Route::put('students/{student}/transport', [TransportController::class, 'assignStudent'])->middleware('permission:transport.route.update');

    // Phase 7: driver app
    Route::get('driver/trips/today', [DriverController::class, 'today'])->middleware('permission:transport.trip.read');
    Route::post('trips/{trip}/start', [DriverController::class, 'start'])->middleware('permission:transport.trip.update');
    Route::post('trips/{trip}/events', [DriverController::class, 'event'])->middleware('permission:transport.trip.update');
    Route::post('trips/{trip}/end', [DriverController::class, 'end'])->middleware('permission:transport.trip.update');

    // Phase 7: teacher portal
    Route::get('teacher/today', TeacherTodayController::class)->middleware('permission:academics.class.read');

    // Phase 7: messaging, announcements and the in-app inbox
    Route::get('conversations', [ConversationController::class, 'index'])->middleware('permission:communication.message.read,portal.message.read');
    Route::post('conversations', [ConversationController::class, 'store'])->middleware('permission:communication.message.create,portal.message.create');
    Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages'])->middleware('permission:communication.message.read,portal.message.read');
    Route::post('conversations/{conversation}/messages', [ConversationController::class, 'reply'])->middleware('permission:communication.message.create,portal.message.create');
    Route::get('announcements', [AnnouncementController::class, 'index'])->middleware('permission:communication.announcement.read');
    Route::post('announcements', [AnnouncementController::class, 'store'])->middleware('permission:communication.announcement.create');
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read']);

    // Phase 7: parent portal
    Route::post('guardians/{guardian}/portal-access', PortalAccessController::class)->middleware('permission:iam.user.create');
    Route::prefix('parent')->group(function () {
        Route::get('children', [ParentPortalController::class, 'children'])->middleware('permission:portal.child.read');
        Route::get('children/{student}', [ParentPortalController::class, 'child'])->middleware('permission:portal.child.read');
        Route::get('children/{student}/attendance', [ParentPortalController::class, 'attendance'])->middleware('permission:portal.child.read');
        Route::get('children/{student}/daily-logs', [ParentPortalController::class, 'dailyLogs'])->middleware('permission:portal.child.read');
        Route::get('children/{student}/observations', [ParentPortalController::class, 'observations'])->middleware('permission:portal.child.read');
        Route::post('children/{student}/emergency-contacts', [ParentPortalController::class, 'addEmergencyContact'])->middleware('permission:portal.child.read');
        Route::get('children/{student}/incidents', [ParentPortalController::class, 'incidents'])->middleware('permission:portal.child.read');
        Route::get('children/{student}/care', [ParentPortalController::class, 'care'])->middleware('permission:portal.child.read');
        Route::post('incidents/{incident}/acknowledge', [ParentPortalController::class, 'acknowledgeIncident'])->middleware('permission:portal.child.read');
        Route::get('invoices', [ParentPortalController::class, 'invoices'])->middleware('permission:portal.invoice.read');
        Route::post('checkout', [ParentPortalController::class, 'checkout'])->middleware('permission:portal.payment.create');
    });

    // Phase 8: reports and exports
    Route::get('reports', [ReportController::class, 'index'])->middleware('permission:reports.report.read');
    Route::get('reports/{key}', [ReportController::class, 'show'])->middleware('permission:reports.report.read');
    Route::post('reports/{key}/exports', [ReportController::class, 'export'])->middleware('permission:reports.report.export');
    Route::get('exports', [ReportController::class, 'exports'])->middleware('permission:reports.report.export');
    Route::get('exports/{exportJob}/download', [ReportController::class, 'download'])->middleware('permission:reports.report.export');
});
