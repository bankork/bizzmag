import { readFile } from "node:fs/promises";
import { expect, test, type Browser, type Page } from "@playwright/test";
import { closePeople, personOnOwnDevice, signInAndWait } from "./support";

/**
 * Phase 6 journeys (Release 1): a cashier's end of day with a shortage, the
 * money block after submitting, a return and resubmission, approval, the
 * owner's dashboard, reopening, imports, reports and the audit search.
 *
 * Emeka (the second cashier) closes his day here, and the owner reopens it
 * at the end, so later specs can still take money with any cashier.
 */

async function person(browser: Browser, identifier: string): Promise<Page> {
  return personOnOwnDevice(browser, identifier);
}

test.afterEach(closePeople);

function naira(text: string): number {
  return Number(text.replace(/[₦,]/g, ""));
}

function typed(amount: number): string {
  return amount.toLocaleString("en-NG", { minimumFractionDigits: 0, maximumFractionDigits: 2 });
}

async function openPaidGuestVisit(desk: Page, guest: string) {
  await desk.goto("/desk/visits/new/");
  await desk.getByRole("button", { name: "Walk-in guest" }).click();
  await desk.getByLabel("Guest name").fill(guest);
  await desk.getByLabel("Find a service or product").fill("Wash and blow-dry");
  await desk.getByRole("button", { name: "Add Wash and blow-dry", exact: true }).click();
  await desk.getByRole("button", { name: "Open visit" }).click();
  await desk.getByRole("link", { name: "Go to the visit" }).click();
  await expect(desk.getByRole("heading", { name: guest })).toBeVisible();
}

test("a cashier closes the day ₦2,000 short with a note, cannot take more money, is returned, resubmits, is approved, and the owner sees and reopens it", async ({ page, browser }) => {
  test.setTimeout(150_000);
  await signInAndWait(page, "emeka@adunni.test");
  await openPaidGuestVisit(page, "Yewande");
  await page.getByRole("button", { name: "Record payment" }).click();
  const pay = page.getByRole("dialog");
  await pay.getByRole("button", { name: /^Record ₦/ }).click();
  await expect(pay.getByText("Payment recorded")).toBeVisible();
  await pay.getByRole("button", { name: "Done" }).click();

  await page.goto("/desk/closing/");
  const cash = naira((await page.getByTestId("expected-cash").textContent()) ?? "0");
  const pos = naira((await page.getByTestId("expected-pos").textContent()) ?? "0");
  expect(cash).toBeGreaterThanOrEqual(6000);
  await page.getByLabel(/Cash counted/).fill(typed(cash - 2000));
  await page.getByLabel(/POS slip total/).fill(typed(pos));
  const transfers = page.getByRole("checkbox");
  if (await transfers.count()) {
    await transfers.check();
  }
  await expect(page.getByTestId("cash-difference")).toContainText("-₦2,000.00 short");

  await page.getByRole("button", { name: "Submit end of day" }).click();
  let dialog = page.getByRole("dialog");
  await dialog.getByRole("button", { name: "Submit" }).click();
  await expect(dialog).toContainText("Add a note that explains the difference");
  await dialog.getByRole("button", { name: "Cancel" }).click();
  await page.getByLabel(/^Note/).fill("Gave a customer ₦2,000 too much change");
  await page.getByRole("button", { name: "Submit end of day" }).click();
  dialog = page.getByRole("dialog");
  await dialog.getByRole("button", { name: "Submit" }).click();
  await expect(page.getByText(/You cannot record more money for this day/)).toBeVisible();

  // The money block (FR-CASH-010): another payment today is refused.
  await openPaidGuestVisit(page, "Kunle");
  await page.getByRole("button", { name: "Record payment" }).click();
  const refused = page.getByRole("dialog");
  await refused.getByRole("button", { name: /^Record ₦/ }).click();
  await expect(refused).toContainText("You have already submitted your end of day");
  await refused.getByRole("button", { name: "Back" }).click();

  // The supervisor returns it; Emeka counts again and resubmits.
  const ngozi = await person(browser, "ngozi@adunni.test");
  await ngozi.goto("/admin/closings/");
  // Yesterday's demo closings are waiting too; today's is the one ₦2,000 short.
  const row = ngozi.getByRole("list", { name: "Closings" }).getByRole("listitem").filter({ hasText: "Emeka" }).filter({ hasText: "-₦2,000.00 short" });
  await expect(row).toHaveCount(1);
  await row.getByRole("button").click();
  await ngozi.getByRole("button", { name: "Ask to recount" }).click();
  dialog = ngozi.getByRole("dialog");
  await dialog.getByLabel("Reason").fill("Count the drawer once more");
  await dialog.getByRole("button", { name: "Send back" }).click();
  await expect(dialog).toBeHidden();

  await page.goto("/desk/closing/");
  await expect(page.getByText("Returned to you: Count the drawer once more. Correct your figures and submit again.")).toBeVisible();
  await page.getByRole("button", { name: "Submit end of day" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Submit" }).click();
  await expect(page.getByText(/You cannot record more money for this day/)).toBeVisible();

  await ngozi.reload();
  const again = ngozi.getByRole("list", { name: "Closings" }).getByRole("listitem").filter({ hasText: "Emeka" }).filter({ hasText: "-₦2,000.00 short" });
  await again.getByRole("button").click();
  await expect(ngozi.getByTestId("closing-detail")).toContainText("Earlier submissions (1)");
  await ngozi.getByTestId("closing-detail").getByRole("button", { name: /^Approve/ }).click();
  await expect(again).toHaveCount(0);

  // The owner sees it on the dashboard and reopens it.
  const owner = await person(browser, "adunni@adunni.test");
  await owner.goto("/admin/");
  await expect(owner.getByTestId("billed")).toBeVisible();
  await expect(owner.getByRole("list", { name: "Review queue" })).toContainText("End of day does not match");
  await expect(owner.getByRole("list", { name: "Closings that do not match" })).toContainText("Emeka");

  await owner.goto("/admin/closings/");
  await owner.getByRole("group", { name: "Show" }).getByRole("button", { name: "Approved", exact: true }).click();
  const approved = owner.getByRole("list", { name: "Closings" }).getByRole("listitem").filter({ hasText: "Emeka" }).filter({ hasText: "-₦2,000.00 short" });
  await approved.getByRole("button").click();
  await owner.getByRole("button", { name: "Reopen" }).click();
  dialog = owner.getByRole("dialog");
  await dialog.getByLabel("Reason").fill("Found the ₦2,000 in the tip jar");
  await dialog.getByRole("button", { name: "Reopen" }).click();
  await expect(dialog).toBeHidden();

  await page.goto("/desk/closing/");
  await expect(page.getByText("Reopened by the owner: Found the ₦2,000 in the tip jar")).toBeVisible();
});

test("the owner imports customers: a bad row is shown, the fixed file is imported, and the customers are there", async ({ page }) => {
  test.setTimeout(90_000);
  await signInAndWait(page, "adunni@adunni.test");
  await page.goto("/admin/imports/");
  await page.getByLabel(/Customers/).check();
  await page.getByLabel(/^File/).setInputFiles({ name: "customers.csv", mimeType: "text/csv", buffer: Buffer.from("name,phone,email\nIfeoma Nnadi,0913 000 4401,ifeoma@example.com\nOluchi Eze,12345,\n") });
  await page.getByRole("button", { name: "Check file" }).click();
  await expect(page.getByRole("list", { name: "Rows to look at" })).toContainText("Row 3");
  await expect(page.getByRole("button", { name: /^Import \d/ })).toHaveCount(0);
  await page.getByRole("button", { name: "Discard" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Discard" }).click();

  await page.getByLabel(/^File/).setInputFiles({ name: "customers-fixed.csv", mimeType: "text/csv", buffer: Buffer.from("name,phone,email\nIfeoma Nnadi,0913 000 4401,ifeoma@example.com\nOluchi Eze,0913 000 4402,\n") });
  await page.getByRole("button", { name: "Check file" }).click();
  await page.getByRole("button", { name: "Import 2 rows" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Import" }).click();
  await expect(page.getByRole("table", { name: "Import history" })).toContainText("2 created, 0 skipped");

  await page.goto("/desk/customers/");
  await page.getByLabel("Search customers").fill("Oluchi Eze");
  await expect(page.getByRole("link", { name: /Oluchi Eze/ })).toBeVisible();
});

test("the owner downloads a report as CSV and finds the end-of-day steps in the audit log", async ({ page }) => {
  test.setTimeout(60_000);
  await signInAndWait(page, "adunni@adunni.test");
  await page.goto("/admin/reports/?report=payments");
  await expect(page.getByRole("table", { name: "Payments by method" })).toContainText("Cash");
  const [download] = await Promise.all([page.waitForEvent("download"), page.getByRole("button", { name: "Download CSV" }).click()]);
  expect(download.suggestedFilename()).toMatch(/^payments-\d{4}-\d{2}-\d{2}-to-\d{4}-\d{2}-\d{2}\.csv$/);
  const csv = await readFile((await download.path()) ?? "", "utf8");
  expect(csv).toContain("Method,Payments,Received,Reversed,Refunded,Collected");

  await page.goto("/admin/audit/");
  await page.getByLabel("Kind").selectOption({ label: "Money" });
  await page.getByLabel("Search", { exact: true }).fill("tip jar");
  await expect(page.getByRole("table", { name: "Audit entries" })).toContainText("End of day reopened");
  await expect(page.getByRole("table", { name: "Audit entries" })).toContainText("Found the ₦2,000 in the tip jar");
});
