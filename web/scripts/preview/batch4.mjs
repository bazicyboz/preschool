// Sample transport, trips, messages and announcements for the previews.
const today = new Date().toISOString().slice(0, 10);
const page = (data) => ({ data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 25 } });
const stops = [
  { id: "rs1", sequence: 1, name: "Villa 12, Jumeirah 2", latitude: null, longitude: null, pickup_time: "07:05", drop_time: "13:35" },
  { id: "rs2", sequence: 2, name: "Al Wasl Road, Park entrance", latitude: null, longitude: null, pickup_time: "07:15", drop_time: "13:45" },
  { id: "rs3", sequence: 3, name: "JLT Cluster D", latitude: null, longitude: null, pickup_time: "07:35", drop_time: "14:05" },
];
const route = { id: "r1", school_id: "s1", code: "R1", name: "Jumeirah and JLT", vehicle_id: "v1", driver_id: "st4", supervisor_id: "st3", is_active: true, stops, vehicle: { id: "v1", plate_no: "DXB K 48211", capacity: 14 }, driver: { id: "st4", first_name_en: "Rajesh", last_name_en: "Kumar" }, supervisor: { id: "st3", first_name_en: "Hessa", last_name_en: "Al Marri" } };
const kid = (id, first, last, ar) => ({ id, student_no: `STU-0000${id.slice(1)}`, first_name_en: first, last_name_en: last, first_name_ar: ar });
const riders = [
  { student: kid("s1", "Maitha", "Al Nuaimi", "ميثاء"), stop: stops[0], direction: "BOTH", guardian_phone: "+971501110000" },
  { student: kid("s5", "Hessa", "Al Nuaimi", "حصة"), stop: stops[0], direction: "BOTH", guardian_phone: "+971501110000" },
  { student: kid("s2", "Zayed", "Al Hashimi", "زايد"), stop: stops[1], direction: "PICKUP", guardian_phone: "+971502220000" },
  { student: kid("s3", "Aarav", "Shah", null), stop: stops[2], direction: "BOTH", guardian_phone: "+971549005656" },
];
export const batch4 = {
  "GET /routes": { data: [route, { ...route, id: "r2", code: "R2", name: "Al Barsha", vehicle: { id: "v2", plate_no: "DXB L 10273", capacity: 22 }, driver: null, stops: stops.slice(1) }] },
  "GET /routes/r1/students": { data: riders },
  "GET /vehicles": { data: [
    { id: "v1", school_id: "s1", plate_no: "DXB K 48211", model: "Toyota Hiace 2023", capacity: 14, registration_expiry: "2027-03-02", insurance_expiry: "2027-01-15", is_active: true },
    { id: "v2", school_id: "s1", plate_no: "DXB L 10273", model: "Nissan Civilian", capacity: 22, registration_expiry: "2027-09-30", insurance_expiry: "2027-09-30", is_active: true },
  ] },
  "GET /driver/trips/today": { data: [
    { id: "tr1", route_id: "r1", trip_date: today, direction: "PICKUP", status: "COMPLETED", started_at: `${today}T03:00:00Z`, ended_at: `${today}T03:45:00Z`, route: { id: "r1", code: "R1", name: route.name }, stops, riders, events: [{ student_id: "s1", type: "BOARDED", occurred_at: `${today}T03:05:00Z` }, { student_id: "s1", type: "DROPPED", occurred_at: `${today}T03:45:00Z` }] },
    { id: "tr2", route_id: "r1", trip_date: today, direction: "DROP", status: "IN_PROGRESS", started_at: `${today}T09:30:00Z`, ended_at: null, route: { id: "r1", code: "R1", name: route.name }, stops, riders: riders.filter((r) => r.direction !== "PICKUP"), events: [{ student_id: "s1", type: "BOARDED", occurred_at: `${today}T09:31:00Z` }, { student_id: "s5", type: "BOARDED", occurred_at: `${today}T09:31:00Z` }, { student_id: "s3", type: "ABSENT", occurred_at: `${today}T09:30:00Z` }] },
  ] },
  "GET /conversations": { data: [
    { id: "cv1", student_id: "s1", subject: "Pickup on Thursday", last_message_at: `${today}T06:12:00Z`, unread: 1, student: kid("s1", "Maitha", "Al Nuaimi", "ميثاء") },
    { id: "cv2", student_id: "s3", subject: "Swimming kit", last_message_at: "2026-12-22T08:00:00Z", unread: 0, student: kid("s3", "Aarav", "Shah", null) },
  ] },
  "GET /conversations/cv1/messages": { data: [
    { id: "mg1", conversation_id: "cv1", sender_id: "u8", body: "Hello, my father Saeed will collect Maitha on Thursday at 1 pm. Is that alright?", created_at: `${today}T05:40:00Z`, sender: { id: "u8", first_name: "Amna", last_name: "Al Nuaimi" } },
    { id: "mg2", conversation_id: "cv1", sender_id: "u1", body: "Thank you for letting us know. Saeed isn't on Maitha's pickup list yet. Could you add him from the app, or reply here and we'll do it with you?", created_at: `${today}T06:02:00Z`, sender: { id: "u1", first_name: "Aisha", last_name: "Al Mansoori" } },
    { id: "mg3", conversation_id: "cv1", sender_id: "u8", body: "I'll add him now, thank you.", created_at: `${today}T06:12:00Z`, sender: { id: "u8", first_name: "Amna", last_name: "Al Nuaimi" } },
  ] },
  "GET /announcements": page([
    { id: "an1", school_id: "s1", title_en: "Winter break", title_ar: "عطلة الشتاء", body_en: "The nursery is closed from 28 December to 1 January. We reopen on Monday 4 January.", body_ar: "تغلق الحضانة من 28 ديسمبر إلى 1 يناير، ونعود يوم الاثنين 4 يناير.", channels: ["IN_APP", "EMAIL"], publish_at: "2026-12-20T05:00:00Z", expires_at: "2027-01-04T19:59:00Z", is_pinned: true, created_at: "2026-12-19T10:00:00Z", audiences: [{ id: "aa1", audience_type: "PARENTS", target_id: null }] },
    { id: "an2", school_id: "s1", title_en: "FS1 aquarium trip", title_ar: null, body_en: "FS1 classes visit the aquarium on 14 January. Please sign the consent form by 10 January.", body_ar: null, channels: ["IN_APP"], publish_at: "2027-01-05T05:00:00Z", expires_at: null, is_pinned: false, created_at: "2026-12-26T10:00:00Z", audiences: [{ id: "aa2", audience_type: "PROGRAM", target_id: "p1" }] },
  ]),
};
