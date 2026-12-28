// Sample settings, audit log and Instagram data for the previews.
const today = new Date().toISOString().slice(0, 10);
const page = (data) => ({ data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 50 } });
export const batch8 = {
  "GET /organisation": { data: { name: "Talent Buds", name_ar: "تالنت بدز", legal_name: "Talent Buds Nursery LLC", trn: "100234567800003", trade_licence_no: "CN-1234567", phone: "+97125551234", email: "hello@talentbuds.ae", website: "talentbuds.ae", address: "Muroor Road, Abu Dhabi", default_locale: "en", default_currency: "AED", timezone: "Asia/Dubai", has_logo: false } },
  "GET /schools": page([
    { id: "s1", code: "MUR", name_en: "Talent Buds Muroor", name_ar: null, emirate: "AUH", regulator: "ADEK", license_no: "ADEK-N-0412", address_line: "Muroor Road", city: "Abu Dhabi", phone: "+97125551234", email: "muroor@talentbuds.ae", capacity: 120, is_active: true },
    { id: "s2", code: "KC", name_en: "Talent Buds Khalifa City", name_ar: null, emirate: "AUH", regulator: "ADEK", license_no: null, address_line: null, city: "Abu Dhabi", phone: null, email: null, capacity: 80, is_active: false },
  ]),
  "GET /academic-years": page([
    { id: "y2", name: "2027-2028", start_date: "2027-08-30", end_date: "2028-06-30", is_current: false },
    { id: "y1", name: "2026-2027", start_date: "2026-08-31", end_date: "2027-07-02", is_current: true },
  ]),
  "GET /terms": page([
    { id: "t1", academic_year_id: "y1", name: "Term 1", sequence: 1, start_date: "2026-08-31", end_date: "2026-12-12" },
    { id: "t2", academic_year_id: "y1", name: "Term 2", sequence: 2, start_date: "2027-01-05", end_date: "2027-03-27" },
    { id: "t3", academic_year_id: "y1", name: "Term 3", sequence: 3, start_date: "2027-04-13", end_date: "2027-07-02" },
  ]),
  "GET /audit-logs": page([
    { id: "e1", action: "UPDATE", entity_type: "School", entity_id: "s1", before: { name_en: "Little Stars Nursery, JLT" }, after: { name_en: "Talent Buds Muroor" }, ip_address: "94.200.10.20", created_at: `${today}T07:08:00Z`, actor_user: { id: "u1", first_name: "Basith", last_name: null, email: "basith@example.com" } },
    { id: "e2", action: "CREATE", entity_type: "AdmissionApplication", entity_id: "a2", before: null, after: { status: "SUBMITTED", source: "ONLINE_FORM" }, ip_address: "5.31.2.9", created_at: `${today}T05:12:00Z`, actor_user: null },
    { id: "e3", action: "VIEW_SENSITIVE", entity_type: "MedicalProfile", entity_id: "m1", before: null, after: null, ip_address: "94.200.10.21", created_at: `${today}T04:40:00Z`, actor_user: { id: "u2", first_name: "Fatima", last_name: "Khan", email: "fatima@example.com" } },
    { id: "e4", action: "UPDATE", entity_type: "Invoice", entity_id: "i1", before: { discount_total: "0.00", total: "14250.00" }, after: { discount_total: "600.00", total: "13650.00" }, ip_address: "94.200.10.22", created_at: `${today}T03:22:00Z`, actor_user: { id: "u3", first_name: "Priya", last_name: "Nair", email: "priya@example.com" } },
    { id: "e5", action: "LOGIN", entity_type: "User", entity_id: "u1", before: null, after: null, ip_address: "94.200.10.20", created_at: `${today}T03:01:00Z`, actor_user: { id: "u1", first_name: "Basith", last_name: null, email: "basith@example.com" } },
  ]),
  "GET /meta-connections": { data: [{ id: "mc1", page_id: "104598712345678", page_name: "Talent Buds", school_id: "s1", verify_token: "Qm3x9demoVerifyToken7Kp2", is_active: true, last_lead_at: `${today}T06:30:00Z`, last_error: null, leads_received: 12, has_app_secret: true, has_page_token: true }], webhook_url: "https://hrp.gulfit.in/api/v1/webhooks/meta-leads" },
};
