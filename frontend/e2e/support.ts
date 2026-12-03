import { expect, type Browser, type BrowserContext, type Page } from "@playwright/test";

/** Every demo account uses this password (docs/demo-data.md). */
export const DEMO_PASSWORD = "Adunni@2026";

export const API = "http://127.0.0.1:8100/api/v1";

export async function signIn(page: Page, identifier: string, password = DEMO_PASSWORD) {
  await page.goto("/login/");
  await page.getByLabel("Email or phone number").fill(identifier);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByRole("button", { name: "Sign in" }).click();
}

/** Sign in and wait until the app has left the sign-in page. */
export async function signInAndWait(page: Page, identifier: string, password = DEMO_PASSWORD) {
  await signIn(page, identifier, password);
  await expect(page).not.toHaveURL(/\/login\//);
}

const people: BrowserContext[] = [];

/**
 * Someone else on their own device: a separate browser context and session.
 * Call closePeople() after each test: an open screen keeps polling the API,
 * and contexts left from earlier tests slow every later one down.
 */
export async function personOnOwnDevice(browser: Browser, identifier: string, phone = false): Promise<Page> {
  const context = await browser.newContext(phone ? { viewport: { width: 412, height: 915 }, isMobile: true, hasTouch: true } : {});
  people.push(context);
  const page = await context.newPage();
  await signInAndWait(page, identifier);

  return page;
}

export async function closePeople() {
  await Promise.all(people.splice(0).map((context) => context.close()));
}

export async function signOut(page: Page) {
  const button = page.getByRole("button", { name: "Sign out" }).first();

  // On a phone, and in the Staff area, signing out is in the menu.
  if (!(await button.isVisible())) {
    await page.getByRole("button", { name: "Open menu" }).click();
  }

  await page.getByRole("button", { name: "Sign out" }).filter({ visible: true }).first().click();
  await expect(page).toHaveURL(/\/login\/$/);
}
