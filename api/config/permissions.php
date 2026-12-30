<?php

/*
| Permission catalogue: module.resource.action. Synced into `permissions` by
| PermissionSeeder, so new keys ship with code and appear in the role editor.
| Keys marked sensitive guard medical, safeguarding and identity data.
|
| `roles` are the nine system role templates (tenant_id NULL, is_system = 1).
| Patterns accept a trailing wildcard: 'crm.*' or 'finance.invoice.*'.
*/

$crud = ['read', 'create', 'update', 'delete'];

return [
    'permissions' => [
        'iam' => [
            'user' => [...$crud],
            'role' => [...$crud],
            'audit_log' => ['read'],
        ],
        'tenancy' => [
            'school' => [...$crud],
            'academic_year' => [...$crud],
            'setting' => ['read', 'update'],
        ],
        'crm' => [
            'lead' => [...$crud, 'export'],
            'follow_up' => ['read', 'create', 'update'],
            'setting' => ['read', 'update'],
            'enquiry_form' => [...$crud],
        ],
        'admissions' => [
            'application' => [...$crud, 'approve'],
            'assessment' => ['read', 'create', 'update'],
            'registration_form' => ['read', 'update'],
        ],
        'students' => [
            'family' => [...$crud],
            'student' => [...$crud, 'export'],
            'medical' => ['read', 'update'],
            'identity' => ['read', 'update'],
            'safeguarding' => ['read', 'update'],
            'document' => ['read', 'create', 'delete'],
        ],
        'academics' => [
            'program' => [...$crud],
            'class' => [...$crud],
            'lesson_plan' => [...$crud, 'approve'],
            'daily_log' => ['read', 'create', 'update'],
            'observation' => ['read', 'create', 'update'],
        ],
        'attendance' => [
            'student' => ['read', 'create', 'update'],
            'staff' => ['read', 'create', 'update'],
        ],
        'staff' => [
            'staff' => [...$crud],
            'leave' => ['read', 'create', 'approve'],
        ],
        'facility' => [
            'room' => [...$crud, 'staff'],
            'care' => ['read', 'create', 'delete'],
            'incident' => ['read', 'create', 'update', 'approve'],
            'safety' => ['read', 'create', 'update'],
            'maintenance' => ['read', 'create', 'update'],
            'equipment' => [...$crud],
        ],
        'daycare' => [
            'enrolment' => ['read', 'create', 'update'],
            'package' => ['read', 'update'],
            'billing' => ['run'],
        ],
        'finance' => [
            'fee_structure' => [...$crud],
            'invoice' => ['read', 'create', 'update', 'approve', 'export'],
            'payment' => ['read', 'create'],
            'refund' => ['read', 'create', 'approve'],
            'discount' => ['read', 'create', 'approve'],
            'expense' => ['read', 'create', 'update', 'approve'],
            'supplier' => [...$crud],
            'ledger' => ['read', 'create', 'approve'],
            'bank' => ['read', 'create', 'update'],
            'vat' => ['read'],
            'payroll' => ['read', 'create', 'approve'],
        ],
        'transport' => [
            'route' => [...$crud],
            'trip' => ['read', 'update'],
        ],
        'communication' => [
            'announcement' => [...$crud],
            'message' => ['read', 'create'],
            'template' => ['read', 'update'],
        ],
        'reports' => [
            'dashboard' => ['read'],
            'report' => ['read', 'export'],
        ],
        'portal' => [
            'child' => ['read'],
            'invoice' => ['read'],
            'payment' => ['create'],
            'message' => ['read', 'create'],
            'document' => ['create'],
        ],
    ],

    'sensitive' => [
        'students.medical.*',
        'students.identity.*',
        'students.safeguarding.*',
    ],

    'roles' => [
        'super_admin' => [
            'name_en' => 'Super Admin', 'name_ar' => 'مدير المنصة',
            'description' => 'Platform operator: tenants, plans and global settings.',
            'permissions' => [],
        ],
        'school_admin' => [
            'name_en' => 'School Admin', 'name_ar' => 'مدير المدرسة',
            'description' => 'Everything in the tenant: users, roles, settings, all modules.',
            'permissions' => ['iam.*', 'tenancy.*', 'crm.*', 'admissions.*', 'students.*', 'academics.*', 'attendance.*', 'staff.*', 'facility.*', 'daycare.*', 'finance.*', 'transport.*', 'communication.*', 'reports.*'],
        ],
        'principal' => [
            'name_en' => 'Principal', 'name_ar' => 'المدير',
            'description' => 'Reads all modules; approves admissions, discounts, refunds and withdrawals.',
            'permissions' => ['iam.user.read', 'iam.audit_log.read', 'tenancy.*.read', 'crm.*.read', 'admissions.*', 'students.*', 'academics.*', 'attendance.*', 'staff.*', 'facility.*', 'daycare.*', 'finance.*.read', 'finance.*.approve', 'transport.*.read', 'communication.*', 'reports.*'],
        ],
        'admission_officer' => [
            'name_en' => 'Admission Officer', 'name_ar' => 'مسؤول القبول',
            'description' => 'CRM leads, follow-ups, applications and assessments; offers, rejections and enrolment need a principal (grant admissions.application.approve to change that).',
            'permissions' => ['tenancy.school.read', 'tenancy.academic_year.read', 'crm.*', 'admissions.application.read', 'admissions.application.create', 'admissions.application.update', 'admissions.assessment.*', 'admissions.registration_form.read', 'academics.program.read', 'academics.class.read', 'communication.message.*', 'reports.dashboard.read'],
        ],
        'accountant' => [
            'name_en' => 'Accountant', 'name_ar' => 'المحاسب',
            'description' => 'Fees, invoices, payments, receipts, refunds and finance reports.',
            'permissions' => ['tenancy.school.read', 'tenancy.academic_year.read', 'finance.*.read', 'finance.*.create', 'finance.*.update', 'finance.invoice.export', 'daycare.enrolment.read', 'daycare.package.read', 'daycare.billing.run', 'students.family.read', 'students.student.read', 'reports.*'],
        ],
        'teacher' => [
            'name_en' => 'Teacher', 'name_ar' => 'المعلم',
            'description' => 'Own classes: roster, attendance, daily logs, observations, lesson plans, parent messages.',
            'permissions' => ['students.student.read', 'students.medical.read', 'academics.class.read', 'academics.lesson_plan.read', 'academics.lesson_plan.create', 'academics.lesson_plan.update', 'academics.daily_log.*', 'academics.observation.*', 'attendance.student.*', 'communication.message.*', 'staff.leave.read', 'staff.leave.create', 'students.document.read', 'facility.room.read', 'facility.room.staff', 'facility.care.*', 'facility.incident.read', 'facility.incident.create', 'facility.incident.update', 'facility.safety.read', 'facility.safety.create', 'facility.safety.update', 'facility.maintenance.read', 'facility.maintenance.create', 'facility.equipment.read'],
        ],
        'receptionist' => [
            'name_en' => 'Receptionist', 'name_ar' => 'موظف الاستقبال',
            'description' => 'Create leads, log visits and calls, check children in and out.',
            'permissions' => ['tenancy.school.read', 'crm.lead.read', 'crm.lead.create', 'crm.lead.update', 'crm.follow_up.*', 'students.student.read', 'attendance.student.*'],
        ],
        'parent' => [
            'name_en' => 'Parent', 'name_ar' => 'ولي الأمر',
            'description' => 'Own children: profile, attendance, daily reports, invoices, payments, messages.',
            'permissions' => ['portal.*'],
        ],
        'driver' => [
            'name_en' => 'Driver', 'name_ar' => 'السائق',
            'description' => "Today's route and trip: mark children boarded and dropped.",
            'permissions' => ['transport.trip.*'],
        ],
    ],
];
