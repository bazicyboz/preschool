// Photographs each login's dashboard in English and Arabic from the preview server.
import { chromium } from "playwright";
import { mkdirSync } from "node:fs";

mkdirSync("screenshots", { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
const views = ["admin", "principal", "admissions", "accounts", "teacher", "reception", "driver", "parent"];

for (const view of views) {
  await fetch(`http://localhost:4173/__role/${view}`);
  for (const lang of ["en", "ar"]) {
    await page.goto(`http://localhost:4173/${lang}/`, { waitUntil: "networkidle" });
    await page.waitForSelector("h2");
    await page.screenshot({ path: `screenshots/${view}-${lang}.png`, fullPage: true });
  }
}
await fetch("http://localhost:4173/__role/teacher");
await page.goto("http://localhost:4173/en/", { waitUntil: "networkidle" });
await page.getByRole("button", { name: "Customize" }).click();
await page.screenshot({ path: "screenshots/teacher-customize-en.png", fullPage: true });
await fetch("http://localhost:4173/__role/admin");
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/users/`, { waitUntil: "networkidle" });
  await page.waitForSelector("table");
  await page.screenshot({ path: `screenshots/users-${lang}.png`, fullPage: true });
  await page.getByRole("button", { name: lang === "ar" ? "تعديل" : "Edit" }).nth(1).click();
  await page.screenshot({ path: `screenshots/users-edit-${lang}.png`, fullPage: true });
}
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/applications/view/?id=a3`, { waitUntil: "networkidle" });
  await page.waitForTimeout(400);
  await page.screenshot({ path: `screenshots/b9-${lang}-app-route.png`, fullPage: true });
}
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/applications/form/?id=a3`, { waitUntil: "networkidle" });
  await page.waitForTimeout(500);
  await page.screenshot({ path: `screenshots/b9-${lang}-app-form.png`, fullPage: true });
}
await page.goto("http://localhost:4173/en/applications/", { waitUntil: "networkidle" });
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b9-en-applications.png", fullPage: true });
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/fees/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(400);
  await page.screenshot({ path: `screenshots/b11-${lang}-service-fees.png`, fullPage: true });
}
await page.goto("http://localhost:4173/en/students/view/?id=s1", { waitUntil: "networkidle" });
await page.getByRole("tab", { name: "Fees" }).click();
await page.waitForTimeout(400);
await page.screenshot({ path: "screenshots/b11-en-student-fees.png", fullPage: true });
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/applications/import/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(300);
  await page.screenshot({ path: `screenshots/b10-${lang}-upload.png`, fullPage: true });
  await page.setInputFiles('input[type="file"]', { name: "export.csv", mimeType: "text/csv", buffer: Buffer.from("id,full_name,dob\n") });
  await page.waitForSelector("table");
  await page.waitForTimeout(300);
  await page.screenshot({ path: `screenshots/b10-${lang}-upload-check.png`, fullPage: true });
}
await page.goto("http://localhost:4173/en/users/", { waitUntil: "networkidle" });
await page.getByRole("tab", { name: "Roles" }).click();
await page.waitForSelector("text=Enquiries and leads");
await page.screenshot({ path: "screenshots/users-roles-en.png", fullPage: true });
await page.getByRole("button", { name: "Add user" }).click();
await page.screenshot({ path: "screenshots/users-add-en.png", fullPage: true });
// Batch 1 screens, in English and Arabic.
const batch1 = ["applications/", "applications/view/?id=a1", "students/", "students/view/?id=s1", "families/", "families/view/?id=f1", "classes/", "attendance/"];
for (const lang of ["en", "ar"]) {
  for (const path of batch1) {
    await page.goto(`http://localhost:4173/${lang}/${path}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `screenshots/b1-${lang}-${path.replace(/[/?=]+/g, "-").replace(/-$/, "")}.png`, fullPage: true });
  }
}
await page.goto("http://localhost:4173/en/students/view/?id=s1", { waitUntil: "networkidle" });
await page.getByRole("tab", { name: "Medical" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b1-en-student-medical.png", fullPage: true });
await page.goto("http://localhost:4173/en/attendance/", { waitUntil: "networkidle" });
await page.getByRole("tab", { name: "Check-in and pickup" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b1-en-attendance-desk.png", fullPage: true });
// Batch 2: fees.
for (const lang of ["en", "ar"]) {
  for (const path of ["invoices/", "invoices/view/?id=i1", "payments/", "refunds/", "fees/"]) {
    await page.goto(`http://localhost:4173/${lang}/${path}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `screenshots/b2-${lang}-${path.replace(/[/?=]+/g, "-").replace(/-$/, "")}.png`, fullPage: true });
  }
}
await page.goto("http://localhost:4173/en/payments/?id=p1", { waitUntil: "networkidle" });
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b2-en-payment-panel.png", fullPage: true });
await page.goto("http://localhost:4173/en/invoices/view/?id=i1", { waitUntil: "networkidle" });
await page.getByRole("button", { name: "Record a payment" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b2-en-record-payment.png", fullPage: true });
// Batch 3: staff and classroom.
for (const lang of ["en", "ar"]) {
  for (const path of ["staff/", "staff/view/?id=st1", "leave-requests/", "lesson-plans/", "daily-logs/", "observations/"]) {
    await page.goto(`http://localhost:4173/${lang}/${path}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `screenshots/b3-${lang}-${path.replace(/[/?=]+/g, "-").replace(/-$/, "")}.png`, fullPage: true });
  }
}
await page.goto("http://localhost:4173/en/lesson-plans/", { waitUntil: "networkidle" });
await page.getByText("Counting with bears").click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b3-en-plan-open.png", fullPage: true });
await page.goto("http://localhost:4173/en/observations/", { waitUntil: "networkidle" });
await page.getByRole("button", { name: "Maitha Al Nuaimi" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b3-en-observations-child.png", fullPage: true });
// Batch 4: transport, driver, messages, announcements.
for (const lang of ["en", "ar"]) {
  for (const path of ["transport/", "messages/", "announcements/"]) {
    await page.goto(`http://localhost:4173/${lang}/${path}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `screenshots/b4-${lang}-${path.replace(/[/?=]+/g, "-").replace(/-$/, "")}.png`, fullPage: true });
  }
}
await page.goto("http://localhost:4173/en/transport/", { waitUntil: "networkidle" });
await page.getByText("Jumeirah and JLT").click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b4-en-manifest.png", fullPage: true });
await page.goto("http://localhost:4173/en/messages/", { waitUntil: "networkidle" });
await page.getByText("Pickup on Thursday").click();
await page.waitForTimeout(400);
await page.screenshot({ path: "screenshots/b4-en-thread.png", fullPage: true });
await fetch("http://localhost:4173/__role/driver");
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/driver/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(300);
  await page.screenshot({ path: `screenshots/b4-${lang}-driver.png`, fullPage: true });
}
await page.setViewportSize({ width: 390, height: 844 });
await page.goto("http://localhost:4173/en/driver/", { waitUntil: "networkidle" });
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b4-en-driver-phone.png", fullPage: true });
await page.setViewportSize({ width: 1440, height: 900 });
await fetch("http://localhost:4173/__role/parent");
for (const lang of ["en", "ar"]) {
  for (const path of ["portal/", "portal/child/?id=s1", "portal/invoices/"]) {
    await page.goto(`http://localhost:4173/${lang}/${path}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `screenshots/b5-${lang}-${path.replace(/[/?=]+/g, "-").replace(/-$/, "")}.png`, fullPage: true });
  }
}
await page.goto("http://localhost:4173/en/portal/child/?id=s1", { waitUntil: "networkidle" });
await page.getByRole("tab", { name: "Details" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b5-en-portal-details.png", fullPage: true });
await page.setViewportSize({ width: 390, height: 844 });
await page.goto("http://localhost:4173/en/portal/", { waitUntil: "networkidle" });
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b5-en-portal-phone.png", fullPage: true });
await page.setViewportSize({ width: 1440, height: 900 });
await fetch("http://localhost:4173/__role/teacher");
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/teacher/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(300);
  await page.screenshot({ path: `screenshots/b5-${lang}-teacher.png`, fullPage: true });
}
await fetch("http://localhost:4173/__role/admin");
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/facility/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(300);
  await page.screenshot({ path: `screenshots/b6-${lang}-rooms.png`, fullPage: true });
  for (const [key, name] of [["care", lang === "en" ? "Care log" : "سجل الرعاية"], ["incidents", lang === "en" ? "Incidents" : "الحوادث"], ["safety", lang === "en" ? "Safety checks" : "فحوص السلامة"], ["repairs", lang === "en" ? "Repairs and equipment" : "الإصلاحات والمعدات"]]) {
    await page.goto(`http://localhost:4173/${lang}/facility/?tab=${key}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(400);
    await page.screenshot({ path: `screenshots/b6-${lang}-${key}.png`, fullPage: true });
  }
}
await page.goto("http://localhost:4173/en/facility/?tab=incidents", { waitUntil: "networkidle" });
await page.getByText("Tripped on the slide steps").first().click();
await page.waitForTimeout(400);
await page.screenshot({ path: "screenshots/b6-en-incident.png", fullPage: true });
await fetch("http://localhost:4173/__role/parent");
await page.goto("http://localhost:4173/en/portal/child/?id=s1", { waitUntil: "networkidle" });
await page.getByRole("tab", { name: "Care and incidents" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b6-en-portal-care.png", fullPage: true });
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/register/?form=demo`, { waitUntil: "networkidle" });
  await page.waitForTimeout(300);
  await page.screenshot({ path: `screenshots/b7-${lang}-register.png`, fullPage: true });
}
await page.goto("http://localhost:4173/en/register/?form=demo", { waitUntil: "networkidle" });
await page.getByRole("button", { name: "Next" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b7-en-register-errors.png", fullPage: true });
await page.getByRole("button", { name: "Parents" }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b7-en-register-parents.png", fullPage: true });
await page.setViewportSize({ width: 390, height: 844 });
await page.goto("http://localhost:4173/ar/register/?form=demo", { waitUntil: "networkidle" });
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b7-ar-register-phone.png", fullPage: true });
await page.setViewportSize({ width: 1440, height: 900 });
await fetch("http://localhost:4173/__role/admin");
await page.goto("http://localhost:4173/en/applications/", { waitUntil: "networkidle" });
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b7-en-applications.png", fullPage: true });
await page.getByRole("button", { name: "Online registration form" }).click();
await page.waitForTimeout(400);
await page.screenshot({ path: "screenshots/b7-en-forms.png", fullPage: true });
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/applications/view/?id=a2`, { waitUntil: "networkidle" });
  await page.waitForTimeout(400);
  await page.screenshot({ path: `screenshots/b7-${lang}-application.png`, fullPage: true });
}
await fetch("http://localhost:4173/__role/admin");
for (const lang of ["en", "ar"]) {
  for (const tab of ["org", "branches", "years", "me", "audit", "instagram"]) {
    await page.goto(`http://localhost:4173/${lang}/settings/?tab=${tab}`, { waitUntil: "networkidle" });
    await page.waitForTimeout(350);
    await page.screenshot({ path: `screenshots/b8-${lang}-${tab}.png`, fullPage: true });
  }
}
await page.goto("http://localhost:4173/en/settings/?tab=audit", { waitUntil: "networkidle" });
await page.locator("button[aria-expanded]").first().click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b8-en-audit-open.png", fullPage: true });
await fetch("http://localhost:4173/__role/admin");
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/daycare/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(350);
  await page.screenshot({ path: `screenshots/b9-${lang}-daycare.png`, fullPage: true });
}
await page.goto("http://localhost:4173/en/daycare/", { waitUntil: "networkidle" });
await page.getByRole("tab", { name: "Packages and prices" }).or(page.getByRole("button", { name: "Packages and prices" })).first().click();
await page.waitForTimeout(350);
await page.screenshot({ path: "screenshots/b9-en-packages.png", fullPage: true });
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/daycare/new/`, { waitUntil: "networkidle" });
  await page.waitForTimeout(300);
  await page.locator("select").first().selectOption("a9");
  await page.screenshot({ path: `screenshots/b9-${lang}-new-1.png`, fullPage: true });
  const next = lang === "en" ? "Next" : "التالي";
  await page.getByRole("button", { name: next, exact: true }).click();
  await page.locator("main button").filter({ hasText: lang === "en" ? "3 days a week" : "3 أيام أسبوعيًا" }).first().click();
  for (const d of lang === "en" ? ["Mon", "Wed", "Thu"] : ["الاثنين", "الأربعاء", "الخميس"]) await page.getByRole("button", { name: d, exact: true }).click();
  await page.screenshot({ path: `screenshots/b9-${lang}-new-2.png`, fullPage: true });
  await page.getByRole("button", { name: next, exact: true }).click();
  await page.locator("main button").filter({ hasText: lang === "en" ? "Toddlers" : "الدارجون" }).first().click();
  await page.screenshot({ path: `screenshots/b9-${lang}-new-3.png`, fullPage: true });
  await page.getByRole("button", { name: next, exact: true }).click();
  await page.waitForTimeout(400);
  await page.screenshot({ path: `screenshots/b9-${lang}-new-4.png`, fullPage: true });
}
await page.goto("http://localhost:4173/en/users/", { waitUntil: "networkidle" });
await page.getByRole("button", { name: /Add user|Invite/ }).first().click();
await page.waitForTimeout(300);
await page.screenshot({ path: "screenshots/b9-en-user-password.png", fullPage: true });
for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/users/`, { waitUntil: "networkidle" });
  await page.getByRole("button", { name: lang === "en" ? "Edit" : "تعديل" }).nth(3).click();
  await page.waitForTimeout(300);
  await page.screenshot({ path: `screenshots/b9-${lang}-user-edit-password.png`, fullPage: true });
}
await page.goto("http://localhost:4173/en/classes/", { waitUntil: "networkidle" });
await page.getByRole("button", { name: /Add class/i }).first().click();
await page.waitForTimeout(300);
await page.locator("select").filter({ hasText: "Add new program" }).selectOption("__new");
await page.waitForTimeout(200);
await page.screenshot({ path: "screenshots/b9-en-class-program.png", fullPage: true });
await browser.close();
