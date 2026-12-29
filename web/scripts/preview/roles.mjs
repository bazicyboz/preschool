// Sample dashboards for each login, shaped like the real API's answers.
// The preview server switches between them with GET /__role/<view>.
export function roles(days) {
  const today = days.at(-1);
  const at = (hh, mm) => `${today}T${String(hh - 4).padStart(2, "0")}:${mm}:00Z`;
  const series = (values) => days.map((date, i) => ({ date, value: values[i] }));
  const trends = {
    attendance: series([91, 93, null, 94, 92, 95, 90, 93, 96, 92, 94, 91, 95, 92]),
    enquiries: series([3, 5, 2, 6, 4, 1, 0, 7, 5, 4, 8, 6, 3, 5]),
    collections: series([4200, 9800, 3100, 12600, 7400, 0, 0, 15800, 6200, 5400, 11200, 8900, 4100, 12600]),
  };
  const t = (key, extra, visible = true) => ({ key, visible, link: "/", ...extra });
  const me = (first, last, permissions) => ({
    user: { id: "u1", first_name: first, last_name: last, email: "user@example.com", preferred_locale: "en" },
    tenant: { id: "t1", name: "Little Stars Nursery Group", slug: "demo" },
    schools: [{ id: "s1", code: "JLT", name_en: "Little Stars Nursery, JLT", name_ar: null }],
    permissions,
  });
  const office = ["reports.dashboard.read", "reports.report.read", "crm.lead.read", "crm.lead.create", "crm.follow_up.read", "attendance.student.read"];
  const approvals = [
    { type: "refund", count: 2, link: "/refunds", items: [{ id: "r1", title: "RFD-000012", amount: "1500.00", detail: "Sibling discount applied late" }, { id: "r2", title: "RFD-000013", amount: "350.00", detail: "Duplicate bus fee" }] },
    { type: "leave", count: 1, link: "/leave-requests", items: [{ id: "l1", title: "Fatima Khan", start_date: today, end_date: today }] },
    { type: "admission", count: 1, link: "/applications", items: [{ id: "a1", title: "ADM-000031", detail: "Maitha Al Nuaimi" }] },
    { type: "lesson_plan", count: 1, link: "/lesson-plans", items: [{ id: "p1", title: "FS1 A", detail: "2026-12-28" }] },
  ];
  const board = (view, tiles, extra = {}) => ({ date: today, view, customised: false, tiles, approvals: [], lists: [], trends: {}, ...extra });

  return {
    admin: {
      me: me("Aisha", "Al Mansoori", [...office, "tenancy.setting.read", "tenancy.setting.update", "tenancy.school.read", "tenancy.school.create", "tenancy.school.update", "tenancy.academic_year.read", "tenancy.academic_year.create", "tenancy.academic_year.update", "iam.audit_log.read", "crm.setting.read", "crm.setting.update", "admissions.registration_form.read", "admissions.registration_form.update", "facility.room.read", "facility.room.create", "facility.room.update", "facility.room.staff", "facility.care.read", "facility.care.create", "facility.care.delete", "facility.incident.read", "facility.incident.create", "facility.incident.update", "facility.incident.approve", "facility.safety.read", "facility.safety.create", "facility.safety.update", "facility.maintenance.read", "facility.maintenance.create", "facility.maintenance.update", "facility.equipment.read", "facility.equipment.create", "facility.equipment.update", "admissions.application.read", "admissions.application.create", "admissions.application.update", "admissions.application.approve", "admissions.assessment.read", "admissions.assessment.create", "admissions.assessment.update", "students.student.read", "students.student.create", "students.student.update", "students.family.read", "students.family.create", "students.family.update", "students.medical.read", "students.medical.update", "students.document.read", "students.document.create", "academics.class.read", "academics.class.create", "attendance.student.create", "attendance.student.update", "attendance.staff.update", "finance.invoice.read", "finance.invoice.create", "finance.invoice.update", "finance.invoice.approve", "finance.payment.read", "finance.payment.create", "finance.refund.read", "finance.refund.create", "finance.refund.approve", "finance.fee_structure.read", "finance.fee_structure.create", "finance.fee_structure.update", "finance.discount.create", "finance.discount.read", "staff.staff.read", "staff.staff.create", "staff.staff.update", "staff.leave.read", "staff.leave.create", "staff.leave.approve", "academics.lesson_plan.read", "academics.lesson_plan.create", "academics.lesson_plan.update", "academics.lesson_plan.approve", "academics.lesson_plan.delete", "academics.daily_log.read", "academics.daily_log.update", "academics.observation.read", "academics.observation.create", "academics.observation.update", "transport.route.read", "transport.route.create", "transport.route.update", "communication.message.read", "communication.message.create", "communication.announcement.read", "communication.announcement.create", "iam.user.read", "iam.user.create", "iam.user.update", "daycare.enrolment.read", "daycare.enrolment.create", "daycare.enrolment.update", "daycare.package.read", "daycare.package.update", "daycare.billing.run", "academics.program.read", "academics.program.create", "iam.role.read", "iam.role.create", "iam.role.update", "attendance.staff.read", "finance.invoice.read", "finance.payment.read", "admissions.application.read", "staff.leave.read"]),
      dashboard: board("admin", [
        t("children_present", { value: 96, of: 104, not_marked: 3 }), t("staff_in", { value: 21, of: 23 }),
        t("fees_overdue", { value: 14, amount: "48250.00", currency: "AED" }), t("new_enquiries", { value: 5, this_week: 27 }),
        t("follow_ups_due", { value: 9, overdue: 2 }), t("applications_to_review", { value: 6 }),
        t("collected_today", { value: 4, amount: "12600.00", currency: "AED" }, false), t("leave_today", { value: 1 }, false),
      ], { approvals: approvals.slice(0, 3), trends }),
    },
    principal: {
      me: me("Sarah", "Thomas", office),
      dashboard: board("principal", [
        t("children_present", { value: 96, of: 104, not_marked: 3 }), t("staff_in", { value: 21, of: 23 }),
        t("applications_to_review", { value: 6 }), t("lesson_plans_to_approve", { value: 3 }),
        t("leave_requests_pending", { value: 2 }), t("observations_week", { value: 38, shared: 24 }),
        t("fees_overdue", { value: 14, amount: "48250.00", currency: "AED" }), t("leave_today", { value: 1 }),
      ], { approvals: [approvals[2], approvals[1], approvals[3], approvals[0]], trends: { attendance: trends.attendance, enquiries: trends.enquiries } }),
    },
    admissions: {
      me: me("Omar", "Haddad", office),
      dashboard: board("admissions", [
        t("new_enquiries", { value: 5, this_week: 27 }), t("follow_ups_due", { value: 9, overdue: 2 }),
        t("applications_to_review", { value: 6 }), t("converted_month", { value: 11, of: 61 }),
        t("tours_week", { value: 7 }), t("offers_out", { value: 4 }), t("waitlisted", { value: 7 }), t("lost_month", { value: 3 }),
      ], {
        trends: { enquiries: trends.enquiries },
        lists: [{ type: "follow_ups", count: 9, link: "/leads", items: [
          { id: "f1", title: "Reem Al Suwaidi", kind: "CALL", at: at(9, "00"), late: true },
          { id: "f2", title: "Daniel Shah", kind: "VISIT", at: at(10, "30") },
          { id: "f3", title: "Hind Al Marri", kind: "WHATSAPP", at: at(12, "00") },
          { id: "f4", title: "Yousef Karim", kind: "MEETING", at: at(14, "00") },
        ] }],
      }),
    },
    accounts: {
      me: me("Priya", "Nair", ["reports.dashboard.read", "reports.report.read", "finance.invoice.read", "finance.payment.read"]),
      dashboard: board("accounts", [
        t("collected_today", { value: 4, amount: "12600.00", currency: "AED" }), t("fees_overdue", { value: 14, amount: "48250.00", currency: "AED" }),
        t("collected_month", { value: 61, amount: "186400.00", due: "240000.00", currency: "AED" }), t("invoices_due_week", { value: 22, amount: "92400.00", currency: "AED" }),
        t("refunds_to_pay", { value: 1, amount: "350.00", currency: "AED" }), t("discounts_pending", { value: 2 }),
        t("invoices_draft", { value: 16 }), t("payments_pending", { value: 3, amount: "9800.00", currency: "AED" }),
      ], {
        trends: { collections: trends.collections },
        lists: [
          { type: "refunds_to_pay", count: 1, link: "/refunds", items: [{ id: "r1", title: "RFD-000011", amount: "350.00", detail: "Duplicate bus fee" }] },
          { type: "overdue", count: 14, link: "/invoices", items: [{ id: "i1", title: "INV-000187", detail: "Al Nuaimi family", amount: "6200.00", at: "2026-09-15" }, { id: "i2", title: "INV-000192", detail: "Shah family", amount: "4200.00", at: "2026-10-01" }] },
          { type: "drafts", count: 16, link: "/invoices", items: [{ id: "d1", title: "INV-000301", detail: "Term 2", amount: "4200.00", at: "2027-01-04" }] },
        ],
      }),
    },
    teacher: {
      me: me("Fatima", "Khan", ["facility.room.read", "facility.room.staff", "facility.care.read", "facility.care.create", "facility.care.delete", "facility.incident.read", "facility.incident.create", "facility.safety.read", "facility.safety.create", "facility.maintenance.read", "facility.maintenance.create", "facility.equipment.read", "attendance.student.read", "academics.class.read", "academics.daily_log.read", "academics.daily_log.update", "academics.daily_log.create", "communication.message.read", "students.medical.read"]),
      dashboard: board("teacher", [
        t("class_present", { value: 18, of: 20, not_marked: 0 }), t("daily_logs_to_write", { value: 6, of: 18 }),
        t("unread_messages", { value: 3, conversations: 2 }), t("my_observations_week", { value: 11, shared: 7 }),
        t("lesson_plans_next_week", { value: 0, of: 1 }), t("class_allergies", { value: 3, severe: 1 }), t("class_picked_up", { value: 2 }),
      ], {
        lists: [
          { type: "allergies", count: 3, link: "/students", items: [{ id: "a1", title: "Maitha Al Nuaimi", kind: "SEVERE", detail: "Peanuts" }, { id: "a2", title: "Zayed Al Hashimi", kind: "MILD", detail: "Dust" }] },
          { type: "activities", count: 1, link: "/activities", items: [{ id: "ac1", title: "Sand and water play", detail: "Outdoor area B", at: at(10, "00") }] },
          { type: "messages", count: 3, link: "/messages", items: [{ id: "m1", title: "Pickup today", at: at(8, "12"), unread: 2 }, { id: "m2", title: "Lunch box", at: at(7, "40"), unread: 1 }] },
        ],
      }),
    },
    reception: {
      me: me("Maria", "Santos", ["crm.lead.read", "crm.lead.create", "crm.follow_up.read", "attendance.student.read"]),
      dashboard: board("reception", [
        t("children_present", { value: 96, of: 104, not_marked: 8 }), t("picked_up", { value: 12 }),
        t("late_arrivals", { value: 4 }), t("new_enquiries", { value: 5, this_week: 27 }),
        t("follow_ups_due", { value: 3, overdue: 0 }), t("tours_today", { value: 2 }),
      ], {
        lists: [
          { type: "tours", count: 2, link: "/leads", items: [{ id: "t1", title: "Daniel Shah", at: at(10, "30") }, { id: "t2", title: "Noura Al Ali", at: at(15, "00") }] },
          { type: "late", count: 4, link: "/attendance", items: [{ id: "l1", title: "Zayed Al Hashimi", detail: "FS2 A", at: at(8, "40") }, { id: "l2", title: "Hessa Al Nuaimi", detail: "FS1 B", at: at(8, "22") }] },
        ],
      }),
    },
    driver: {
      me: me("Rashid", "Khan", ["transport.trip.read", "transport.trip.update"]),
      dashboard: board("driver", [
        t("trips_today", { value: 1, of: 2 }), t("children_on_board", { value: 9, of: 14 }),
        t("next_stop", { value: 1, name: "Villa 12, Jumeirah 2", time: "13:35", children: 2 }), t("not_riding", { value: 2 }),
      ], {
        lists: [{ type: "stops", count: 3, link: "/driver", items: [
          { id: "s1", name: "Villa 12, Jumeirah 2", time: "13:35", children: 2, detail: "Maitha, Hessa" },
          { id: "s2", name: "Park gate, Al Wasl", time: "13:42", children: 1, detail: "Zayed" },
          { id: "s3", name: "Building 4, City Walk", time: "13:50", children: 2, detail: "Noor, Omar" },
        ] }],
      }),
    },
    parent: {
      me: me("Amna", "Al Nuaimi", ["portal.child.read", "portal.invoice.read", "portal.message.read", "portal.message.create", "portal.payment.create"]),
      dashboard: board("parent", [
        t("children_today", { value: 2, of: 2, children: [
          { id: "c1", name_en: "Maitha", name_ar: "ميثاء", status: "PRESENT", check_in_at: "07:52", check_out_at: null },
          { id: "c2", name_en: "Hessa", name_ar: "حصة", status: "PRESENT", check_in_at: "08:05", check_out_at: null },
        ] }),
        t("fees_due", { value: 1, amount: "4200.00", currency: "AED", next_due: "2027-01-04" }),
        t("unread_messages", { value: 1, conversations: 1 }), t("daily_logs_week", { value: 8 }), t("attendance_term", { value: 96, marked: 74 }),
      ], {
        lists: [
          { type: "daily_logs", count: 2, link: "/portal", items: [{ id: "g1", title: "Maitha", title_ar: "ميثاء", detail: "Painted a big sun for you today!", at: today }, { id: "g2", title: "Hessa", title_ar: "حصة", detail: "Ate all her lunch and napped 45 minutes.", at: today }] },
          { type: "invoices", count: 1, link: "/portal/invoices", items: [{ id: "v1", title: "INV-000214", detail: "Term 2", amount: "4200.00", at: "2027-01-04", kind: "ISSUED" }] },
        ],
      }),
    },
  };
}
