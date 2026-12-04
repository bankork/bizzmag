import { expect, test } from "@playwright/test";
import { closePeople, signInAndWait } from "./support";

/**
 * Finding work (P7 navigation): bills with money owed at the desk, the
 * menu counts, the Find box and the owner's shortcut tiles.
 */

test.afterEach(closePeople);

test("the desk lists bills not fully paid and the menu shows how many", async ({ page }) => {
  await signInAndWait(page, "kemi@adunni.test");
  await page.goto("/desk/invoices/");
  await page.getByRole("group", { name: "Show" }).getByRole("button", { name: /^Not fully paid/ }).click();

  const invoices = page.getByRole("table", { name: "Invoices" });
  await expect(page.getByText(/bills? with money owed\./)).toBeVisible();
  await expect(invoices.getByText(/owed|Unpaid/).first()).toBeVisible();
  await expect(invoices.getByRole("cell", { name: "Paid", exact: true })).toHaveCount(0);
  await expect(page.getByRole("navigation", { name: "Front desk" }).getByRole("link", { name: /Invoices, \d+ waiting/ })).toBeVisible();
});

test("the owner finds a visit, an invoice or a customer from any page, and the admin home shows what is waiting", async ({ page }) => {
  await signInAndWait(page, "adunni@adunni.test");
  await expect(page.getByRole("navigation", { name: "Waiting for you" })).toBeVisible();
  await page.getByRole("navigation", { name: "Waiting for you" }).getByRole("link", { name: /Unpaid bills/ }).click();
  await expect(page.getByRole("group", { name: "Show" }).getByRole("button", { name: /^Not fully paid/ })).toHaveAttribute("aria-pressed", "true");

  // N1: the bills list opens inside Admin, under Money.
  await expect(page).toHaveURL(/\/admin\/invoices\/\?show=owed/);
  await expect(page.getByRole("navigation", { name: "Owner and admin" }).getByRole("link", { name: /^Invoices/ })).toHaveAttribute("aria-current", "page");

  await page.keyboard.press("Control+k");
  await page.getByLabel("Find a visit, invoice or customer").fill("INV-");
  const dialog = page.getByRole("dialog");
  await expect(dialog.getByRole("region", { name: "Invoices" })).toBeVisible();
  await dialog.getByRole("region", { name: "Invoices" }).getByRole("link").first().click();
  await expect(page).toHaveURL(/\/admin\/invoice\/\?id=\d+/);

  // N5: from the invoice to its visit, whose invoice, payments and customer are linked at the top.
  await page.getByRole("complementary", { name: "Invoice summary" }).getByRole("link", { name: /^Visit V-/ }).click();
  await expect(page).toHaveURL(/\/admin\/visit\/\?id=\d+/);
  const onVisit = page.getByRole("navigation", { name: "On this visit" });
  await expect(onVisit.getByRole("link", { name: /^Invoice INV-/ })).toBeVisible();
  await onVisit.getByRole("link", { name: "Payments and receipts" }).click();
  await expect(page.getByRole("heading", { name: "Payments" })).toBeInViewport();
});

test("the Admin menu reads as four short lists and folds to icons", async ({ page }) => {
  await signInAndWait(page, "adunni@adunni.test");
  const menu = page.getByRole("navigation", { name: "Owner and admin" });

  for (const heading of ["Overview", "Money", "Team", "Salon"]) {
    await expect(menu.getByText(heading, { exact: true })).toBeVisible();
  }

  await menu.getByRole("link", { name: "Visits", exact: true }).click();
  await expect(page).toHaveURL(/\/admin\/visits\/$/);
  await expect(page.getByRole("heading", { name: "Visits", level: 1 })).toBeVisible();

  await page.getByRole("button", { name: "Collapse menu" }).click();
  await expect(menu.getByText("Overview", { exact: true })).toHaveCount(0);
  await expect(menu.getByRole("link", { name: "Visits", exact: true })).toBeVisible();
  await page.getByRole("button", { name: "Expand menu" }).click();
});
