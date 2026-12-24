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
await browser.close();
