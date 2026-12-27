// Sample staff, leave and classroom data for the previews.
const today = new Date().toISOString().slice(0, 10);
const page = (data) => ({ data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 25 } });
const person = (id, no, first, last, ar, role, dept, extra = {}) => ({ id, school_id: "s1", user_id: null, department_id: dept?.id ?? null, employee_no: no, first_name_en: first, last_name_en: last, first_name_ar: ar, last_name_ar: null, designation: role, gender: "FEMALE", date_of_birth: "1990-03-02", nationality: "PH", email: null, phone: "+971501234567", emirates_id_last_4: "4421", visa_expiry: "2027-11-30", teaching_license_no: null, license_expiry: null, driving_license_expiry: null, employment_type: "FULL_TIME", join_date: "2023-08-20", leave_date: null, status: "ACTIVE", department: dept, user: null, ...extra });
const teaching = { id: "dp1", name: "Teaching" };
const office = { id: "dp2", name: "Front office" };
const staff = [
  person("st1", "EMP-0012", "Fatima", "Khan", "فاطمة", "Lead teacher", teaching, { teaching_license_no: "TL-55182", license_expiry: "2027-01-20", user: { id: "u3", email: "fatima@littlestars.ae", status: "ACTIVE" } }),
  person("st2", "EMP-0015", "Maria", "Santos", null, "Receptionist", office, { visa_expiry: "2026-12-20" }),
  person("st3", "EMP-0021", "Hessa", "Al Marri", "حصة", "Assistant teacher", teaching, { nationality: "AE", visa_expiry: null }),
  person("st4", "EMP-0030", "Rajesh", "Kumar", null, "Bus driver", null, { gender: "MALE", driving_license_expiry: "2028-04-01", visa_expiry: "2027-06-15" }),
];
const types = [{ id: "lt1", name: "Annual", days_per_year: 30, is_paid: true }, { id: "lt2", name: "Sick", days_per_year: 15, is_paid: true }, { id: "lt3", name: "Unpaid", days_per_year: null, is_paid: false }];
const leave = (id, s, type, from, to, days, status, reason) => ({ id, staff_id: s.id, leave_type_id: type.id, start_date: from, end_date: to, days, reason, status, decided_at: null, created_at: "2026-12-20T08:00:00Z", staff: { id: s.id, first_name_en: s.first_name_en, last_name_en: s.last_name_en, school_id: "s1" }, leave_type: { id: type.id, name: type.name } });
const plan = (id, title, area, status, content) => ({ id, class_section_id: "c1", learning_area_id: area?.id ?? null, week_start: "2027-01-04", title, objectives: "Count objects to 10 and match numbers to groups.", content, resources: "Counting bears, number cards, sand tray", status, author_id: "u3", class_section: { id: "c1", name: "FS1 A" }, learning_area: area, author: { id: "u3", first_name: "Fatima", last_name: "Khan" } });
const math = { id: "la1", code: "MATH", name_en: "Mathematics", name_ar: "الرياضيات" };
const arb = { id: "la2", code: "ARB", name_en: "Arabic", name_ar: "اللغة العربية" };
const kids = [
  { id: "s1", student_no: "STU-00001", first_name_en: "Maitha", last_name_en: "Al Nuaimi", first_name_ar: "ميثاء", last_name_ar: null },
  { id: "s2", student_no: "STU-00002", first_name_en: "Zayed", last_name_en: "Al Hashimi", first_name_ar: "زايد", last_name_ar: null },
];
const domains = [{ id: "dd1", key: "communication_language", name_en: "Communication and language", name_ar: "التواصل واللغة", sequence: 1 }, { id: "dd2", key: "physical", name_en: "Physical development", name_ar: "النمو الجسدي", sequence: 2 }, { id: "dd3", key: "mathematics", name_en: "Mathematics", name_ar: "الرياضيات", sequence: 3 }];
export const batch3 = {
  "GET /staff": page(staff),
  "GET /staff/st1": { data: staff[0] },
  "GET /departments": { data: [teaching, office] },
  "GET /leave-types": { data: types },
  "GET /leave-requests": page([
    leave("lr1", staff[1], types[0], "2027-01-12", "2027-01-16", "5.0", "PENDING", "Family visit to Manila"),
    leave("lr2", staff[2], types[1], today, today, "1.0", "APPROVED", "Fever"),
    leave("lr3", staff[0], types[0], "2026-10-05", "2026-10-09", "5.0", "APPROVED", null),
  ]),
  "GET /learning-areas": { data: [math, arb] },
  "GET /lesson-plans": page([
    plan("lp1", "Counting with bears", math, "SUBMITTED", { MON: "Circle time: count the class together", TUE: "Bears in groups of 1 to 5", WED: "Number cards hunt in the garden", THU: "Sand tray numbers", FRI: "Show and count" }),
    plan("lp2", "Letters ب and ت", arb, "DRAFT", { MON: "Story: الأرنب" }),
    { ...plan("lp3", "Shapes around us", math, "APPROVED", {}), week_start: "2026-12-21" },
  ]),
  "GET /daily-logs": { data: [
    { student: kids[0], log: { id: "dl1", student_id: "s1", log_date: today, mood: "HAPPY", meals: [{ meal: "SNACK", amount: "ALL" }, { meal: "LUNCH", amount: "MOST" }], nap_start: `${today}T08:30:00Z`, nap_end: `${today}T09:30:00Z`, toileting: null, activities: "Painted with sponges and played in the sand pit.", teacher_note: "Maitha helped a friend tidy up today.", published_at: null } },
    { student: kids[1], log: null },
  ] },
  "GET /development-domains": { data: domains },
  "GET /observations": page([
    { id: "ob1", student_id: "s1", domain_id: "dd1", observed_on: "2026-12-22", milestone: "Uses simple sentences", rating: "SECURE", note: "Told the group about her weekend at the beach in four clear sentences.", shared_with_parent: true, domain: domains[0], observer: { id: "u3", first_name: "Fatima", last_name: "Khan" } },
    { id: "ob2", student_id: "s1", domain_id: "dd2", observed_on: "2026-12-15", milestone: "Holds a pencil with a tripod grip", rating: "DEVELOPING", note: "Grip is improving, still switches hands.", shared_with_parent: false, domain: domains[1], observer: { id: "u3", first_name: "Fatima", last_name: "Khan" } },
  ]),
};
