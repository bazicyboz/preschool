<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Foreign keys for every table, added after all tables exist. */
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->foreign('tenant_id', 'schools_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('academic_years', function (Blueprint $table) {
            $table->foreign('tenant_id', 'academic_years_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('terms', function (Blueprint $table) {
            $table->foreign('tenant_id', 'terms_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('academic_year_id', 'terms_academic_year_id_foreign')->references('id')->on('academic_years')->cascadeOnDelete();
        });
        Schema::table('holidays', function (Blueprint $table) {
            $table->foreign('tenant_id', 'holidays_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'holidays_school_id_foreign')->references('id')->on('schools')->nullOnDelete();
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->foreign('tenant_id', 'settings_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'settings_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
        });
        Schema::table('number_sequences', function (Blueprint $table) {
            $table->foreign('tenant_id', 'number_sequences_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('tenant_id', 'users_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('roles', function (Blueprint $table) {
            $table->foreign('tenant_id', 'roles_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('role_permissions', function (Blueprint $table) {
            $table->foreign('role_id', 'role_permissions_role_id_foreign')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id', 'role_permissions_permission_id_foreign')->references('id')->on('permissions')->cascadeOnDelete();
        });
        Schema::table('user_roles', function (Blueprint $table) {
            $table->foreign('tenant_id', 'user_roles_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('user_id', 'user_roles_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('role_id', 'user_roles_role_id_foreign')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('school_id', 'user_roles_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
        });
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->foreign('user_id', 'refresh_tokens_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->foreign('user_id', 'otp_codes_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('auth_tokens', function (Blueprint $table) {
            $table->foreign('user_id', 'auth_tokens_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('tenant_id', 'audit_logs_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('actor_user_id', 'audit_logs_actor_user_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('consents', function (Blueprint $table) {
            $table->foreign('tenant_id', 'consents_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('lead_id', 'consents_lead_id_foreign')->references('id')->on('leads')->nullOnDelete();
            $table->foreign('guardian_id', 'consents_guardian_id_foreign')->references('id')->on('guardians')->nullOnDelete();
            $table->foreign('student_id', 'consents_student_id_foreign')->references('id')->on('students')->nullOnDelete();
        });
        Schema::table('retention_policies', function (Blueprint $table) {
            $table->foreign('tenant_id', 'retention_policies_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('data_requests', function (Blueprint $table) {
            $table->foreign('tenant_id', 'data_requests_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('guardian_id', 'data_requests_guardian_id_foreign')->references('id')->on('guardians')->nullOnDelete();
            $table->foreign('handled_by_id', 'data_requests_handled_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('lead_sources', function (Blueprint $table) {
            $table->foreign('tenant_id', 'lead_sources_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('pipeline_stages', function (Blueprint $table) {
            $table->foreign('tenant_id', 'pipeline_stages_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('enquiry_forms', function (Blueprint $table) {
            $table->foreign('tenant_id', 'enquiry_forms_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'enquiry_forms_school_id_foreign')->references('id')->on('schools')->nullOnDelete();
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->foreign('tenant_id', 'leads_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'leads_school_id_foreign')->references('id')->on('schools')->nullOnDelete();
            $table->foreign('source_id', 'leads_source_id_foreign')->references('id')->on('lead_sources')->nullOnDelete();
            $table->foreign('enquiry_form_id', 'leads_enquiry_form_id_foreign')->references('id')->on('enquiry_forms')->nullOnDelete();
            $table->foreign('stage_id', 'leads_stage_id_foreign')->references('id')->on('pipeline_stages')->restrictOnDelete();
            $table->foreign('assigned_to_id', 'leads_assigned_to_id_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('duplicate_of_id', 'leads_duplicate_of_id_foreign')->references('id')->on('leads')->nullOnDelete();
            $table->foreign('created_by_id', 'leads_created_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('lead_children', function (Blueprint $table) {
            $table->foreign('tenant_id', 'lead_children_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('lead_id', 'lead_children_lead_id_foreign')->references('id')->on('leads')->cascadeOnDelete();
            $table->foreign('program_id', 'lead_children_program_id_foreign')->references('id')->on('programs')->nullOnDelete();
        });
        Schema::table('lead_activities', function (Blueprint $table) {
            $table->foreign('tenant_id', 'lead_activities_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('lead_id', 'lead_activities_lead_id_foreign')->references('id')->on('leads')->cascadeOnDelete();
            $table->foreign('actor_id', 'lead_activities_actor_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->foreign('tenant_id', 'follow_ups_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('lead_id', 'follow_ups_lead_id_foreign')->references('id')->on('leads')->cascadeOnDelete();
            $table->foreign('assigned_to_id', 'follow_ups_assigned_to_id_foreign')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('created_by_id', 'follow_ups_created_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->foreign('tenant_id', 'admission_applications_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'admission_applications_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('lead_id', 'admission_applications_lead_id_foreign')->references('id')->on('leads')->nullOnDelete();
            $table->foreign('lead_child_id', 'admission_applications_lead_child_id_foreign')->references('id')->on('lead_children')->nullOnDelete();
            $table->foreign('family_id', 'admission_applications_family_id_foreign')->references('id')->on('families')->nullOnDelete();
            $table->foreign('academic_year_id', 'admission_applications_academic_year_id_foreign')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('program_id', 'admission_applications_program_id_foreign')->references('id')->on('programs')->restrictOnDelete();
            $table->foreign('decision_by_id', 'admission_applications_decision_by_id_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('student_id', 'admission_applications_student_id_foreign')->references('id')->on('students')->nullOnDelete();
            $table->foreign('assigned_to_id', 'admission_applications_assigned_to_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('application_status_history', function (Blueprint $table) {
            $table->foreign('tenant_id', 'application_status_history_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('application_id', 'application_status_history_application_id_foreign')->references('id')->on('admission_applications')->cascadeOnDelete();
            $table->foreign('changed_by_id', 'application_status_history_changed_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('admission_assessments', function (Blueprint $table) {
            $table->foreign('tenant_id', 'admission_assessments_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('application_id', 'admission_assessments_application_id_foreign')->references('id')->on('admission_applications')->cascadeOnDelete();
            $table->foreign('assessor_id', 'admission_assessments_assessor_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('families', function (Blueprint $table) {
            $table->foreign('tenant_id', 'families_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('guardians', function (Blueprint $table) {
            $table->foreign('tenant_id', 'guardians_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('family_id', 'guardians_family_id_foreign')->references('id')->on('families')->nullOnDelete();
            $table->foreign('user_id', 'guardians_user_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('students', function (Blueprint $table) {
            $table->foreign('tenant_id', 'students_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'students_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('family_id', 'students_family_id_foreign')->references('id')->on('families')->nullOnDelete();
        });
        Schema::table('student_guardians', function (Blueprint $table) {
            $table->foreign('tenant_id', 'student_guardians_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'student_guardians_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('guardian_id', 'student_guardians_guardian_id_foreign')->references('id')->on('guardians')->cascadeOnDelete();
        });
        Schema::table('emergency_contacts', function (Blueprint $table) {
            $table->foreign('tenant_id', 'emergency_contacts_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'emergency_contacts_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
        });
        Schema::table('medical_profiles', function (Blueprint $table) {
            $table->foreign('tenant_id', 'medical_profiles_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'medical_profiles_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
        });
        Schema::table('allergies', function (Blueprint $table) {
            $table->foreign('tenant_id', 'allergies_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'allergies_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
        });
        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreign('tenant_id', 'enrollments_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'enrollments_student_id_foreign')->references('id')->on('students')->restrictOnDelete();
            $table->foreign('academic_year_id', 'enrollments_academic_year_id_foreign')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('class_section_id', 'enrollments_class_section_id_foreign')->references('id')->on('class_sections')->restrictOnDelete();
        });
        Schema::table('student_status_changes', function (Blueprint $table) {
            $table->foreign('tenant_id', 'student_status_changes_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'student_status_changes_student_id_foreign')->references('id')->on('students')->restrictOnDelete();
            $table->foreign('approved_by_id', 'student_status_changes_approved_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('development_domains', function (Blueprint $table) {
            $table->foreign('tenant_id', 'development_domains_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('development_observations', function (Blueprint $table) {
            $table->foreign('tenant_id', 'development_observations_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'development_observations_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('domain_id', 'development_observations_domain_id_foreign')->references('id')->on('development_domains')->restrictOnDelete();
            $table->foreign('term_id', 'development_observations_term_id_foreign')->references('id')->on('terms')->nullOnDelete();
            $table->foreign('observer_id', 'development_observations_observer_id_foreign')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::table('programs', function (Blueprint $table) {
            $table->foreign('tenant_id', 'programs_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('class_sections', function (Blueprint $table) {
            $table->foreign('tenant_id', 'class_sections_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'class_sections_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('academic_year_id', 'class_sections_academic_year_id_foreign')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('program_id', 'class_sections_program_id_foreign')->references('id')->on('programs')->restrictOnDelete();
        });
        Schema::table('class_teachers', function (Blueprint $table) {
            $table->foreign('tenant_id', 'class_teachers_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('class_section_id', 'class_teachers_class_section_id_foreign')->references('id')->on('class_sections')->cascadeOnDelete();
            $table->foreign('staff_id', 'class_teachers_staff_id_foreign')->references('id')->on('staff')->restrictOnDelete();
        });
        Schema::table('learning_areas', function (Blueprint $table) {
            $table->foreign('tenant_id', 'learning_areas_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('lesson_plans', function (Blueprint $table) {
            $table->foreign('tenant_id', 'lesson_plans_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('class_section_id', 'lesson_plans_class_section_id_foreign')->references('id')->on('class_sections')->cascadeOnDelete();
            $table->foreign('learning_area_id', 'lesson_plans_learning_area_id_foreign')->references('id')->on('learning_areas')->nullOnDelete();
            $table->foreign('author_id', 'lesson_plans_author_id_foreign')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by_id', 'lesson_plans_approved_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->foreign('tenant_id', 'activities_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'activities_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('class_section_id', 'activities_class_section_id_foreign')->references('id')->on('class_sections')->nullOnDelete();
            $table->foreign('created_by_id', 'activities_created_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('daily_logs', function (Blueprint $table) {
            $table->foreign('tenant_id', 'daily_logs_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'daily_logs_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('author_id', 'daily_logs_author_id_foreign')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::table('student_attendance', function (Blueprint $table) {
            $table->foreign('tenant_id', 'student_attendance_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'student_attendance_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('class_section_id', 'student_attendance_class_section_id_foreign')->references('id')->on('class_sections')->restrictOnDelete();
            $table->foreign('marked_by_id', 'student_attendance_marked_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('staff_attendance', function (Blueprint $table) {
            $table->foreign('tenant_id', 'staff_attendance_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('staff_id', 'staff_attendance_staff_id_foreign')->references('id')->on('staff')->cascadeOnDelete();
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->foreign('tenant_id', 'departments_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('staff', function (Blueprint $table) {
            $table->foreign('tenant_id', 'staff_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'staff_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('user_id', 'staff_user_id_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('department_id', 'staff_department_id_foreign')->references('id')->on('departments')->nullOnDelete();
        });
        Schema::table('leave_types', function (Blueprint $table) {
            $table->foreign('tenant_id', 'leave_types_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('tenant_id', 'leave_requests_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('staff_id', 'leave_requests_staff_id_foreign')->references('id')->on('staff')->cascadeOnDelete();
            $table->foreign('leave_type_id', 'leave_requests_leave_type_id_foreign')->references('id')->on('leave_types')->restrictOnDelete();
            $table->foreign('approved_by_id', 'leave_requests_approved_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('tax_rates', function (Blueprint $table) {
            $table->foreign('tenant_id', 'tax_rates_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('fee_heads', function (Blueprint $table) {
            $table->foreign('tenant_id', 'fee_heads_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('tax_rate_id', 'fee_heads_tax_rate_id_foreign')->references('id')->on('tax_rates')->nullOnDelete();
        });
        Schema::table('fee_structures', function (Blueprint $table) {
            $table->foreign('tenant_id', 'fee_structures_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'fee_structures_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('academic_year_id', 'fee_structures_academic_year_id_foreign')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('program_id', 'fee_structures_program_id_foreign')->references('id')->on('programs')->restrictOnDelete();
        });
        Schema::table('fee_structure_items', function (Blueprint $table) {
            $table->foreign('tenant_id', 'fee_structure_items_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('fee_structure_id', 'fee_structure_items_fee_structure_id_foreign')->references('id')->on('fee_structures')->cascadeOnDelete();
            $table->foreign('fee_head_id', 'fee_structure_items_fee_head_id_foreign')->references('id')->on('fee_heads')->restrictOnDelete();
        });
        Schema::table('installment_plans', function (Blueprint $table) {
            $table->foreign('tenant_id', 'installment_plans_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('installment_plan_items', function (Blueprint $table) {
            $table->foreign('tenant_id', 'installment_plan_items_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('installment_plan_id', 'installment_plan_items_installment_plan_id_foreign')->references('id')->on('installment_plans')->cascadeOnDelete();
        });
        Schema::table('discounts', function (Blueprint $table) {
            $table->foreign('tenant_id', 'discounts_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('fee_head_id', 'discounts_fee_head_id_foreign')->references('id')->on('fee_heads')->nullOnDelete();
        });
        Schema::table('student_fee_plans', function (Blueprint $table) {
            $table->foreign('tenant_id', 'student_fee_plans_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'student_fee_plans_student_id_foreign')->references('id')->on('students')->restrictOnDelete();
            $table->foreign('academic_year_id', 'student_fee_plans_academic_year_id_foreign')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('fee_structure_id', 'student_fee_plans_fee_structure_id_foreign')->references('id')->on('fee_structures')->restrictOnDelete();
            $table->foreign('installment_plan_id', 'student_fee_plans_installment_plan_id_foreign')->references('id')->on('installment_plans')->nullOnDelete();
            $table->foreign('bill_to_guardian_id', 'student_fee_plans_bill_to_guardian_id_foreign')->references('id')->on('guardians')->nullOnDelete();
        });
        Schema::table('student_discounts', function (Blueprint $table) {
            $table->foreign('tenant_id', 'student_discounts_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'student_discounts_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('discount_id', 'student_discounts_discount_id_foreign')->references('id')->on('discounts')->restrictOnDelete();
            $table->foreign('academic_year_id', 'student_discounts_academic_year_id_foreign')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('approved_by_id', 'student_discounts_approved_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('tenant_id', 'invoices_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'invoices_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('student_id', 'invoices_student_id_foreign')->references('id')->on('students')->nullOnDelete();
            $table->foreign('application_id', 'invoices_application_id_foreign')->references('id')->on('admission_applications')->nullOnDelete();
            $table->foreign('family_id', 'invoices_family_id_foreign')->references('id')->on('families')->nullOnDelete();
            $table->foreign('bill_to_guardian_id', 'invoices_bill_to_guardian_id_foreign')->references('id')->on('guardians')->nullOnDelete();
            $table->foreign('academic_year_id', 'invoices_academic_year_id_foreign')->references('id')->on('academic_years')->nullOnDelete();
            $table->foreign('issued_by_id', 'invoices_issued_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->foreign('tenant_id', 'invoice_lines_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('invoice_id', 'invoice_lines_invoice_id_foreign')->references('id')->on('invoices')->cascadeOnDelete();
            $table->foreign('fee_head_id', 'invoice_lines_fee_head_id_foreign')->references('id')->on('fee_heads')->restrictOnDelete();
            $table->foreign('discount_id', 'invoice_lines_discount_id_foreign')->references('id')->on('discounts')->nullOnDelete();
            $table->foreign('tax_rate_id', 'invoice_lines_tax_rate_id_foreign')->references('id')->on('tax_rates')->nullOnDelete();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('tenant_id', 'payments_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'payments_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('family_id', 'payments_family_id_foreign')->references('id')->on('families')->nullOnDelete();
            $table->foreign('payer_guardian_id', 'payments_payer_guardian_id_foreign')->references('id')->on('guardians')->nullOnDelete();
            $table->foreign('received_by_id', 'payments_received_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->foreign('tenant_id', 'payment_allocations_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('payment_id', 'payment_allocations_payment_id_foreign')->references('id')->on('payments')->cascadeOnDelete();
            $table->foreign('invoice_id', 'payment_allocations_invoice_id_foreign')->references('id')->on('invoices')->restrictOnDelete();
        });
        Schema::table('payment_gateway_events', function (Blueprint $table) {
            $table->foreign('tenant_id', 'payment_gateway_events_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('payment_id', 'payment_gateway_events_payment_id_foreign')->references('id')->on('payments')->nullOnDelete();
        });
        Schema::table('refunds', function (Blueprint $table) {
            $table->foreign('tenant_id', 'refunds_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('payment_id', 'refunds_payment_id_foreign')->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('invoice_id', 'refunds_invoice_id_foreign')->references('id')->on('invoices')->nullOnDelete();
            $table->foreign('requested_by_id', 'refunds_requested_by_id_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('approved_by_id', 'refunds_approved_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('vehicles', function (Blueprint $table) {
            $table->foreign('tenant_id', 'vehicles_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'vehicles_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
        });
        Schema::table('transport_routes', function (Blueprint $table) {
            $table->foreign('tenant_id', 'transport_routes_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'transport_routes_school_id_foreign')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('vehicle_id', 'transport_routes_vehicle_id_foreign')->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('driver_id', 'transport_routes_driver_id_foreign')->references('id')->on('staff')->nullOnDelete();
            $table->foreign('supervisor_id', 'transport_routes_supervisor_id_foreign')->references('id')->on('staff')->nullOnDelete();
        });
        Schema::table('route_stops', function (Blueprint $table) {
            $table->foreign('tenant_id', 'route_stops_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('route_id', 'route_stops_route_id_foreign')->references('id')->on('transport_routes')->cascadeOnDelete();
        });
        Schema::table('student_transport', function (Blueprint $table) {
            $table->foreign('tenant_id', 'student_transport_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'student_transport_student_id_foreign')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('route_id', 'student_transport_route_id_foreign')->references('id')->on('transport_routes')->restrictOnDelete();
            $table->foreign('stop_id', 'student_transport_stop_id_foreign')->references('id')->on('route_stops')->restrictOnDelete();
            $table->foreign('academic_year_id', 'student_transport_academic_year_id_foreign')->references('id')->on('academic_years')->restrictOnDelete();
        });
        Schema::table('trips', function (Blueprint $table) {
            $table->foreign('tenant_id', 'trips_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('route_id', 'trips_route_id_foreign')->references('id')->on('transport_routes')->restrictOnDelete();
            $table->foreign('driver_id', 'trips_driver_id_foreign')->references('id')->on('staff')->nullOnDelete();
        });
        Schema::table('trip_events', function (Blueprint $table) {
            $table->foreign('tenant_id', 'trip_events_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('trip_id', 'trip_events_trip_id_foreign')->references('id')->on('trips')->cascadeOnDelete();
            $table->foreign('student_id', 'trip_events_student_id_foreign')->references('id')->on('students')->nullOnDelete();
            $table->foreign('stop_id', 'trip_events_stop_id_foreign')->references('id')->on('route_stops')->nullOnDelete();
        });
        Schema::table('message_templates', function (Blueprint $table) {
            $table->foreign('tenant_id', 'message_templates_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->foreign('tenant_id', 'announcements_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('school_id', 'announcements_school_id_foreign')->references('id')->on('schools')->nullOnDelete();
            $table->foreign('created_by_id', 'announcements_created_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('announcement_audiences', function (Blueprint $table) {
            $table->foreign('tenant_id', 'announcement_audiences_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('announcement_id', 'announcement_audiences_announcement_id_foreign')->references('id')->on('announcements')->cascadeOnDelete();
        });
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreign('tenant_id', 'notifications_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('user_id', 'notifications_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('template_id', 'notifications_template_id_foreign')->references('id')->on('message_templates')->nullOnDelete();
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreign('tenant_id', 'conversations_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('student_id', 'conversations_student_id_foreign')->references('id')->on('students')->nullOnDelete();
        });
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->foreign('tenant_id', 'conversation_participants_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('conversation_id', 'conversation_participants_conversation_id_foreign')->references('id')->on('conversations')->cascadeOnDelete();
            $table->foreign('user_id', 'conversation_participants_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->foreign('tenant_id', 'messages_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('conversation_id', 'messages_conversation_id_foreign')->references('id')->on('conversations')->cascadeOnDelete();
            $table->foreign('sender_id', 'messages_sender_id_foreign')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('tenant_id', 'documents_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('verified_by_id', 'documents_verified_by_id_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('uploaded_by_id', 'documents_uploaded_by_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('export_jobs', function (Blueprint $table) {
            $table->foreign('tenant_id', 'export_jobs_tenant_id_foreign')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('requested_by_id', 'export_jobs_requested_by_id_foreign')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropForeign('schools_tenant_id_foreign');
        });
        Schema::table('academic_years', function (Blueprint $table) {
            $table->dropForeign('academic_years_tenant_id_foreign');
        });
        Schema::table('terms', function (Blueprint $table) {
            $table->dropForeign('terms_tenant_id_foreign');
            $table->dropForeign('terms_academic_year_id_foreign');
        });
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropForeign('holidays_tenant_id_foreign');
            $table->dropForeign('holidays_school_id_foreign');
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->dropForeign('settings_tenant_id_foreign');
            $table->dropForeign('settings_school_id_foreign');
        });
        Schema::table('number_sequences', function (Blueprint $table) {
            $table->dropForeign('number_sequences_tenant_id_foreign');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('users_tenant_id_foreign');
        });
        Schema::table('roles', function (Blueprint $table) {
            $table->dropForeign('roles_tenant_id_foreign');
        });
        Schema::table('role_permissions', function (Blueprint $table) {
            $table->dropForeign('role_permissions_role_id_foreign');
            $table->dropForeign('role_permissions_permission_id_foreign');
        });
        Schema::table('user_roles', function (Blueprint $table) {
            $table->dropForeign('user_roles_tenant_id_foreign');
            $table->dropForeign('user_roles_user_id_foreign');
            $table->dropForeign('user_roles_role_id_foreign');
            $table->dropForeign('user_roles_school_id_foreign');
        });
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->dropForeign('refresh_tokens_user_id_foreign');
        });
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->dropForeign('otp_codes_user_id_foreign');
        });
        Schema::table('auth_tokens', function (Blueprint $table) {
            $table->dropForeign('auth_tokens_user_id_foreign');
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign('audit_logs_tenant_id_foreign');
            $table->dropForeign('audit_logs_actor_user_id_foreign');
        });
        Schema::table('consents', function (Blueprint $table) {
            $table->dropForeign('consents_tenant_id_foreign');
            $table->dropForeign('consents_lead_id_foreign');
            $table->dropForeign('consents_guardian_id_foreign');
            $table->dropForeign('consents_student_id_foreign');
        });
        Schema::table('retention_policies', function (Blueprint $table) {
            $table->dropForeign('retention_policies_tenant_id_foreign');
        });
        Schema::table('data_requests', function (Blueprint $table) {
            $table->dropForeign('data_requests_tenant_id_foreign');
            $table->dropForeign('data_requests_guardian_id_foreign');
            $table->dropForeign('data_requests_handled_by_id_foreign');
        });
        Schema::table('lead_sources', function (Blueprint $table) {
            $table->dropForeign('lead_sources_tenant_id_foreign');
        });
        Schema::table('pipeline_stages', function (Blueprint $table) {
            $table->dropForeign('pipeline_stages_tenant_id_foreign');
        });
        Schema::table('enquiry_forms', function (Blueprint $table) {
            $table->dropForeign('enquiry_forms_tenant_id_foreign');
            $table->dropForeign('enquiry_forms_school_id_foreign');
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->dropForeign('leads_tenant_id_foreign');
            $table->dropForeign('leads_school_id_foreign');
            $table->dropForeign('leads_source_id_foreign');
            $table->dropForeign('leads_enquiry_form_id_foreign');
            $table->dropForeign('leads_stage_id_foreign');
            $table->dropForeign('leads_assigned_to_id_foreign');
            $table->dropForeign('leads_duplicate_of_id_foreign');
            $table->dropForeign('leads_created_by_id_foreign');
        });
        Schema::table('lead_children', function (Blueprint $table) {
            $table->dropForeign('lead_children_tenant_id_foreign');
            $table->dropForeign('lead_children_lead_id_foreign');
            $table->dropForeign('lead_children_program_id_foreign');
        });
        Schema::table('lead_activities', function (Blueprint $table) {
            $table->dropForeign('lead_activities_tenant_id_foreign');
            $table->dropForeign('lead_activities_lead_id_foreign');
            $table->dropForeign('lead_activities_actor_id_foreign');
        });
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->dropForeign('follow_ups_tenant_id_foreign');
            $table->dropForeign('follow_ups_lead_id_foreign');
            $table->dropForeign('follow_ups_assigned_to_id_foreign');
            $table->dropForeign('follow_ups_created_by_id_foreign');
        });
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropForeign('admission_applications_tenant_id_foreign');
            $table->dropForeign('admission_applications_school_id_foreign');
            $table->dropForeign('admission_applications_lead_id_foreign');
            $table->dropForeign('admission_applications_lead_child_id_foreign');
            $table->dropForeign('admission_applications_family_id_foreign');
            $table->dropForeign('admission_applications_academic_year_id_foreign');
            $table->dropForeign('admission_applications_program_id_foreign');
            $table->dropForeign('admission_applications_decision_by_id_foreign');
            $table->dropForeign('admission_applications_student_id_foreign');
            $table->dropForeign('admission_applications_assigned_to_id_foreign');
        });
        Schema::table('application_status_history', function (Blueprint $table) {
            $table->dropForeign('application_status_history_tenant_id_foreign');
            $table->dropForeign('application_status_history_application_id_foreign');
            $table->dropForeign('application_status_history_changed_by_id_foreign');
        });
        Schema::table('admission_assessments', function (Blueprint $table) {
            $table->dropForeign('admission_assessments_tenant_id_foreign');
            $table->dropForeign('admission_assessments_application_id_foreign');
            $table->dropForeign('admission_assessments_assessor_id_foreign');
        });
        Schema::table('families', function (Blueprint $table) {
            $table->dropForeign('families_tenant_id_foreign');
        });
        Schema::table('guardians', function (Blueprint $table) {
            $table->dropForeign('guardians_tenant_id_foreign');
            $table->dropForeign('guardians_family_id_foreign');
            $table->dropForeign('guardians_user_id_foreign');
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign('students_tenant_id_foreign');
            $table->dropForeign('students_school_id_foreign');
            $table->dropForeign('students_family_id_foreign');
        });
        Schema::table('student_guardians', function (Blueprint $table) {
            $table->dropForeign('student_guardians_tenant_id_foreign');
            $table->dropForeign('student_guardians_student_id_foreign');
            $table->dropForeign('student_guardians_guardian_id_foreign');
        });
        Schema::table('emergency_contacts', function (Blueprint $table) {
            $table->dropForeign('emergency_contacts_tenant_id_foreign');
            $table->dropForeign('emergency_contacts_student_id_foreign');
        });
        Schema::table('medical_profiles', function (Blueprint $table) {
            $table->dropForeign('medical_profiles_tenant_id_foreign');
            $table->dropForeign('medical_profiles_student_id_foreign');
        });
        Schema::table('allergies', function (Blueprint $table) {
            $table->dropForeign('allergies_tenant_id_foreign');
            $table->dropForeign('allergies_student_id_foreign');
        });
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropForeign('enrollments_tenant_id_foreign');
            $table->dropForeign('enrollments_student_id_foreign');
            $table->dropForeign('enrollments_academic_year_id_foreign');
            $table->dropForeign('enrollments_class_section_id_foreign');
        });
        Schema::table('student_status_changes', function (Blueprint $table) {
            $table->dropForeign('student_status_changes_tenant_id_foreign');
            $table->dropForeign('student_status_changes_student_id_foreign');
            $table->dropForeign('student_status_changes_approved_by_id_foreign');
        });
        Schema::table('development_domains', function (Blueprint $table) {
            $table->dropForeign('development_domains_tenant_id_foreign');
        });
        Schema::table('development_observations', function (Blueprint $table) {
            $table->dropForeign('development_observations_tenant_id_foreign');
            $table->dropForeign('development_observations_student_id_foreign');
            $table->dropForeign('development_observations_domain_id_foreign');
            $table->dropForeign('development_observations_term_id_foreign');
            $table->dropForeign('development_observations_observer_id_foreign');
        });
        Schema::table('programs', function (Blueprint $table) {
            $table->dropForeign('programs_tenant_id_foreign');
        });
        Schema::table('class_sections', function (Blueprint $table) {
            $table->dropForeign('class_sections_tenant_id_foreign');
            $table->dropForeign('class_sections_school_id_foreign');
            $table->dropForeign('class_sections_academic_year_id_foreign');
            $table->dropForeign('class_sections_program_id_foreign');
        });
        Schema::table('class_teachers', function (Blueprint $table) {
            $table->dropForeign('class_teachers_tenant_id_foreign');
            $table->dropForeign('class_teachers_class_section_id_foreign');
            $table->dropForeign('class_teachers_staff_id_foreign');
        });
        Schema::table('learning_areas', function (Blueprint $table) {
            $table->dropForeign('learning_areas_tenant_id_foreign');
        });
        Schema::table('lesson_plans', function (Blueprint $table) {
            $table->dropForeign('lesson_plans_tenant_id_foreign');
            $table->dropForeign('lesson_plans_class_section_id_foreign');
            $table->dropForeign('lesson_plans_learning_area_id_foreign');
            $table->dropForeign('lesson_plans_author_id_foreign');
            $table->dropForeign('lesson_plans_approved_by_id_foreign');
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->dropForeign('activities_tenant_id_foreign');
            $table->dropForeign('activities_school_id_foreign');
            $table->dropForeign('activities_class_section_id_foreign');
            $table->dropForeign('activities_created_by_id_foreign');
        });
        Schema::table('daily_logs', function (Blueprint $table) {
            $table->dropForeign('daily_logs_tenant_id_foreign');
            $table->dropForeign('daily_logs_student_id_foreign');
            $table->dropForeign('daily_logs_author_id_foreign');
        });
        Schema::table('student_attendance', function (Blueprint $table) {
            $table->dropForeign('student_attendance_tenant_id_foreign');
            $table->dropForeign('student_attendance_student_id_foreign');
            $table->dropForeign('student_attendance_class_section_id_foreign');
            $table->dropForeign('student_attendance_marked_by_id_foreign');
        });
        Schema::table('staff_attendance', function (Blueprint $table) {
            $table->dropForeign('staff_attendance_tenant_id_foreign');
            $table->dropForeign('staff_attendance_staff_id_foreign');
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign('departments_tenant_id_foreign');
        });
        Schema::table('staff', function (Blueprint $table) {
            $table->dropForeign('staff_tenant_id_foreign');
            $table->dropForeign('staff_school_id_foreign');
            $table->dropForeign('staff_user_id_foreign');
            $table->dropForeign('staff_department_id_foreign');
        });
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropForeign('leave_types_tenant_id_foreign');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign('leave_requests_tenant_id_foreign');
            $table->dropForeign('leave_requests_staff_id_foreign');
            $table->dropForeign('leave_requests_leave_type_id_foreign');
            $table->dropForeign('leave_requests_approved_by_id_foreign');
        });
        Schema::table('tax_rates', function (Blueprint $table) {
            $table->dropForeign('tax_rates_tenant_id_foreign');
        });
        Schema::table('fee_heads', function (Blueprint $table) {
            $table->dropForeign('fee_heads_tenant_id_foreign');
            $table->dropForeign('fee_heads_tax_rate_id_foreign');
        });
        Schema::table('fee_structures', function (Blueprint $table) {
            $table->dropForeign('fee_structures_tenant_id_foreign');
            $table->dropForeign('fee_structures_school_id_foreign');
            $table->dropForeign('fee_structures_academic_year_id_foreign');
            $table->dropForeign('fee_structures_program_id_foreign');
        });
        Schema::table('fee_structure_items', function (Blueprint $table) {
            $table->dropForeign('fee_structure_items_tenant_id_foreign');
            $table->dropForeign('fee_structure_items_fee_structure_id_foreign');
            $table->dropForeign('fee_structure_items_fee_head_id_foreign');
        });
        Schema::table('installment_plans', function (Blueprint $table) {
            $table->dropForeign('installment_plans_tenant_id_foreign');
        });
        Schema::table('installment_plan_items', function (Blueprint $table) {
            $table->dropForeign('installment_plan_items_tenant_id_foreign');
            $table->dropForeign('installment_plan_items_installment_plan_id_foreign');
        });
        Schema::table('discounts', function (Blueprint $table) {
            $table->dropForeign('discounts_tenant_id_foreign');
            $table->dropForeign('discounts_fee_head_id_foreign');
        });
        Schema::table('student_fee_plans', function (Blueprint $table) {
            $table->dropForeign('student_fee_plans_tenant_id_foreign');
            $table->dropForeign('student_fee_plans_student_id_foreign');
            $table->dropForeign('student_fee_plans_academic_year_id_foreign');
            $table->dropForeign('student_fee_plans_fee_structure_id_foreign');
            $table->dropForeign('student_fee_plans_installment_plan_id_foreign');
            $table->dropForeign('student_fee_plans_bill_to_guardian_id_foreign');
        });
        Schema::table('student_discounts', function (Blueprint $table) {
            $table->dropForeign('student_discounts_tenant_id_foreign');
            $table->dropForeign('student_discounts_student_id_foreign');
            $table->dropForeign('student_discounts_discount_id_foreign');
            $table->dropForeign('student_discounts_academic_year_id_foreign');
            $table->dropForeign('student_discounts_approved_by_id_foreign');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign('invoices_tenant_id_foreign');
            $table->dropForeign('invoices_school_id_foreign');
            $table->dropForeign('invoices_student_id_foreign');
            $table->dropForeign('invoices_application_id_foreign');
            $table->dropForeign('invoices_family_id_foreign');
            $table->dropForeign('invoices_bill_to_guardian_id_foreign');
            $table->dropForeign('invoices_academic_year_id_foreign');
            $table->dropForeign('invoices_issued_by_id_foreign');
        });
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropForeign('invoice_lines_tenant_id_foreign');
            $table->dropForeign('invoice_lines_invoice_id_foreign');
            $table->dropForeign('invoice_lines_fee_head_id_foreign');
            $table->dropForeign('invoice_lines_discount_id_foreign');
            $table->dropForeign('invoice_lines_tax_rate_id_foreign');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign('payments_tenant_id_foreign');
            $table->dropForeign('payments_school_id_foreign');
            $table->dropForeign('payments_family_id_foreign');
            $table->dropForeign('payments_payer_guardian_id_foreign');
            $table->dropForeign('payments_received_by_id_foreign');
        });
        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->dropForeign('payment_allocations_tenant_id_foreign');
            $table->dropForeign('payment_allocations_payment_id_foreign');
            $table->dropForeign('payment_allocations_invoice_id_foreign');
        });
        Schema::table('payment_gateway_events', function (Blueprint $table) {
            $table->dropForeign('payment_gateway_events_tenant_id_foreign');
            $table->dropForeign('payment_gateway_events_payment_id_foreign');
        });
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropForeign('refunds_tenant_id_foreign');
            $table->dropForeign('refunds_payment_id_foreign');
            $table->dropForeign('refunds_invoice_id_foreign');
            $table->dropForeign('refunds_requested_by_id_foreign');
            $table->dropForeign('refunds_approved_by_id_foreign');
        });
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropForeign('vehicles_tenant_id_foreign');
            $table->dropForeign('vehicles_school_id_foreign');
        });
        Schema::table('transport_routes', function (Blueprint $table) {
            $table->dropForeign('transport_routes_tenant_id_foreign');
            $table->dropForeign('transport_routes_school_id_foreign');
            $table->dropForeign('transport_routes_vehicle_id_foreign');
            $table->dropForeign('transport_routes_driver_id_foreign');
            $table->dropForeign('transport_routes_supervisor_id_foreign');
        });
        Schema::table('route_stops', function (Blueprint $table) {
            $table->dropForeign('route_stops_tenant_id_foreign');
            $table->dropForeign('route_stops_route_id_foreign');
        });
        Schema::table('student_transport', function (Blueprint $table) {
            $table->dropForeign('student_transport_tenant_id_foreign');
            $table->dropForeign('student_transport_student_id_foreign');
            $table->dropForeign('student_transport_route_id_foreign');
            $table->dropForeign('student_transport_stop_id_foreign');
            $table->dropForeign('student_transport_academic_year_id_foreign');
        });
        Schema::table('trips', function (Blueprint $table) {
            $table->dropForeign('trips_tenant_id_foreign');
            $table->dropForeign('trips_route_id_foreign');
            $table->dropForeign('trips_driver_id_foreign');
        });
        Schema::table('trip_events', function (Blueprint $table) {
            $table->dropForeign('trip_events_tenant_id_foreign');
            $table->dropForeign('trip_events_trip_id_foreign');
            $table->dropForeign('trip_events_student_id_foreign');
            $table->dropForeign('trip_events_stop_id_foreign');
        });
        Schema::table('message_templates', function (Blueprint $table) {
            $table->dropForeign('message_templates_tenant_id_foreign');
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropForeign('announcements_tenant_id_foreign');
            $table->dropForeign('announcements_school_id_foreign');
            $table->dropForeign('announcements_created_by_id_foreign');
        });
        Schema::table('announcement_audiences', function (Blueprint $table) {
            $table->dropForeign('announcement_audiences_tenant_id_foreign');
            $table->dropForeign('announcement_audiences_announcement_id_foreign');
        });
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign('notifications_tenant_id_foreign');
            $table->dropForeign('notifications_user_id_foreign');
            $table->dropForeign('notifications_template_id_foreign');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropForeign('conversations_tenant_id_foreign');
            $table->dropForeign('conversations_student_id_foreign');
        });
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->dropForeign('conversation_participants_tenant_id_foreign');
            $table->dropForeign('conversation_participants_conversation_id_foreign');
            $table->dropForeign('conversation_participants_user_id_foreign');
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->dropForeign('messages_tenant_id_foreign');
            $table->dropForeign('messages_conversation_id_foreign');
            $table->dropForeign('messages_sender_id_foreign');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign('documents_tenant_id_foreign');
            $table->dropForeign('documents_verified_by_id_foreign');
            $table->dropForeign('documents_uploaded_by_id_foreign');
        });
        Schema::table('export_jobs', function (Blueprint $table) {
            $table->dropForeign('export_jobs_tenant_id_foreign');
            $table->dropForeign('export_jobs_requested_by_id_foreign');
        });
    }
};
