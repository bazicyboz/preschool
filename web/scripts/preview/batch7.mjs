// Sample online registration form data for the previews.
import { batch1 } from "./batch1.mjs";

const today = new Date().toISOString().slice(0, 10);
const answers = {
  child: { full_name_en: "Layla Omar Mansour", full_name_ar: "ليلى عمر منصور", religion: "ISLAM", mother_tongue: "Arabic", other_languages: "English, French", position_in_family: "YOUNGEST", passport_last_4: "8812" },
  father: { name: "Omar Mansour", nationality: "JO", occupation: "Architect", phone: "+971501112233", email: "omar@example.com" },
  mother: { name: "Rania Haddad", nationality: "LB", occupation: "Pharmacist", phone: "+971504445566" },
  home_address: "Villa 12, Street 4, Al Barsha 2, Dubai",
  emergency_contacts: [{ name: "Sara Mansour", relation: "Aunt", phone: "+971502223344" }],
  health: { allergies: "Peanuts", declaration: "FIT" },
  confirmation: { name: "Rania Haddad", at: `${today}T05:12:00Z` },
};
const list = batch1["GET /applications"].data.map((a) => (a.id === "a2" ? { ...a, source: "ONLINE_FORM", emirates_id_last_4: "4417", form_data: answers, submitted_at: `${today}T05:12:00Z` } : { ...a, source: null }));
export const batch7 = {
  "GET /applications": { data: list, meta: { current_page: 1, last_page: 1, total: list.length, per_page: 25 } },
  "GET /applications/a2": { data: { ...list.find((a) => a.id === "a2"), status_history: [{ id: "h9", from_status: null, to_status: "SUBMITTED", note: "Application created", created_at: `${today}T05:12:00Z` }], assessments: [] } },
  "GET /registration-forms": { data: [{ id: "rf1", school_id: "s1", academic_year_id: "y2", public_key: "k3x9demo2027", is_active: true, submissions: 14, school: { name_en: "Little Stars Nursery, JLT", name_ar: null }, academic_year: { name: "2027-2028" } }] },
  "GET /public/registration/demo": { data: {
    school: { id: "s1", name_en: "Little Stars Nursery, JLT", name_ar: "حضانة ليتل ستارز، أبراج بحيرات جميرا" }, year: { id: "y2", name: "2027-2028" }, intro_en: null, intro_ar: null, consent_version: "registration-v1",
    programs: [{ id: "p0", code: "TOD", name_en: "Toddlers", name_ar: "الدارجون", min_age_months: 12, max_age_months: 36 }, { id: "p1", code: "FS1", name_en: "Foundation Stage 1", name_ar: "المرحلة التأسيسية 1", min_age_months: 36, max_age_months: 48 }],
  } },
};
