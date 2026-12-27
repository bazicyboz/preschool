// Sample users, roles and permissions for the Users page preview.
const role = (id, key, en, ar, count, permissions, is_system = true) => ({ id, key, name_en: en, name_ar: ar, description: null, is_system, users_count: count, permissions });
const perms = {
  crm: ["crm.lead.read", "crm.lead.create", "crm.lead.update", "crm.follow_up.read", "crm.follow_up.create"],
  admissions: ["admissions.application.read", "admissions.application.create", "admissions.application.approve"],
  students: ["students.student.read", "students.student.create", "students.family.read", "students.medical.read"],
  attendance: ["attendance.student.read", "attendance.student.create", "attendance.staff.read"],
  academics: ["academics.lesson_plan.read", "academics.lesson_plan.create", "academics.lesson_plan.approve", "academics.daily_log.read", "academics.daily_log.create"],
  staff: ["staff.leave.read", "staff.leave.create", "staff.leave.approve"],
  finance: ["finance.invoice.read", "finance.invoice.create", "finance.invoice.export", "finance.refund.approve", "finance.payment.read"],
  transport: ["transport.trip.read", "transport.trip.update"],
  reports: ["reports.report.read", "reports.report.export", "reports.dashboard.read"],
  iam: ["iam.user.read", "iam.user.create", "iam.user.update", "iam.role.read", "iam.role.update"],
  portal: ["portal.child.read", "portal.invoice.read"],
};
const all = Object.values(perms).flat();
export const roles = [
  role("r1", "school_admin", "School Admin", "مدير المدرسة", 1, all),
  role("r2", "principal", "Principal", "المدير", 1, all.filter((k) => !k.startsWith("iam.") || k.endsWith(".read")).filter((k) => !k.startsWith("portal."))),
  role("r3", "admission_officer", "Admission Officer", "مسؤول القبول", 1, [...perms.crm, "admissions.application.read", "admissions.application.create"]),
  role("r4", "accountant", "Accountant", "المحاسب", 1, [...perms.finance.filter((k) => !k.endsWith("approve")), "students.student.read", "students.family.read"]),
  role("r5", "teacher", "Teacher", "المعلم", 3, ["students.student.read", "students.medical.read", "attendance.student.read", "attendance.student.create", "academics.lesson_plan.read", "academics.lesson_plan.create", "academics.daily_log.read", "academics.daily_log.create", "staff.leave.read", "staff.leave.create"]),
  role("r6", "receptionist", "Receptionist", "موظف الاستقبال", 2, ["crm.lead.read", "crm.lead.create", "crm.lead.update", "crm.follow_up.read", "crm.follow_up.create", "students.student.read", "attendance.student.read", "attendance.student.create"]),
  role("r7", "parent", "Parent", "ولي الأمر", 2, perms.portal),
  role("r8", "driver", "Driver", "السائق", 1, perms.transport),
];
export const permissions = Object.fromEntries(Object.entries(perms).map(([module, keys]) => [module, keys.map((key) => ({ key, module }))]));
const a = (roleId, school = "s1") => {
  const r = roles.find((x) => x.id === roleId);
  return { assignment_id: `${roleId}-${school}`, role_id: r.id, role_key: r.key, role_name_en: r.name_en, role_name_ar: r.name_ar, school_id: school };
};
const u = (id, first, last, email, phone, status, assignments, last_login_at, extra = {}) => ({
  id, first_name: first, last_name: last, full_name: `${first} ${last}`, email, phone, preferred_locale: "en", status, last_login_at, roles: assignments, linked_children: [], ...extra,
});
const ago = (h) => new Date(Date.now() - h * 36e5).toISOString();
export const users = {
  data: [
    u("u1", "Aisha", "Al Mansoori", "aisha@littlestars.ae", "+971501112233", "ACTIVE", [a("r1", null)], ago(2)),
    u("u8", "Amna", "Al Nuaimi", "amna@example.com", "+971501110000", "ACTIVE", [a("r7")], ago(5), { linked_children: [{ id: "c1", name_en: "Maitha Al Nuaimi", name_ar: "ميثاء" }, { id: "c2", name_en: "Hessa Al Nuaimi", name_ar: "حصة" }] }),
    u("u9", "Daniel", "Shah", "daniel.shah@example.com", "+971549005656", "INVITED", [a("r7")], null, { linked_children: [{ id: "c3", name_en: "Aarav Shah", name_ar: null }] }),
    u("u5", "Fatima", "Khan", "fatima@littlestars.ae", "+971505129090", "ACTIVE", [a("r5")], ago(7)),
    u("u11", "Khalid", "Rahman", "khalid@littlestars.ae", "+971503334545", "DISABLED", [a("r5")], ago(1300)),
    u("u6", "Maria", "Santos", "maria@littlestars.ae", "+971566001212", "SUSPENDED", [a("r6")], ago(170)),
    u("u10", "Noura", "Al Ali", "noura@littlestars.ae", "+971552228080", "INVITED", [a("r5")], null),
    u("u3", "Omar", "Haddad", "omar@littlestars.ae", "+971553004411", "ACTIVE", [a("r3"), a("r6")], ago(26)),
    u("u4", "Priya", "Nair", "priya@littlestars.ae", "+971524107788", "ACTIVE", [a("r4", null)], ago(1)),
    u("u7", "Rashid", "Khan", null, "+971507003434", "ACTIVE", [a("r8")], ago(3)),
    u("u2", "Sarah", "Thomas", "sarah@littlestars.ae", "+971502221100", "ACTIVE", [a("r2")], ago(3)),
  ],
  meta: { current_page: 1, last_page: 1, total: 11, per_page: 25 },
};
