// Sample parent portal and teacher's day for the previews.
const today = new Date().toISOString().slice(0, 10);
const daysAgo = (n) => new Date(Date.now() - n * 86400000).toISOString().slice(0, 10);
const maitha = { id: "s1", student_no: "STU-00001", first_name_en: "Maitha", last_name_en: "Al Nuaimi", first_name_ar: "ميثاء", last_name_ar: "النعيمي", preferred_name: null, date_of_birth: "2022-04-01", status: "ACTIVE", school_id: "s1", active_enrollment: { class_section: { id: "c1", name: "FS1 A" } } };
const hessa = { ...maitha, id: "s5", student_no: "STU-00005", first_name_en: "Hessa", first_name_ar: "حصة", date_of_birth: "2023-01-12", active_enrollment: { class_section: { id: "c2", name: "FS1 B" } } };
export const batch5 = {
  "GET /parent/children": { data: [
    { ...maitha, today: { status: "PRESENT", check_in_at: `${today}T03:52:00Z`, check_out_at: null, picked_up_by: null } },
    { ...hessa, today: { status: "PRESENT", check_in_at: `${today}T03:52:00Z`, check_out_at: `${today}T09:40:00Z`, picked_up_by: "Saeed (grandfather)" } },
  ] },
  "GET /parent/children/s1": { data: { ...maitha, allergies: [{ id: "al1", allergen: "Peanuts", reaction: "Swelling and hives", severity: "SEVERE", action_plan: "EpiPen in the class first-aid box" }], emergency_contacts: [{ id: "ec1", name: "Mariam Al Nuaimi", relation: "Aunt", phone: "+971502223344", can_pickup: true }] } },
  "GET /parent/children/s1/daily-logs": { data: [
    { id: "dl1", student_id: "s1", log_date: daysAgo(1), mood: "HAPPY", meals: [{ meal: "SNACK", amount: "ALL" }, { meal: "LUNCH", amount: "MOST" }], nap_start: `${daysAgo(1)}T08:30:00Z`, nap_end: `${daysAgo(1)}T09:30:00Z`, toileting: null, activities: "Painted with sponges and played in the sand pit.", teacher_note: "Maitha helped a friend tidy up today.", published_at: `${daysAgo(1)}T11:00:00Z` },
    { id: "dl2", student_id: "s1", log_date: daysAgo(2), mood: "TIRED", meals: [{ meal: "LUNCH", amount: "SOME" }], nap_start: null, nap_end: null, toileting: null, activities: "Story time and music.", teacher_note: null, published_at: `${daysAgo(2)}T11:00:00Z` },
  ] },
  "GET /parent/children/s1/attendance": { data: [
    { date: today, status: "PRESENT", check_in_at: `${today}T03:52:00Z`, check_out_at: null, picked_up_by: null, absence_reason: null },
    { date: daysAgo(1), status: "PRESENT", check_in_at: `${daysAgo(1)}T03:50:00Z`, check_out_at: `${daysAgo(1)}T09:35:00Z`, picked_up_by: "Amna", absence_reason: null },
    { date: daysAgo(2), status: "LATE", check_in_at: `${daysAgo(2)}T04:40:00Z`, check_out_at: `${daysAgo(2)}T09:30:00Z`, picked_up_by: "Amna", absence_reason: null },
    { date: daysAgo(3), status: "ABSENT", check_in_at: null, check_out_at: null, picked_up_by: null, absence_reason: "Fever" },
  ] },
  "GET /parent/children/s1/observations": { data: [
    { id: "ob1", domain_id: "dd1", observed_on: "2026-12-22", milestone: "Uses simple sentences", rating: "SECURE", note: "Told the group about her weekend at the beach in four clear sentences.", domain: { id: "dd1", key: "communication_language", name_en: "Communication and language", name_ar: "التواصل واللغة" } },
  ] },
  "GET /parent/invoices": { data: [
    { id: "i1", invoice_no: "INV-2026-00141", school_id: "s1", student_id: "s1", family_id: "f1", academic_year_id: "y1", installment_label: "Term 2", issue_date: "2026-12-01", due_date: "2027-01-05", currency: "AED", subtotal: "13000.00", discount_total: "600.00", tax_total: "650.00", total: "13650.00", amount_paid: "5000.00", balance_due: "8650.00", status: "PARTIALLY_PAID", notes: null, void_reason: null, student: { id: "s1", first_name_en: "Maitha", first_name_ar: "ميثاء" }, lines: [{ id: "l1", description: "Tuition, Term 2", line_total: "11970.00" }, { id: "l2", description: "Meals, Term 2", line_total: "1680.00" }] },
    { id: "i6", invoice_no: "INV-2026-00143", school_id: "s1", student_id: "s5", family_id: "f1", academic_year_id: "y1", installment_label: "Term 2", issue_date: "2026-12-01", due_date: "2027-01-05", currency: "AED", subtotal: "12000.00", discount_total: "0.00", tax_total: "600.00", total: "12600.00", amount_paid: "0.00", balance_due: "12600.00", status: "ISSUED", notes: null, void_reason: null, student: { id: "s5", first_name_en: "Hessa", first_name_ar: "حصة" }, lines: [{ id: "l3", description: "Tuition, Term 2", line_total: "12600.00" }] },
    { id: "i7", invoice_no: "INV-2026-00071", school_id: "s1", student_id: "s1", family_id: "f1", academic_year_id: "y1", installment_label: "Term 1", issue_date: "2026-08-20", due_date: "2026-09-15", currency: "AED", subtotal: "13000.00", discount_total: "0.00", tax_total: "650.00", total: "13650.00", amount_paid: "13650.00", balance_due: "0.00", status: "PAID", notes: null, void_reason: null, student: { id: "s1", first_name_en: "Maitha", first_name_ar: "ميثاء" }, lines: [] },
  ] },
  "GET /teacher/today": { data: {
    date: today,
    classes: [{ class: { id: "c1", name: "FS1 A" }, children: 18, attendance: { present: 15, absent: 1, not_marked: 2 }, daily_logs_to_write: 6, allergy_alerts: [{ student_id: "s1", student_name: "Maitha", allergen: "Peanuts", severity: "SEVERE", action_plan: "EpiPen in the class first-aid box" }] }],
    activities: [{ id: "ac1", title: "Circle time: winter songs", starts_at: `${today}T04:30:00Z`, ends_at: null, location: "Sunflower room" }, { id: "ac2", title: "Garden play", starts_at: `${today}T06:00:00Z`, ends_at: null, location: "Garden" }],
  } },
};
