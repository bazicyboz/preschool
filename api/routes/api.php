<?php

use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Auth\Http\Controllers\OtpController;
use App\Modules\Auth\Http\Controllers\PasswordController;
use App\Modules\Iam\Http\Controllers\AuditLogController;
use App\Modules\Iam\Http\Controllers\PermissionController;
use App\Modules\Iam\Http\Controllers\RoleController;
use App\Modules\Iam\Http\Controllers\UserController;
use App\Modules\Platform\Http\Controllers\HealthController;
use App\Modules\Tenancy\Http\Controllers\AcademicYearController;
use App\Modules\Tenancy\Http\Controllers\SchoolController;
use App\Modules\Tenancy\Http\Controllers\SettingController;
use App\Modules\Tenancy\Http\Controllers\TermController;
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

    Route::get('roles', [RoleController::class, 'index'])->middleware('permission:iam.role.read');
    Route::post('roles', [RoleController::class, 'store'])->middleware('permission:iam.role.create');
    Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('permission:iam.role.read');
    Route::patch('roles/{role}', [RoleController::class, 'update'])->middleware('permission:iam.role.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:iam.role.delete');
    Route::put('roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->middleware('permission:iam.role.update');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:iam.audit_log.read');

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
});
