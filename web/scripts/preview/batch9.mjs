// Sample daycare data for the previews.
const page = (data) => ({ data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 25 } });
const pk = (id, name_en, name_ar, billing, days_per_week, start_time, end_time, price, sequence) => ({ id, school_id: "s1", name_en, name_ar, billing, days_per_week, start_time, end_time, price, min_hours: billing === "PER_HOUR" ? 3 : null, is_active: true, sequence });
const packages = [
  pk("p1", "Full day", "يوم كامل", "MONTHLY", 5, "07:30:00", "17:30:00", "3200.00", 1),
  pk("p2", "Half day", "نصف يوم", "MONTHLY", 5, "07:30:00", "12:30:00", "2100.00", 2),
  pk("p3", "3 days a week", "3 أيام أسبوعيًا", "MONTHLY", 3, "07:30:00", "17:30:00", "2200.00", 3),
  pk("p4", "Drop-in day", "يوم حضور منفرد", "PER_DAY", null, "07:30:00", "17:30:00", "180.00", 4),
  pk("p5", "By the hour", "بالساعة", "PER_HOUR", null, "07:30:00", "17:30:00", "45.00", 5),
];
const child = (id, no, en, last, ar) => ({ id, student_no: no, first_name_en: en, last_name_en: last, first_name_ar: ar, last_name_ar: null, date_of_birth: "2025-04-02" });
const en = (id, c, p, days, room, start, due) => ({ id, school_id: "s1", student_id: c.id, package_id: p.id, room_id: room.id, weekdays: days, drop_off: p.start_time, pick_up: p.end_time, start_date: start, end_date: null, status: "ACTIVE", balance_due: due, student: c, package: { id: p.id, name_en: p.name_en, name_ar: p.name_ar, billing: p.billing, price: p.price }, room });
const toddlers = { id: "r2", name_en: "Toddlers", name_ar: "الدارجون" };
const twos = { id: "r3", name_en: "Twos", name_ar: "عمر السنتين" };
import { batch7 } from "./batch7.mjs";

const a2 = batch7["GET /applications/a2"].data;
export const batch9 = {
  "POST /applications/import/check": { data: { token: "t".repeat(40), error: null, summary: { total: 5, submitted: 2, draft: 1, skipped: 2 },
    classes: [{ value: "FS1", rows: 3, program_id: "p1" }, { value: "KG Blue", rows: 2, program_id: null }],
    rows: [
      { row: 2, status: "SUBMITTED", missing: [], left_out: [], note: null, child: "Hessa Khalid Al Mansoori", dob: "2023-03-14", class: "FS1", parent: "Khalid Al Mansoori" },
      { row: 3, status: "DRAFT", missing: ["religion", "mother_email"], left_out: ["emirates_id"], note: null, child: "Rashid Saeed", dob: "2024-01-09", class: "FS1", parent: "Saeed Ali" },
      { row: 4, status: "SUBMITTED", missing: [], left_out: [], note: null, child: "Mona Yousef", dob: "2022-11-30", class: "FS1", parent: "Yousef Omar" },
      { row: 5, status: "SKIPPED", missing: [], left_out: [], note: "exists:ADM-000032", child: "Layla Omar Mansour", dob: "2023-11-02", class: "KG Blue", parent: "Omar Mansour" },
      { row: 6, status: "SKIPPED", missing: ["admission_to"], left_out: [], note: "missing", child: "Ali Hassan", dob: "2023-05-21", class: "KG Blue", parent: "Hassan Ali" },
    ] } },
  "GET /applications/a3": { data: { ...a2, id: "a3", status: "ACCEPTED", enrol_route: "CLASS", enrol_services: ["CLASS", "DAYCARE", "TRANSPORT"] } },
  "GET /applications/a3/fees": { data: { currency: "AED", structure: null, CLASS: { options: { MONTHLY: "800.00", YEARLY: "8500.00" }, lines: [] },
    TRANSPORT: { choices: [{ id: "r1", name_en: "R1 Al Muroor", name_ar: null, options: { MONTHLY: "250.00" } }], lines: [] },
    DAYCARE: { choices: [{ id: "k1", name_en: "After school", name_ar: "بعد المدرسة", billing: "MONTHLY", price: "600.00", options: { MONTHLY: "600.00" } }], one_off: [] } } },
  "GET /service-fees": { data: {
    CLASS: [{ service: "CLASS", ref_id: "p1", name_en: "Pre School", name_ar: null, monthly: "800.00", yearly: null }, { service: "CLASS", ref_id: "p2", name_en: "Tiny Buds", name_ar: null, monthly: "650.00", yearly: "7000.00" }, { service: "CLASS", ref_id: "p3", name_en: "KG1", name_ar: null, monthly: null, yearly: null }],
    DAYCARE: [{ service: "DAYCARE", ref_id: "k1", name_en: "After school", name_ar: null, monthly: null, yearly: null, package_price: "600.00", billing: "MONTHLY" }],
    TRANSPORT: [{ service: "TRANSPORT", ref_id: "r1", name_en: "R1 Al Muroor", name_ar: null, monthly: "250.00", yearly: null }] } },
  "GET /students/s1/services": { data: [
    { id: "ss1", service: "CLASS", ref_id: "p1", academic_year_id: "y1", plan: "MONTHLY", amount: "800.00", start_date: "2026-12-29", end_date: null, exemption: "NONE", exemption_value: null, exemption_reason: null, exemption_from: null, exemption_to: null, note: null, ref_name_en: "Pre School", ref_name_ar: null, exempt_now: "0.00", pays_now: "800.00", billed: false },
    { id: "ss2", service: "TRANSPORT", ref_id: "r1", academic_year_id: "y1", plan: "MONTHLY", amount: "250.00", start_date: "2026-12-29", end_date: null, exemption: "PERCENT", exemption_value: "50.00", exemption_reason: "Sibling", exemption_from: null, exemption_to: null, note: null, ref_name_en: "R1 Al Muroor", ref_name_ar: null, exempt_now: "125.00", pays_now: "125.00", billed: true },
  ] },
  "GET /daycare/summary": { data: { children: 34, places_left: 7, billed_this_month: "96480.00", to_collect: "6912.00", billed_month: false } },
  "GET /daycare/enrolments": page([
    en("e1", child("c1", "STU-2026-00012", "Maitha", "Al Nuaimi", "ميثاء"), packages[0], [1, 2, 3, 4, 5], toddlers, "2026-09-01", "0.00"),
    en("e2", child("c2", "STU-2026-00031", "Aria", "Mehta", null), packages[2], [1, 3, 4], twos, "2026-10-05", "2310.00"),
    en("e3", child("c3", "STU-2026-00018", "Omar", "Saeed", "عمر"), packages[1], [1, 2, 3, 4, 5], toddlers, "2026-08-31", "0.00"),
    en("e4", child("c4", "STU-2026-00044", "Mia", "Thomas", null), packages[3], [], twos, "2026-11-10", "0.00"),
  ]),
  "GET /daycare/packages": { data: packages },
  "GET /daycare/settings": { data: { registration_fee: "500.00", deposit: "1000.00", late_pickup_fee: "50.00", late_pickup_block_minutes: 15, late_pickup_grace_minutes: 5, extra_day_fee: "180.00", invoice_due_days: 7 } },
  "GET /daycare/rooms": { data: [
    { id: "r1", name_en: "Babies", name_ar: "الرضع", age_group: "3 to 12 months", children_per_staff: 3, capacity: 8, has_class: true, places: { 1: 2, 2: 2, 3: 1, 4: 2, 5: 3 } },
    { id: "r2", name_en: "Toddlers", name_ar: "الدارجون", age_group: "12 to 24 months", children_per_staff: 4, capacity: 12, has_class: true, places: { 1: 2, 2: 1, 3: 3, 4: 1, 5: 4 } },
    { id: "r3", name_en: "Twos", name_ar: "عمر السنتين", age_group: "2 to 3 years", children_per_staff: 5, capacity: 14, has_class: false, places: { 1: 0, 2: 2, 3: 1, 4: 0, 5: 4 } },
  ] },
  "GET /daycare/applications": { data: [{ id: "a9", application_no: "ADM-2026-00031", child_first_name_en: "Leo", child_last_name_en: "Fernandes", child_first_name_ar: null, date_of_birth: "2025-04-02", status: "ACCEPTED" }] },
  "POST /daycare/quote": { data: { lines: [
    { description: "Registration fee", net: "500.00", tax_percent: "5.00", tax: "25.00", total: "525.00" },
    { description: "Security deposit", net: "1000.00", tax_percent: "0.00", tax: "0.00", total: "1000.00" },
    { description: "Full day, January 2027 (18 of 21 days)", net: "2742.86", tax_percent: "5.00", tax: "137.14", total: "2880.00" },
  ], total: "4405.00", monthly: "3360.00" } },
};
