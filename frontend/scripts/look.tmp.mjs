// Temporary: screenshots pages from the dev server. Delete after use.
import { chromium } from "@playwright/test";
const [, , who, outDir, width, ...paths] = process.argv;
const base = "http://localhost:3001";
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: Number(width), height: Number(width) < 600 ? 844 : 900 }, deviceScaleFactor: 1 });
const page = await context.newPage();
await page.goto(`${base}/login/`);
await page.getByLabel("Email or phone number").fill(who);
await page.getByLabel("Password", { exact: true }).fill("Adunni@2026");
await page.getByRole("button", { name: "Sign in" }).click();
await page.waitForURL((url) => !url.pathname.startsWith("/login"));
for (const path of paths) {
  const [route, action] = path.split("|");
  await page.goto(base + route);
  await page.waitForLoadState("networkidle");
  await page.waitForTimeout(1200);
  if (action) {
    await page.getByRole("button", { name: action.replace(/^=/, ""), exact: action.startsWith("=") }).first().click();
    await page.waitForTimeout(700);
  }
  const name = (route + (action ?? "")).replace(/[^a-z0-9]+/gi, "-").replace(/^-|-$/g, "") || "home";
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: Number(width) >= 600 && !action });
}
await browser.close();
