import { expect, test } from "@playwright/test";
import { signIn } from "./support";

test("the staff area fits a phone screen with the menu at the bottom", async ({ page }) => {
  await signIn(page, "funmilayo@adunni.test");
  await expect(page).toHaveURL(/\/staff\/$/);

  await expect(page.getByRole("navigation", { name: "Staff" })).toBeVisible();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(0);
});

test("on a phone the owner opens the menu to switch area and reach any page", async ({ page, isMobile }) => {
  test.skip(!isMobile, "The menu button shows only on narrow screens.");
  await signIn(page, "adunni@adunni.test");
  await expect(page).toHaveURL(/\/admin\/$/);

  await page.getByRole("button", { name: "Open menu" }).click();
  const menu = page.getByRole("dialog", { name: "Menu" });
  await expect(menu.getByRole("navigation", { name: "Owner and admin" }).getByText("Money", { exact: true })).toBeVisible();
  await menu.getByRole("navigation", { name: "Switch area" }).getByRole("link", { name: "Front desk" }).click();
  await expect(page).toHaveURL(/\/desk\/$/);

  await page.getByRole("button", { name: "Open menu" }).click();
  await page.getByRole("dialog", { name: "Menu" }).getByRole("link", { name: /^Invoices/ }).click();
  await expect(page).toHaveURL(/\/desk\/invoices\/$/);
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(0);
});
