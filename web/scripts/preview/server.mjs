// Serves the static export (out/) with a sample API, so screens can be
// photographed without a real backend. For design previews only.
import { createServer } from "node:http";
import { readFile, stat } from "node:fs/promises";
import { extname, join, normalize } from "node:path";

const root = new URL("../../out/", import.meta.url).pathname;
const types = { ".html": "text/html; charset=utf-8", ".js": "text/javascript", ".css": "text/css", ".ico": "image/x-icon", ".txt": "text/plain", ".svg": "image/svg+xml", ".woff2": "font/woff2" };
const days = [...Array(14)].map((_, i) => new Date(Date.now() - (13 - i) * 864e5).toISOString().slice(0, 10));

const api = {
  "POST /auth/refresh": { access_token: "preview" },
  "GET /me": { data: {
    user: { id: "u1", first_name: "Aisha", last_name: "Al Mansoori", email: "admin@example.com", preferred_locale: "en" },
    tenant: { id: "t1", name: "Little Stars Nursery Group", slug: "demo" },
    schools: [{ id: "s1", code: "JLT", name_en: "Little Stars Nursery, JLT", name_ar: null }],
    permissions: ["reports.dashboard.read", "reports.report.read", "reports.report.export", "crm.lead.read", "crm.follow_up.read", "attendance.student.read", "attendance.staff.read", "finance.invoice.read", "finance.payment.read", "admissions.application.read", "staff.leave.read", "finance.refund.approve", "staff.leave.approve", "crm.lead.create", "admissions.application.approve"],
  } },
  "GET /dashboard": { data: {
    date: days.at(-1),
    customised: false,
    tiles: [
      { key: "children_present", visible: true, value: 96, of: 104, not_marked: 3, link: "/attendance" },
      { key: "staff_in", visible: true, value: 21, of: 23, link: "/attendance/staff" },
      { key: "fees_overdue", visible: true, value: 14, amount: "48250.00", currency: "AED", link: "/invoices?status=OVERDUE" },
      { key: "new_enquiries", visible: true, value: 5, this_week: 27, link: "/leads" },
      { key: "follow_ups_due", visible: true, value: 9, overdue: 2, link: "/leads?follow_up=due" },
      { key: "applications_to_review", visible: true, value: 6, link: "/applications" },
      { key: "collected_today", visible: false, value: 4, amount: "12600.00", currency: "AED", link: "/payments" },
      { key: "leave_today", visible: false, value: 1, link: "/leave-requests" },
    ],
    approvals: [
      { type: "refund", count: 2, link: "/refunds", items: [{ id: "r1", title: "RFD-000012", amount: "1500.00", detail: "Sibling discount applied late" }, { id: "r2", title: "RFD-000013", amount: "350.00", detail: "Duplicate bus fee" }] },
      { type: "leave", count: 1, link: "/leave-requests", items: [{ id: "l1", title: "Fatima Khan", start_date: days.at(-1), end_date: days.at(-1) }] },
      { type: "admission", count: 1, link: "/applications", items: [{ id: "a1", title: "ADM-000031", detail: "Maitha Al Nuaimi" }] },
    ],
    trends: {
      attendance: days.map((date, i) => ({ date, value: [91, 93, null, 94, 92, 95, 90, 93, 96, 92, 94, 91, 95, 92][i] })),
      enquiries: days.map((date, i) => ({ date, value: [3, 5, 2, 6, 4, 1, 0, 7, 5, 4, 8, 6, 3, 5][i] })),
      collections: days.map((date, i) => ({ date, value: [4200, 9800, 3100, 12600, 7400, 0, 0, 15800, 6200, 5400, 11200, 8900, 4100, 12600][i] })),
    },
  } },
  "GET /exports": { data: [] },
  "GET /notifications": { data: [], unread: 3 },
};

createServer(async (req, res) => {
  const url = new URL(req.url, "http://localhost");
  if (url.pathname.startsWith("/api/v1/")) {
    const body = api[`${req.method} ${url.pathname.slice(7)}`] ?? { data: [] };
    res.writeHead(200, { "Content-Type": "application/json" });
    return res.end(JSON.stringify(body));
  }
  let path = normalize(join(root, decodeURIComponent(url.pathname)));
  if (!path.startsWith(root)) return res.writeHead(403).end();
  try {
    if ((await stat(path)).isDirectory()) path = join(path, "index.html");
    res.writeHead(200, { "Content-Type": types[extname(path)] ?? "application/octet-stream" });
    res.end(await readFile(path));
  } catch {
    res.writeHead(404).end("Not found");
  }
}).listen(4173, () => console.log("Preview on http://localhost:4173"));
