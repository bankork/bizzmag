import { expect, test } from "@playwright/test";
import { closePeople, personOnOwnDevice, signInAndWait } from "./support";

/**
 * Phase 7 journeys (Release 2): a stylist's own figures on her phone, the
 * team's figures against revenue, and the owner setting up a weekly rule,
 * calculating last week, approving it and recording one payout.
 */

test.afterEach(closePeople);

test("a stylist sees her own figures with what each one means, and nobody else's", async ({ browser }) => {
  const phone = await personOnOwnDevice(browser, "chiamaka@adunni.test", true);
  await phone.goto("/staff/performance/");

  await expect(phone.getByRole("heading", { name: "My performance" })).toBeVisible();
  await expect(phone.getByRole("group", { name: "Services per week" }).getByRole("button")).toHaveCount(5);
  await phone.getByText("All my figures and bonuses").click();
  await expect(phone.getByText("Allocated contribution")).toBeVisible();
  await expect(phone.getByText(/Not revenue, for information only/)).toBeVisible();
  await expect(phone.getByText("My bonuses", { exact: true })).toBeVisible();

  await phone.goto("/admin/performance/");
  await expect(phone.getByRole("heading", { name: "You do not have access to this page" })).toBeVisible();
});

test("the owner sees staff figures add up to revenue, sets up a weekly bonus, calculates last week, approves it and pays one", async ({ page }) => {
  test.setTimeout(120_000);
  await signInAndWait(page, "adunni@adunni.test");

  await page.goto("/admin/performance/");
  await page.getByRole("button", { name: "This month" }).click();
  await expect(page.getByTestId("reconciliation")).toContainText("add up to the revenue report");

  await page.goto("/admin/bonuses/rules/");
  await page.getByRole("button", { name: "New rule" }).click();
  const form = page.getByRole("form", { name: "New bonus rule" });
  await form.getByLabel("Name", { exact: true }).fill("Weekly 2% (test)");
  await form.getByLabel("Period", { exact: true }).selectOption("weekly");
  await form.getByLabel("Percentage").fill("2");
  await form.getByLabel(/If someone has/).fill("100,000");
  await form.getByRole("button", { name: "Show the bonus" }).click();
  await expect(form.getByTestId("rule-preview")).toContainText("₦2,000.00");
  await form.getByRole("button", { name: "Create rule" }).click();
  await expect(page.getByTestId("bonus-rule").filter({ hasText: "Weekly 2% (test)" })).toContainText("2% of weekly allocated contribution");

  await page.goto("/admin/bonuses/");
  await page.getByLabel("Rule", { exact: true }).selectOption({ label: "Weekly 2% (test)" });
  await page.getByRole("button", { name: "Calculate" }).click();
  const run = page.getByTestId("bonus-run");
  await expect(run).toContainText("2% of weekly allocated contribution");
  await expect(run.getByTestId("bonus-line").first()).toBeVisible();

  await run.getByRole("button", { name: /^Approve all/ }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Approve all" }).click();
  await expect(run.getByTestId("bonus-line").first()).toContainText("Approved, not paid");

  const first = run.getByTestId("bonus-line").first();
  await first.getByRole("button", { name: /^Show how/ }).click();
  await expect(first.getByTestId("bonus-line-detail")).toContainText("Bills used");

  await first.getByRole("button", { name: "Record payment" }).click();
  const pay = page.getByRole("dialog");
  await pay.getByLabel("Reference (optional)").fill("GTB 004122");
  await pay.getByRole("button", { name: /^Record ₦/ }).click();
  await expect(first).toContainText("Paid");
  await expect(first).toContainText("GTB 004122");

  await page.goto("/admin/");
  await expect(page.getByText(/^Paid in the period:/)).toBeVisible();
});
