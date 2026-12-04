// Temporary: P7 report screenshots. Deleted after use.
import { chromium } from "@playwright/test";

const out = "/Users/Bankork/Sites/PP/bizzmag/docs/phases/p7-screenshots";
const base = "http://127.0.0.1:3100";
const browser = await chromium.launch();

async function person(identifier, phone = false) {
  const context = await browser.newContext(phone ? { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true } : { viewport: { width: 1280, height: 900 } });
  const page = await context.newPage();
  await page.goto(`${base}/login/`);
  await page.getByLabel(/Email or phone/).fill(identifier);
  await page.getByLabel("Password", { exact: true }).fill("Adunni@2026");
  await page.getByRole("button", { name: "Sign in" }).click();
  await page.waitForURL((url) => !url.pathname.startsWith("/login"));
  return page;
}

async function shot(page, name, full = true) {
  await page.waitForTimeout(600);
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: full });
  console.log("saved", name);
}

const chiamaka = await person("chiamaka@adunni.test", true);
await chiamaka.goto(`${base}/staff/performance/`);
await chiamaka.getByText("Allocated contribution").first().waitFor();
await shot(chiamaka, "01-staff-my-performance-phone");

const owner = await person("adunni@adunni.test");
await owner.goto(`${base}/admin/performance/`);
await owner.getByRole("button", { name: "This month" }).click();
await owner.getByTestId("reconciliation").waitFor();
await shot(owner, "02-admin-team-performance");
await owner.getByRole("button", { name: /^Open / }).first().click();
await owner.getByTestId("person-detail").waitFor();
await shot(owner, "03-admin-person-detail");

await owner.goto(`${base}/admin/bonuses/rules/`);
await owner.getByTestId("bonus-rule").first().waitFor();
await shot(owner, "04-bonus-rules");
await owner.getByRole("button", { name: "New rule" }).click();
const form = owner.getByRole("form", { name: "New bonus rule" });
await form.getByLabel("Name", { exact: true }).fill("Senior stylists, tiered");
await form.getByLabel("Formula").selectOption("tiered");
await form.getByRole("button", { name: "Add a tier" }).click();
await form.getByLabel("Tier 2 from (₦)").fill("300,000");
await form.getByLabel("Rate (%)").nth(1).fill("3");
await form.getByLabel("Tier 3 from (₦)").fill("500,000");
await form.getByLabel("Rate (%)").nth(2).fill("5");
await form.getByLabel(/If someone has/).fill("600,000");
await form.getByRole("button", { name: "Show the bonus" }).click();
await form.getByTestId("rule-preview").waitFor();
await shot(owner, "05-rule-editor-try-it");

await owner.goto(`${base}/admin/bonuses/`);
await owner.getByRole("list", { name: "Calculated periods" }).waitFor();
await shot(owner, "06-bonus-periods", false);
await owner.getByRole("button", { name: /^Open .*Stylists 5%/ }).first().click();
const run = owner.getByTestId("bonus-run");
await run.waitFor();
await shot(owner, "07-bonus-run-waiting");
const withAdjustment = run.getByTestId("bonus-line").filter({ hasText: "adjustments" }).first();
await withAdjustment.getByRole("button", { name: /^Show how/ }).click();
await withAdjustment.getByTestId("bonus-line-detail").waitFor();
await withAdjustment.scrollIntoViewIfNeeded();
await shot(owner, "08-bonus-line-how");
await run.getByRole("button", { name: /^Approve all/ }).click();
await owner.getByRole("dialog").getByRole("button", { name: "Approve all" }).click();
await run.getByTestId("bonus-line").first().getByRole("button", { name: "Record payment" }).waitFor();
await run.getByTestId("bonus-line").first().getByRole("button", { name: "Record payment" }).click();
await owner.getByRole("dialog").getByLabel("Reference (optional)").fill("GTB 004122");
await shot(owner, "09-record-payment", false);
await owner.getByRole("dialog").getByRole("button", { name: /^Record ₦/ }).click();
await owner.waitForTimeout(800);
await shot(owner, "10-bonus-run-approved-one-paid");

await owner.goto(`${base}/admin/bonuses/adjustments/`);
await owner.getByRole("table", { name: "Adjustments" }).waitFor();
await shot(owner, "11-bonus-adjustments");

await owner.goto(`${base}/admin/`);
await owner.getByRole("button", { name: "This month" }).click();
await owner.getByTestId("staff-allocated").waitFor();
await owner.getByText(/^Paid in the period:/).scrollIntoViewIfNeeded();
await shot(owner, "12-dashboard-staff-and-bonuses");

const chiamakaAgain = await person("chiamaka@adunni.test", true);
await chiamakaAgain.goto(`${base}/staff/performance/`);
await chiamakaAgain.getByText("My bonuses", { exact: true }).scrollIntoViewIfNeeded();
await shot(chiamakaAgain, "13-staff-my-bonuses-phone");

await browser.close();
