import { expect, test, type Browser, type Page } from "@playwright/test";
import { API, closePeople, personOnOwnDevice, signInAndWait } from "./support";

const BROWSER_HEADERS = { Accept: "application/json", Origin: "http://127.0.0.1:3100", Referer: "http://127.0.0.1:3100/" };

async function person(browser: Browser, identifier: string, phone = false): Promise<Page> {
  return personOnOwnDevice(browser, identifier, phone);
}

test.afterEach(closePeople);

async function openGuestVisit(desk: Page, guest: string, services: string[]): Promise<string> {
  await desk.goto("/desk/visits/new/");
  await desk.getByRole("button", { name: "Walk-in guest" }).click();
  await desk.getByLabel("Guest name").fill(guest);

  for (const service of services) {
    const [base, size] = service.split(", ");
    await desk.getByLabel("Find a service or product").fill(base);

    if (size) {
      await desk.getByRole("radiogroup", { name: `Size of ${base}` }).getByRole("radio", { name: size }).click();
    }

    await desk.getByRole("button", { name: `Add ${service}`, exact: true }).click();
  }

  await desk.getByRole("button", { name: "Open visit" }).click();
  await desk.getByRole("link", { name: "Go to the visit" }).click();
  await expect(desk.getByRole("heading", { name: guest })).toBeVisible();

  return new URL(desk.url()).searchParams.get("id") ?? "";
}

async function recordOnPhone(phone: Page, visitId: string, service: string) {
  await phone.goto(`/staff/visit/?id=${visitId}`);
  const card = phone.getByRole("region", { name: new RegExp(service) });
  await card.getByRole("button", { name: "I did this" }).click();
  await expect(card.getByText("Recorded under your name. The desk sees it now.")).toBeVisible();
}

async function api(page: Page, method: "GET" | "POST" | "PATCH", path: string, data?: unknown, extra: Record<string, string> = {}) {
  const csrf = (await page.context().cookies()).find((cookie) => cookie.name === "XSRF-TOKEN")?.value ?? "";
  const headers = { ...BROWSER_HEADERS, "X-XSRF-TOKEN": decodeURIComponent(csrf), "Content-Type": "application/json", ...extra };

  return page.request.fetch(`${API}/${path}`, { method, headers, data });
}

test("an unrecorded service stops the cashier, and a supervisor bills it with an exception the owner then sees", async ({ page, browser }) => {
  test.setTimeout(90_000);
  await signInAndWait(page, "kemi@adunni.test");
  const visitId = await openGuestVisit(page, "Bisola", ["Cornrows (all back)", "Wash and blow-dry"]);
  const chiamaka = await person(browser, "chiamaka@adunni.test", true);
  await recordOnPhone(chiamaka, visitId, "Cornrows");

  await page.reload();
  const checks = page.getByRole("list", { name: "Things to check" });
  await expect(checks).toContainText("Wash and blow-dry: Not recorded by anyone yet");
  await expect(checks).toContainText("Stops the bill");
  await expect(page.getByRole("button", { name: /^Finalise bill/ })).toBeDisabled();
  await expect(page.getByRole("button", { name: "Finalise with exception" })).toHaveCount(0);

  const ngozi = await person(browser, "ngozi@adunni.test");
  await ngozi.goto(`/desk/visit/?id=${visitId}`);
  await ngozi.getByRole("button", { name: "Finalise with exception" }).click();
  const dialog = ngozi.getByRole("dialog");
  await dialog.getByLabel("Reason").fill("Wash was done; Funmilayo forgot to record it");
  await dialog.getByRole("button", { name: "Finalise, ₦14,000.00" }).click();
  await expect(ngozi.getByRole("link", { name: "Open invoice" })).toBeVisible();

  const owner = await person(browser, "adunni@adunni.test");
  await owner.goto("/admin/review-queue/");
  const row = owner.getByRole("table", { name: "Exceptions" }).getByRole("row").filter({ hasText: "Bisola" });
  await expect(row.filter({ hasText: "Billed with an exception" })).toBeVisible();
});

test("a 10% bill discount with 7.5% VAT matches E3 to the kobo, and the invoice prints", async ({ page, browser }) => {
  test.setTimeout(90_000);
  const owner = await person(browser, "adunni@adunni.test");
  const tax = (await (await api(owner, "GET", "settings/tax")).json()).data;
  expect((await api(owner, "PATCH", "settings/tax", { version: tax.version, enabled: true, name: "VAT", rate_bp: 750, mode: "exclusive" })).ok()).toBe(true);

  try {
    await signInAndWait(page, "kemi@adunni.test");
    const visitId = await openGuestVisit(page, "Ronke", ["Ghana weaving, Small", "Deep conditioning treatment"]);
    const funmilayo = await person(browser, "funmilayo@adunni.test", true);
    await recordOnPhone(funmilayo, visitId, "Ghana weaving");
    await recordOnPhone(funmilayo, visitId, "Deep conditioning");

    await page.reload();
    await page.getByRole("button", { name: "Discount on the bill" }).click();
    const dialog = page.getByRole("dialog");
    await dialog.getByLabel("Percentage (%)").fill("10");
    await dialog.getByLabel("Reason").fill("Regular customer");
    await dialog.getByRole("button", { name: "Give discount" }).click();

    await expect(page.getByTestId("bill-total")).toHaveText("₦29,025.00");
    await expect(page.getByRole("table", { name: "Draft bill" })).toContainText("VAT 7.5%₦2,025.00");
    await page.getByRole("button", { name: "Finalise bill, ₦29,025.00" }).click();
    await page.getByRole("link", { name: "Open invoice" }).click();

    const lines = page.getByRole("table", { name: "Invoice lines" });
    await expect(lines).toContainText("Discount on the bill (10%)-₦3,000.00");
    await expect(lines).toContainText("Total₦29,025.00");
    const invoiceId = new URL(page.url()).searchParams.get("id");
    const pdf = await page.request.get(`${API}/invoices/${invoiceId}/pdf`, { headers: { ...BROWSER_HEADERS, Accept: "application/pdf" } });
    expect(pdf.headers()["content-type"]).toBe("application/pdf");
    expect((await pdf.body()).subarray(0, 4).toString()).toBe("%PDF");
  } finally {
    const current = (await (await api(owner, "GET", "settings/tax")).json()).data;
    await api(owner, "PATCH", "settings/tax", { version: current.version, enabled: false, name: "VAT", rate_bp: 750, mode: "exclusive" });
  }
});

test("a cashier's 20% discount waits for the supervisor, who approves it in Approvals", async ({ page, browser }) => {
  test.setTimeout(90_000);
  await signInAndWait(page, "kemi@adunni.test");
  const visitId = await openGuestVisit(page, "Chidinma", ["Silk press"]);

  await page.getByRole("button", { name: "Discount on the bill" }).click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Percentage (%)").fill("20");
  await dialog.getByLabel("Reason").fill("Bridal party booking");
  await dialog.getByRole("button", { name: "Give discount" }).click();
  await expect(page.getByRole("list", { name: "Discounts" })).toContainText("Waiting for approval");
  await expect(page.getByTestId("bill-total")).toHaveText("₦18,000.00");

  const ngozi = await person(browser, "ngozi@adunni.test");
  await ngozi.goto("/admin/approvals/");
  const request = ngozi.getByRole("listitem").filter({ hasText: "Chidinma" });
  await expect(request).toContainText("Discount");
  await expect(request).toContainText("If approved₦14,400.00");
  await request.getByRole("button", { name: "Approve" }).click();
  await expect(ngozi.getByRole("listitem").filter({ hasText: "Chidinma" })).toHaveCount(0);

  await page.goto(`/desk/visit/?id=${visitId}`);
  await expect(page.getByTestId("bill-total")).toHaveText("₦14,400.00");
  await expect(page.getByRole("list", { name: "Discounts" })).toContainText("approved by Ngozi Okafor");
});

test("two people finalising one visit at the same moment make one invoice", async ({ page, browser }) => {
  test.setTimeout(90_000);
  await signInAndWait(page, "kemi@adunni.test");
  const visitId = await openGuestVisit(page, "Yewande", ["Classic manicure"]);
  const zainab = await person(browser, "zainab@adunni.test", true);
  await recordOnPhone(zainab, visitId, "Classic manicure");
  const emeka = await person(browser, "emeka@adunni.test");

  const body = { displayed_total_kobo: 700_000 };
  const [first, second] = await Promise.all([
    api(page, "POST", `orders/${visitId}/finalise`, body, { "Idempotency-Key": crypto.randomUUID() }),
    api(emeka, "POST", `orders/${visitId}/finalise`, body, { "Idempotency-Key": crypto.randomUUID() }),
  ]);

  expect([first.status(), second.status()].sort()).toEqual([201, 409]);
  const invoices = (await (await api(page, "GET", "invoices?filter[q]=Yewande")).json()).data;
  expect(invoices).toHaveLength(1);
});
