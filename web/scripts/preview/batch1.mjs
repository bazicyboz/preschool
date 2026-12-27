// Sample admissions, students, families, classes and attendance for the previews.
const today = new Date().toISOString().slice(0, 10);
const page = (data) => ({ data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 25 } });
const program = { id: "p1", code: "FS1", name_en: "Foundation Stage 1", name_ar: "المرحلة التأسيسية 1" };
const classes = [
  { id: "c1", name: "FS1 A", school_id: "s1", academic_year_id: "y1", program_id: "p1", capacity: 20, room: "Sunflower", session_type: "FULL_DAY", is_active: true, program, teachers: [{ staff_id: "st1", role: "LEAD", staff: { id: "st1", first_name_en: "Fatima", last_name_en: "Khan" } }] },
  { id: "c2", name: "FS1 B", school_id: "s1", academic_year_id: "y1", program_id: "p1", capacity: 20, room: "Daisy", session_type: "FULL_DAY", is_active: true, program, teachers: [] },
];
const kid = (id, first, last, ar, gender = "FEMALE") => ({ id, student_no: `STU-0000${id.slice(1)}`, first_name_en: first, last_name_en: last, first_name_ar: ar, last_name_ar: null, date_of_birth: "2022-04-01", gender });
const kids = [kid("s1", "Maitha", "Al Nuaimi", "ميثاء"), kid("s2", "Zayed", "Al Hashimi", "زايد", "MALE"), kid("s3", "Aarav", "Shah", null, "MALE"), kid("s4", "Noor", "Haddad", "نور")];
const mother = { id: "g1", first_name_en: "Amna", last_name_en: "Al Nuaimi", first_name_ar: "آمنة", last_name_ar: "النعيمي", phone: "+971501110000", email: "amna@example.com", user_id: "u8", occupation: "Engineer", employer: "DEWA", nationality: "AE", alt_phone: null };
const grandpa = { id: "g2", first_name_en: "Saeed", last_name_en: "Al Nuaimi", first_name_ar: "سعيد", last_name_ar: null, phone: "+971501110001", email: null, user_id: null, occupation: null, employer: null, nationality: "AE", alt_phone: null };
const student = {
  ...kids[0], school_id: "s1", family_id: "f1", middle_name_en: null, preferred_name: null, nationality: "AE", religion: null, home_language: "Arabic", admission_date: "2026-08-31", status: "ACTIVE", left_date: null,
  family: { id: "f1", family_no: "FAM-00012", name: "Al Nuaimi family" },
  active_enrollment: { id: "e1", class_section_id: "c1", start_date: "2026-08-31", class_section: { id: "c1", name: "FS1 A", program_id: "p1", school_id: "s1" } },
  guardians: [
    { id: "sg1", guardian_id: "g1", relation: "MOTHER", is_primary: true, is_billing_contact: true, can_pickup: true, has_custody: true, receives_notices: true, guardian: mother },
    { id: "sg2", guardian_id: "g2", relation: "GRANDPARENT", is_primary: false, is_billing_contact: false, can_pickup: false, has_custody: false, receives_notices: false, guardian: grandpa },
  ],
  emergency_contacts: [{ id: "ec1", name: "Mariam Al Nuaimi", relation: "Aunt", phone: "+971502223344", alt_phone: null, can_pickup: true, priority: 1 }],
  allergies: [{ id: "al1", allergen: "Peanuts", reaction: "Swelling and hives", severity: "SEVERE", action_plan: "EpiPen in the class first-aid box, call the parent" }],
  status_changes: [],
};
const app = (id, no, first, last, status, extra = {}) => ({ id, application_no: no, school_id: "s1", academic_year_id: "y1", program_id: "p1", lead_id: null, family_id: null, student_id: null, child_first_name_en: first, child_last_name_en: last, child_first_name_ar: null, child_last_name_ar: null, date_of_birth: "2023-02-11", gender: "FEMALE", nationality: "IN", preferred_start_date: "2027-01-04", status, submitted_at: "2026-12-10T08:00:00Z", decision_at: null, offer_expires_at: null, rejection_reason: null, created_at: "2026-12-10T08:00:00Z", program, school: { id: "s1", code: "JLT", name_en: "Little Stars Nursery, JLT" }, ...extra });
const apps = [
  app("a1", "ADM-000031", "Aarav", "Shah", "ASSESSMENT_SCHEDULED", { status_history: [{ id: "h1", from_status: null, to_status: "SUBMITTED", note: null, created_at: "2026-12-10T08:00:00Z" }, { id: "h2", from_status: "SUBMITTED", to_status: "ASSESSMENT_SCHEDULED", note: "Tour went well", created_at: "2026-12-14T09:00:00Z" }], assessments: [{ id: "as1", scheduled_at: `${today}T06:00:00Z`, result: "PENDING", notes: "Play-based, 30 minutes" }] }),
  app("a2", "ADM-000032", "Layla", "Mansour", "SUBMITTED"),
  app("a3", "ADM-000029", "Hamdan", "Al Ketbi", "OFFERED", { offer_expires_at: "2027-01-02T19:59:00Z" }),
  app("a4", "ADM-000027", "Mira", "Joseph", "WAITLISTED"),
  app("a5", "ADM-000025", "Omar", "Farouk", "ENROLLED"),
];
const marks = { s1: { id: "m1", status: "PRESENT", absence_reason: null, check_in_at: `${today}T03:52:00Z`, check_out_at: null, dropped_off_by: "Amna", picked_up_by: null }, s2: { id: "m2", status: "LATE", absence_reason: null, check_in_at: `${today}T04:40:00Z`, check_out_at: null, dropped_off_by: null, picked_up_by: null }, s4: { id: "m4", status: "ABSENT", absence_reason: "Fever", check_in_at: null, check_out_at: null, dropped_off_by: null, picked_up_by: null } };

export const batch1 = {
  "GET /applications": page(apps),
  "GET /applications/a1": { data: apps[0] },
  "GET /students": page(kids.map((k, i) => ({ ...student, ...k, family: i === 0 ? student.family : { id: `f${i + 1}`, family_no: `FAM-0001${i}`, name: `${k.last_name_en} family` }, active_enrollment: { ...student.active_enrollment, class_section: { ...student.active_enrollment.class_section, name: i % 2 ? "FS1 B" : "FS1 A" } }, status: i === 3 ? "ON_HOLD" : "ACTIVE" }))),
  "GET /students/s1": { data: student },
  "GET /students/s1/medical": { data: { profile: { blood_group: "O+", conditions: "Mild asthma", medications: "Inhaler when needed", dietary_needs: "No nuts", special_needs: null, doctor_name: "Dr. Rana Saleh", doctor_phone: "+97143334444", insurance_provider: "Daman", insurance_policy_no: "DM-552019", vaccination_up_to_date: true }, allergies: student.allergies } },
  "GET /documents": { data: [{ id: "d1", category: "birth_certificate", file_name: "birth-certificate.pdf", mime_type: "application/pdf", size_bytes: 182000, expires_on: null, created_at: "2026-08-20T08:00:00Z" }] },
  "GET /families": page([{ id: "f1", family_no: "FAM-00012", name: "Al Nuaimi family", address_line: "Villa 12, Street 4", area: "Jumeirah 2", city: "Dubai", emirate: "DXB", students_count: 2, guardians: [mother, grandpa] }, { id: "f2", family_no: "FAM-00013", name: "Shah family", address_line: null, area: "JLT", city: "Dubai", emirate: "DXB", students_count: 1, guardians: [{ ...mother, id: "g3", first_name_en: "Daniel", last_name_en: "Shah", first_name_ar: null, phone: "+971549005656" }] }]),
  "GET /families/f1": { data: { id: "f1", family_no: "FAM-00012", name: "Al Nuaimi family", address_line: "Villa 12, Street 4", area: "Jumeirah 2", city: "Dubai", emirate: "DXB", guardians: [mother, grandpa], students: [{ id: "s1", student_no: "STU-00001", first_name_en: "Maitha", last_name_en: "Al Nuaimi", status: "ACTIVE", school_id: "s1" }, { id: "s5", student_no: "STU-00005", first_name_en: "Hessa", last_name_en: "Al Nuaimi", status: "ACTIVE", school_id: "s1" }] } },
  "GET /class-sections": page(classes),
  "GET /class-sections/c1/roster": { data: kids.slice(0, 2).map((k, i) => ({ ...k, allergies: i === 0 ? student.allergies : [] })) },
  "GET /class-sections/c2/roster": { data: kids.slice(2) },
  "GET /programs": { data: [program] },
  "GET /academic-years": { data: [{ id: "y1", name: "2026-27", is_current: true, start_date: "2026-08-31", end_date: "2027-07-02" }] },
  "GET /attendance/students": { data: kids.map((k) => ({ student: k, attendance: marks[k.id] ?? null })) },
  "GET /attendance/staff": { data: [{ staff: { id: "st1", first_name_en: "Fatima", last_name_en: "Khan", designation: "Lead teacher" }, attendance: { status: "PRESENT", note: null } }, { staff: { id: "st2", first_name_en: "Maria", last_name_en: "Santos", designation: "Receptionist" }, attendance: null }] },
};
