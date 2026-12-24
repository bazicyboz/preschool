// Photographs the dashboard in English and Arabic from the preview server.
import { chromium } from "playwright";
import { mkdirSync } from "node:fs";

mkdirSync("screenshots", { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });

for (const lang of ["en", "ar"]) {
  await page.goto(`http://localhost:4173/${lang}/`, { waitUntil: "networkidle" });
  await page.waitForSelector("text=/104/");
  await page.screenshot({ path: `screenshots/dashboard-${lang}.png`, fullPage: true });
  await page.getByRole("button", { name: lang === "ar" ? "تخصيص" : "Customize" }).click();
  await page.screenshot({ path: `screenshots/customize-${lang}.png`, fullPage: true });
}
await browser.close();
