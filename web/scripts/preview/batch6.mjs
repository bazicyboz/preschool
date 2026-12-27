// Sample daycare facility data for the previews.
const today = new Date().toISOString().slice(0, 10);
const at = (h, m = 0) => `${today}T${String(h - 4).padStart(2, "0")}:${String(m).padStart(2, "0")}:00Z`;
const daysAgo = (n) => new Date(Date.now() - n * 86400000).toISOString().slice(0, 10);
const daysOn = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10);
const staff = (id, en, last, ar, h) => ({ session_id: `ss${id}`, started_at: at(h), id, first_name_en: en, last_name_en: last, first_name_ar: ar, last_name_ar: null });
const room = (id, en, ar, age, ratio, children, team, extra = {}) => {
  const needed = children ? Math.ceil(children / ratio) : 0;
  return { id, school_id: "s1", class_section_id: `c${id}`, name_en: en, name_ar: ar, age_group: age, children_per_staff: ratio, capacity: ratio * 3, is_active: true, class_section: { id: `c${id}`, name: en }, children, staff: team.length, staff_needed: needed, short: team.length < needed, staff_in: team, ...extra };
};
const kid = (id, en, ar, extra = {}) => ({ student: { id, first_name_en: en, last_name_en: "", first_name_ar: ar, last_name_ar: null }, in_room: true, attendance_status: "PRESENT", asleep: false, allergies: [], entries: [], ...extra });
const user = (first, last) => ({ id: `u-${first}`, first_name: first, last_name: last });
export const batch6 = {
  "GET /facility/summary": { data: { rooms: 4, rooms_short: 1, children_in: 34, staff_in: 6, incidents_open: 2, incidents_today: 1, opening_done: false, last_fire_drill: daysAgo(18), repairs_open: 3, equipment_due: 2 } },
  "GET /facility/rooms": { data: [
    room("1", "Babies", "الرضع", "3 to 12 months", 3, 7, [staff("st1", "Lina", "Haddad", "لينا", 7), staff("st2", "Grace", "Mensah", "غريس", 7)]),
    room("2", "Toddlers", "الصغار", "1 to 2 years", 5, 9, [staff("st3", "Fatima", "Khan", "فاطمة", 7), staff("st4", "Joy", "Reyes", "جوي", 8)]),
    room("3", "FS1 A", "روضة 1 أ", "3 to 4 years", 10, 18, [staff("st5", "Sarah", "Thomas", "سارة", 7), staff("st6", "Mona", "Saleh", "منى", 8)]),
    room("4", "Sensory room", "غرفة الحواس", null, 8, 0, [], { class_section_id: null, class_section: null }),
  ] },
  "GET /facility/rooms/1/children": { data: [
    kid("k1", "Salama", "سلامة", { asleep: true, entries: [{ id: "e1", kind: "SLEEP_CHECK", occurred_at: at(10, 20), note: null, created_at: at(10, 20) }, { id: "e2", kind: "SLEEP_START", occurred_at: at(9, 50), note: null, created_at: at(9, 50) }, { id: "e3", kind: "NAPPY_WET", occurred_at: at(9, 30), note: null, created_at: at(9, 30) }] }),
    kid("k2", "Zayed", "زايد", { allergies: [{ id: "a1", allergen: "Cow's milk", severity: "MODERATE" }], entries: [{ id: "e4", kind: "NAPPY_DIRTY", occurred_at: at(10, 5), note: null, created_at: at(10, 5) }] }),
    kid("k3", "Noor", "نور"),
    kid("k4", "Adam", "آدم", { in_room: false, attendance_status: null }),
  ] },
  "GET /incidents": { data: [
    { id: "in1", school_id: "s1", student_id: "k5", kind: "ACCIDENT", occurred_at: at(9, 40), location: "Garden", description: "Tripped on the slide steps and grazed her knee.", injury: "Small graze on the right knee", first_aid: "Cleaned with water and a plaster put on.", witness: "Joy Reyes", parent_notified_at: at(9, 55), parent_notified_how: "PHONE", parent_acknowledged_at: null, status: "OPEN", review_note: null, reviewed_at: null, student: { id: "k5", first_name_en: "Maitha", last_name_en: "Al Nuaimi", first_name_ar: "ميثاء", last_name_ar: "النعيمي" }, room: { id: "3", name_en: "FS1 A", name_ar: "روضة 1 أ" }, reported_by: user("Sarah", "Thomas"), reviewed_by: null },
    { id: "in2", school_id: "s1", student_id: "k6", kind: "ILLNESS", occurred_at: `${daysAgo(1)}T07:10:00Z`, location: "Toddlers room", description: "Temperature of 38.4 after lunch.", injury: null, first_aid: "Kept cool and comfortable, collected by mother at 11:45.", witness: null, parent_notified_at: `${daysAgo(1)}T07:15:00Z`, parent_notified_how: "PHONE", parent_acknowledged_at: `${daysAgo(1)}T09:00:00Z`, status: "OPEN", review_note: null, reviewed_at: null, student: { id: "k6", first_name_en: "Omar", last_name_en: "Saeed", first_name_ar: "عمر", last_name_ar: null }, room: { id: "2", name_en: "Toddlers", name_ar: "الصغار" }, reported_by: user("Fatima", "Khan"), reviewed_by: null },
    { id: "in3", school_id: "s1", student_id: "k7", kind: "INCIDENT", occurred_at: `${daysAgo(4)}T06:00:00Z`, location: "FS1 A", description: "Bitten on the arm by another child during play.", injury: "Red mark, skin not broken", first_aid: "Cold compress for five minutes.", witness: "Mona Saleh", parent_notified_at: null, parent_notified_how: null, parent_acknowledged_at: null, status: "REVIEWED", review_note: "Spoke with both families.", reviewed_at: `${daysAgo(3)}T05:00:00Z`, student: { id: "k7", first_name_en: "Hamdan", last_name_en: "", first_name_ar: "حمدان", last_name_ar: null }, room: { id: "3", name_en: "FS1 A", name_ar: "روضة 1 أ" }, reported_by: user("Mona", "Saleh"), reviewed_by: user("Sarah", "Thomas") },
  ], meta: { current_page: 1, last_page: 1, total: 3, per_page: 25 } },
  "GET /safety-checks": { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } },
  "GET /maintenance-requests": { data: [
    { id: "m1", title: "Cupboard door hinge loose", details: "Top cupboard in the Babies room, door drops when opened.", priority: "HIGH", status: "REPORTED", created_at: `${today}T04:10:00Z`, fixed_at: null, resolution: null, room: { name_en: "Babies", name_ar: "الرضع" }, reported_by: user("Lina", "Haddad") },
    { id: "m2", title: "AC dripping water", details: null, priority: "MEDIUM", status: "IN_PROGRESS", created_at: `${daysAgo(2)}T05:00:00Z`, fixed_at: null, resolution: null, room: { name_en: "Toddlers", name_ar: "الصغار" }, reported_by: user("Fatima", "Khan") },
    { id: "m3", title: "Garden gate latch sticks", details: null, priority: "URGENT", status: "REPORTED", created_at: `${daysAgo(1)}T03:30:00Z`, fixed_at: null, resolution: null, room: null, reported_by: user("Sarah", "Thomas") },
  ], meta: { current_page: 1, last_page: 1, total: 3, per_page: 50 } },
  "GET /equipment": { data: [
    { id: "q1", school_id: "s1", room_id: null, name: "Fire extinguishers", quantity: 6, last_service_on: "2025-12-30", next_service_on: daysOn(3), status: "OK", notes: null, room: null },
    { id: "q2", school_id: "s1", room_id: "2", name: "AC filters", quantity: 4, last_service_on: "2026-09-20", next_service_on: daysAgo(7), status: "NEEDS_SERVICE", notes: null, room: { name_en: "Toddlers", name_ar: "الصغار" } },
    { id: "q3", school_id: "s1", room_id: "1", name: "Cots", quantity: 8, last_service_on: "2026-08-15", next_service_on: "2027-08-15", status: "OK", notes: null, room: { name_en: "Babies", name_ar: "الرضع" } },
  ], meta: { current_page: 1, last_page: 1, total: 3, per_page: 100 } },
  "GET /parent/children/s1/care": { data: [
    { id: "pc1", kind: "NAPPY_WET", occurred_at: at(8, 40), note: null },
    { id: "pc2", kind: "SLEEP_START", occurred_at: at(12, 10), note: null },
    { id: "pc3", kind: "SLEEP_END", occurred_at: at(13, 25), note: null },
  ] },
  "GET /parent/children/s1/incidents": { data: [
    { id: "in1", kind: "ACCIDENT", occurred_at: at(9, 40), location: "Garden", description: "Tripped on the slide steps and grazed her knee.", injury: "Small graze on the right knee", first_aid: "Cleaned with water and a plaster put on.", parent_acknowledged_at: null, status: "OPEN" },
  ] },
};
